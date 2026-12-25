<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M54.04 Money of the members: what somebody gives to the mess (mess_give)
 * and what is paid back to him (mess_back). The only writer of both. Added by
 * hand (batch 33).
 */
final class MessCash
{
    public const TYPES = ['mess_give', 'mess_back'];

    public const WHY = ['wrong', 'twice', 'not_paid', 'other'];

    /**
     * Money given, one voucher for each member, all or none; the same form sent again gives the first ones back.
     *
     * @param  array<string, int>  $sums  member id => paisa
     * @param  array{account: string, day: string, words: ?string, key: string}  $data
     * @return list<Voucher>
     */
    public static function give(Business $business, array $sums, array $data, string $userId): array
    {
        SystemAccounts::ensure($business, Mess::ACCOUNT);
        $sums = array_filter($sums, fn (int $p) => $p > 0);
        $sums === [] && throw new MessException('mess_money.errors.nobody_gave', 'sums');

        return DB::transaction(function () use ($business, $sums, $data, $userId) {
            Mess::lock($business);
            $made = [];

            foreach ($sums as $id => $paisa) {
                $key = self::key($data['key'], (string) $id);

                if (($had = self::sent($business, $key)) !== null) {
                    $made[] = $had;

                    continue;
                }

                self::needDay($business, $data['day'], 'mess_give');
                $made[] = Vouchers::create($business, 'mess_give', self::header(self::member($business, (string) $id), $data) + ['client_uuid' => $key], self::lines($business, $data['account'], $paisa), $userId);
            }

            return $made;
        });
    }

    /**
     * Money paid back. More than he gets now needs a yes (over), because he then owes the rest.
     *
     * @param  array{paisa: int, account: string, day: string, words: ?string, key: string, over: bool}  $data
     */
    public static function back(Business $business, string $memberId, array $data, string $userId): Voucher
    {
        SystemAccounts::ensure($business, Mess::ACCOUNT);

        return DB::transaction(function () use ($business, $memberId, $data, $userId) {
            Mess::lock($business);

            if (($had = self::sent($business, $data['key'])) !== null) {
                return $had;
            }

            $member = self::member($business, $memberId);
            self::needDay($business, $data['day'], 'mess_back');
            $gets = max(0, self::now($business, $member));

            if ($data['paisa'] > $gets && ! $data['over']) {
                throw new MessException('mess_money.errors.over', 'over', ['name' => $member->name(), 'sum' => Money::show($gets)]);
            }

            return Vouchers::create($business, 'mess_back', self::header($member, $data) + ['client_uuid' => $data['key']], self::lines($business, $data['account'], $data['paisa']), $userId);
        });
    }

    /** @param array{member: string, paisa: int, account: string, day: string, words: ?string} $data */
    public static function correct(Business $business, Voucher $old, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $old, $data, $userId) {
            Mess::lock($business);
            $old = self::locked($business, $old, $userId);
            self::needDay($business, $data['day'], $old->voucher_type);

            return Vouchers::correct($old, (string) __('mess_money.reasons.corrected', [], 'bn'), self::header(self::member($business, $data['member']), $data), self::lines($business, $data['account'], $data['paisa']), $userId);
        });
    }

    public static function undo(Business $business, Voucher $voucher, string $why, string $userId): void
    {
        DB::transaction(function () use ($business, $voucher, $why, $userId) {
            Mess::lock($business);
            Vouchers::reverse(self::locked($business, $voucher, $userId), (string) __('mess_money.reasons.'.$why, [], 'bn'), $userId);
        });
    }

    /** What the member gets (above 0) or owes at this hour: his account, less his part so far in months that are not closed. */
    public static function now(Business $business, MessMember $member): int
    {
        return self::allNow($business)[(string) $member->party_id] ?? 0;
    }

    /** @return array<string, int> party id => paisa */
    public static function allNow(Business $business): array
    {
        $out = [];

        foreach (MonthBook::of($business, Mess::thisMonth())['people'] as $p) {
            $out[$p['party_id']] = $p['balance'];
        }

        return $out;
    }

    /**
     * An entry of a closed month waits until the month is opened again. Money that changes hands today is written today,
     * also when the month was closed this evening.
     */
    public static function needDay(Business $business, string $day, string $type): void
    {
        if ($day === Mess::today() && in_array($type, self::TYPES, true)) {
            return;
        }

        Months::needOpen($business, $day);
    }

    /** May the reader change or take back this entry: any with cost.manage (back: account.manage), the own one of the same day with cost.record. */
    public static function mayChange(Voucher $voucher, ?string $userId): bool
    {
        if (! $voucher->isPosted() || (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner())) {
            return false;
        }

        $back = $voucher->voucher_type === 'mess_back';

        return Access::allows($back ? 'home.mess.account.manage' : 'home.mess.cost.manage')
            || (! $back && Access::allows('home.mess.cost.record') && (string) $voucher->created_by === $userId && $voucher->created_at?->copy()->timezone('Asia/Dhaka')->toDateString() === Mess::today());
    }

    /** Places the money of the mess is in. @return array<string, string> account id => name */
    public static function places(Business $business): array
    {
        return Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->where('is_payment_account', true)->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->label()])->all();
    }

    // ------------------------------------------------------------- inside

    private static function member(Business $business, string $id): MessMember
    {
        return Mess::member($business, $id) ?? throw new MessException('unknown_member', 'member');
    }

    /** @return array<string, mixed> */
    private static function header(MessMember $member, array $data): array
    {
        return ['voucher_date' => $data['day'], 'party_id' => $member->party_id, 'notes' => ($data['words'] ?? '') !== '' ? $data['words'] : null];
    }

    /** @return list<array<string, mixed>> */
    private static function lines(Business $business, string $account, int $paisa): array
    {
        isset(self::places($business)[$account]) || throw new MessException('mess_money.errors.place', 'account');

        return [['line_kind' => VoucherLine::PAYMENT, 'account_id' => $account, 'amount_paisa' => $paisa]];
    }

    /** One key for each member out of the key of the form. */
    private static function key(string $form, string $memberId): string
    {
        return \Ramsey\Uuid\Uuid::uuid5(strtolower($form), $memberId)->toString();
    }

    private static function sent(Business $business, string $key): ?Voucher
    {
        return Str::isUuid($key) ? Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower($key))->first() : null;
    }

    private static function locked(Business $business, Voucher $voucher, string $userId): Voucher
    {
        $voucher = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('voucher_type', self::TYPES)->whereKey($voucher->getKey())->lockForUpdate()->with('lines')->firstOrFail();

        return self::mayChange($voucher, $userId) ? $voucher : throw new MessException('mess_money.errors.not_yours');
    }
}
