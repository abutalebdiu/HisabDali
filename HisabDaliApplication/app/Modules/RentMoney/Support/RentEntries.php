<?php

namespace App\Modules\RentMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentMoney\Support\Types\RentMoveType;
use App\Modules\RentMoney\Support\Types\RentType;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M55 The only writer of the entries with a tenant (Types\*). Each asks the
 * books under the lock of the landlord, so two people pressing at once cannot
 * give back more than is held. $data everywhere: day (Y-m-d, not after
 * today), words (kept encrypted by the voucher), form_key (uuid: a form sent
 * twice does it once), meta. Refusals are RentException with the words of
 * lang rent_money.errors. Added by hand (batch 34).
 */
final class RentEntries
{
    /** Types that move the account of a tenant. */
    public const TYPES = ['rent_bill', 'rent_take', 'rent_advance', 'rent_advance_back', 'rent_set_off', 'rent_let_off', 'rent_back', 'rent_start', 'rent_move'];

    /**
     * The bill of a month. kind rent = 4050, every other = 4992.
     *
     * @param  list<array{kind: string, paisa: int, words?: ?string}>  $lines
     * @param  array<string, mixed>  $data
     *
     * @throws RentException nothing, day_later
     */
    public static function bill(RentTenancy $tenancy, array $lines, array $data, string $userId): Voucher
    {
        $lines = array_values(array_filter($lines, fn (array $l) => (int) $l['paisa'] > 0));
        $lines === [] && throw self::no('nothing', [], 'lines');

        return self::write('rent_bill', $tenancy, $data, $userId, fn (Business $b) => array_map(fn (array $l) => self::line($b, $l['kind'] === 'rent' ? RentType::RENT : RentType::BILLS, 'credit', (int) $l['paisa'], $l['words'] ?? null), $lines));
    }

    /** The bill made again with other lines, on its own day; the old voucher and the new one stand in the history. @param list<array{kind: string, paisa: int, words?: ?string}> $lines @param array<string, mixed> $data day, words, meta @throws RentException nothing, not_ours */
    public static function rebill(Voucher $old, RentTenancy $tenancy, array $lines, array $data, string $reason, string $userId): Voucher
    {
        $old->voucher_type === 'rent_bill' || throw self::no('not_ours');
        $lines = array_values(array_filter($lines, fn (array $l) => (int) $l['paisa'] > 0));
        $lines === [] && throw self::no('nothing', [], 'lines');
        $business = self::ready($tenancy);

        return DB::transaction(function () use ($business, $old, $tenancy, $lines, $data, $reason, $userId) {
            RentSettings::lock($business);
            array_sum(array_column($lines, 'paisa')) > (int) RentSettings::get('rent_max') * 100 && throw self::no('too_much', ['sum' => Display::money((int) RentSettings::get('rent_max'))], 'amount');

            return Vouchers::correct($old, $reason, ['voucher_date' => self::day($data), 'party_id' => (string) $tenancy->party_id, 'asset_id' => (string) $tenancy->unit_id, 'notes' => $data['words'] ?? null, 'meta' => ['tenancy_id' => (string) $tenancy->getKey()] + (array) ($data['meta'] ?? [])],
                array_map(fn (array $l) => self::line($business, $l['kind'] === 'rent' ? RentType::RENT : RentType::BILLS, 'credit', (int) $l['paisa'], $l['words'] ?? null), $lines), $userId);
        });
    }

    /** Money from a tenant for rent and bills; more than is owed stands as paid ahead. $data also account_id. @param array<string, mixed> $data */
    public static function take(RentTenancy $tenancy, int $paisa, array $data, string $userId): Voucher
    {
        return self::write('rent_take', $tenancy, $data, $userId, fn () => [self::pay($data, $paisa)]);
    }

    /** The advance, or more of it. $data also account_id. @param array<string, mixed> $data */
    public static function advance(RentTenancy $tenancy, int $paisa, array $data, string $userId): Voucher
    {
        return self::write('rent_advance', $tenancy, $data, $userId, fn () => [self::pay($data, $paisa)]);
    }

    /** @param array<string, mixed> $data also account_id @throws RentException more_than_held */
    public static function advanceBack(RentTenancy $tenancy, int $paisa, array $data, string $userId): Voucher
    {
        return self::write('rent_advance_back', $tenancy, $data, $userId, function () use ($tenancy, $paisa, $data) {
            self::held($tenancy, $paisa);

            return [self::pay($data, $paisa)];
        });
    }

    /** Rent and bills taken from the advance. @param array<string, mixed> $data @throws RentException more_than_held, more_than_owed */
    public static function setOff(RentTenancy $tenancy, int $paisa, array $data, string $userId): Voucher
    {
        return self::write('rent_set_off', $tenancy, $data, $userId, function (Business $b) use ($tenancy, $paisa) {
            self::held($tenancy, $paisa);
            self::owed($tenancy, $paisa);

            return [self::line($b, RentType::ADVANCE, 'debit', $paisa)];
        });
    }

    /** Money paid ahead (or too much) given back. $data also account_id. @param array<string, mixed> $data @throws RentException more_than_ahead */
    public static function back(RentTenancy $tenancy, int $paisa, array $data, string $userId): Voucher
    {
        return self::write('rent_back', $tenancy, $data, $userId, function () use ($tenancy, $paisa, $data) {
            $ahead = max(0, -RentBooks::due($tenancy));
            $paisa > $ahead && throw self::no('more_than_ahead', ['sum' => Display::money($ahead / 100)], 'amount');

            return [self::pay($data, $paisa)];
        });
    }

    /** Let off, or not coming any more. @param array<string, mixed> $data @throws RentException more_than_owed */
    public static function letOff(RentTenancy $tenancy, int $paisa, array $data, string $userId): Voucher
    {
        return self::write('rent_let_off', $tenancy, $data, $userId, function (Business $b) use ($tenancy, $paisa) {
            self::owed($tenancy, $paisa);

            return [self::line($b, RentType::LET_OFF, 'debit', $paisa)];
        });
    }

    /**
     * What stood before HisabDali: the advance held and the rent owed. Set
     * again it takes the earlier one's place; both 0 takes it back.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws RentException advance_used
     */
    public static function start(RentTenancy $tenancy, int $advance, int $due, array $data, string $userId): ?Voucher
    {
        ($advance < 0 || $due < 0) && throw self::no('sum', [], $advance < 0 ? 'advance' : 'due');
        $business = self::ready($tenancy);

        return DB::transaction(function () use ($business, $tenancy, $advance, $due, $data, $userId) {
            RentSettings::lock($business);
            $old = self::started($tenancy);
            $now = self::startedSums($old);

            if ($now === [$advance, $due]) {
                return $old;
            }

            // The advance may have been given back or set off in the meantime.
            $left = RentBooks::advance($tenancy) - $now[0] + $advance;
            $left < 0 && throw self::no('advance_used', ['sum' => Display::money(($advance - $left) / 100)], 'advance');
            $why = (string) __('rent_money.reasons.start', [], 'bn');

            if ($advance === 0 && $due === 0) {
                return RentKeeper::knowing(fn () => Vouchers::reverse($old, $why, $userId) ? null : null);
            }

            $header = ['voucher_date' => $old === null ? self::day($data) : self::dayOf($old), 'party_id' => (string) $tenancy->party_id, 'asset_id' => (string) $tenancy->unit_id, 'notes' => $data['words'] ?? null, 'meta' => ['tenancy_id' => (string) $tenancy->getKey()]];
            $lines = array_values(array_filter([$advance > 0 ? self::line($business, RentType::ADVANCE, 'credit', $advance) : null, $due > 0 ? self::line($business, RentType::DUE, 'debit', $due) : null]));

            return $old === null ? Vouchers::create($business, 'rent_start', $header, $lines, $userId) : RentKeeper::knowing(fn () => Vouchers::correct($old, $why, $header, $lines, $userId));
        });
    }

    /** What was set as standing before HisabDali. @return array{0: int, 1: int} advance held, rent owed, in paisa */
    public static function startSums(RentTenancy $tenancy): array
    {
        return self::startedSums(self::started($tenancy));
    }

    /** The account goes along to another unit; nothing to carry = null. The tenancy is the new one, $from the old one. @param array<string, mixed> $data */
    public static function carry(RentTenancy $from, RentTenancy $to, array $data, string $userId): ?Voucher
    {
        [$advance, $due] = [RentBooks::advance($from), RentBooks::due($from)];

        if ($advance === 0 && $due === 0) {
            return null;
        }

        return self::write('rent_move', $to, $data, $userId, function (Business $b) use ($from) {
            $out = [];

            foreach ([RentType::ADVANCE => -RentBooks::advance($from), RentType::DUE => RentBooks::due($from)] as $code => $sum) {
                // A debit balance leaves by a credit, a credit balance by a debit.
                $sum === 0 || $out[] = self::line($b, (string) $code, $sum > 0 ? 'credit' : 'debit', abs($sum)) + ['asset_id' => (string) $from->unit_id];
            }

            $out === [] && throw self::no('nothing');

            return $out;
        });
    }

    /**
     * Money of this tenant that was written on a general page, without a unit,
     * is set against what the unit owes; the money itself does not move.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws RentException more_than_general
     */
    public static function place(RentTenancy $tenancy, int $paisa, array $data, string $userId): Voucher
    {
        $data['meta'] = [RentMoveType::GENERAL => true] + (array) ($data['meta'] ?? []);

        return self::write('rent_move', $tenancy, $data, $userId, function (Business $b) use ($tenancy, $paisa) {
            $there = max(0, -(RentBooks::dues($b)[RentBooks::key((string) $tenancy->party_id)] ?? 0));
            $paisa > $there && throw self::no('more_than_general', ['sum' => Display::money($there / 100)], 'amount');

            return [self::line($b, RentType::DUE, 'debit', $paisa)];
        });
    }

    /** Taken back, with a reason of the person. @throws RentException advance_used, not_ours */
    public static function undo(Voucher $voucher, string $reason, string $userId): Voucher
    {
        in_array($voucher->voucher_type, self::TYPES, true) || throw self::no('not_ours');

        return DB::transaction(function () use ($voucher, $reason, $userId) {
            RentSettings::lock(Business::query()->findOrFail($voucher->business_id));

            return Vouchers::reverse($voucher, $reason, $userId);
        });
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @param callable(Business): list<array<string, mixed>> $lines */
    private static function write(string $type, RentTenancy $tenancy, array $data, string $userId, callable $lines): Voucher
    {
        $business = self::ready($tenancy);

        return DB::transaction(function () use ($business, $type, $tenancy, $data, $userId, $lines) {
            RentSettings::lock($business);
            $key = isset($data['form_key']) ? strtolower((string) $data['form_key']) : null;

            if ($key !== null && ($done = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', $key)->first()) !== null) {
                return $done;
            }

            $rows = $lines($business);
            (int) collect($rows)->min('amount_paisa') > 0 || throw self::no('sum', [], 'amount');
            (int) collect($rows)->sum('amount_paisa') > (int) RentSettings::get('rent_max') * 100 && throw self::no('too_much', ['sum' => Display::money((int) RentSettings::get('rent_max'))], 'amount');

            return Vouchers::create($business, $type, ['voucher_date' => self::day($data), 'party_id' => (string) $tenancy->party_id, 'asset_id' => (string) $tenancy->unit_id, 'notes' => $data['words'] ?? null, 'client_uuid' => $key,
                'meta' => ['tenancy_id' => (string) $tenancy->getKey()] + (array) ($data['meta'] ?? [])], $rows, $userId);
        });
    }

    /** Accounts are there before anything is locked. */
    private static function ready(RentTenancy $tenancy): Business
    {
        $business = Business::query()->findOrFail($tenancy->business_id);

        foreach ([RentType::ADVANCE, RentType::BILLS, RentType::LET_OFF] as $code) {
            SystemAccounts::ensure($business, $code);
        }

        return $business;
    }

    /** @param array<string, mixed> $data */
    private static function day(array $data): string
    {
        $day = CarbonImmutable::parse((string) ($data['day'] ?? RentSettings::today()))->toDateString();
        $day > RentSettings::today() && throw self::no('day_later', [], 'day');

        return $day;
    }

    private static function dayOf(Voucher $voucher): string
    {
        return substr((string) $voucher->getRawOriginal('voucher_date'), 0, 10);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function pay(array $data, int $paisa): array
    {
        return ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $data['account_id'] ?? null, 'amount_paisa' => $paisa];
    }

    /** @return array<string, mixed> */
    private static function line(Business $business, string $code, string $side, int $paisa, ?string $words = null): array
    {
        $account = Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');

        return ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) $account, 'side' => $side, 'amount_paisa' => $paisa, 'description' => $words];
    }

    private static function held(RentTenancy $tenancy, int $paisa): void
    {
        $paisa > ($held = RentBooks::advance($tenancy)) && throw self::no('more_than_held', ['sum' => Display::money(max(0, $held) / 100)], 'amount');
    }

    private static function owed(RentTenancy $tenancy, int $paisa): void
    {
        $paisa > ($owed = RentBooks::due($tenancy)) && throw self::no('more_than_owed', ['sum' => Display::money(max(0, $owed) / 100)], 'amount');
    }

    private static function started(RentTenancy $tenancy): ?Voucher
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $tenancy->business_id)->where('voucher_type', 'rent_start')->where('party_id', $tenancy->party_id)->where('asset_id', $tenancy->unit_id)
            ->where('status', Voucher::POSTED)->with('lines')->latest('created_at')->first();
    }

    /** @return array{0: int, 1: int} */
    private static function startedSums(?Voucher $voucher): array
    {
        $lines = $voucher?->lines ?? collect();

        return [(int) $lines->where('side', 'credit')->sum('amount_paisa'), (int) $lines->where('side', 'debit')->sum('amount_paisa')];
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): RentException
    {
        return new RentException($reason, $values, $field, 'rent_money');
    }
}
