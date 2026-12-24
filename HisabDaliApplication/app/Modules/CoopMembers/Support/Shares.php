<?php

namespace App\Modules\CoopMembers\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopMembers\Models\CoopShareMove;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M49.01 Admission fee and shares; the only writer of coop_share_moves.
 *
 *     coop_join        Dr money / Cr 4977 fee and Cr 3060 shares (member)
 *       kind old       Dr 3030 opening / Cr 3060: shares from the book before HisabDali
 *       kind hand      Dr 3060 who gives / Cr 3060 who gets: no money through the society
 *     coop_share_back  Dr 3060 member / Cr money
 *
 * How many shares somebody has are the rows whose voucher stands; what was
 * paid for them is the ledger (3060). What moves with some of the shares is
 * worked out: their part of what was paid, the last one takes the rest.
 * Added by hand (batch 30).
 */
final class Shares
{
    /** @return array{count: int, paisa: int, value: int, due: int} shares, what was paid, what they cost, what is still to come */
    public static function figures(Party $party): array
    {
        return self::all((string) $party->business_id, [(string) $party->getKey()])[(string) $party->getKey()];
    }

    /** @param list<string>|null $partyIds null: everybody with a share @return array<string, array{count: int, paisa: int, value: int, due: int}> by party */
    public static function all(Business|string $business, ?array $partyIds = null): array
    {
        $id = $business instanceof Business ? (string) $business->getKey() : $business;
        $rows = CoopShareMove::query()->withoutGlobalScope('business')->where('business_id', $id)->when($partyIds !== null, fn ($q) => $q->whereIn('party_id', $partyIds))->standing()
            ->groupBy('party_id')->selectRaw('party_id, sum(count) as n, sum(value_paisa) as v')->toBase()->get()->keyBy('party_id');
        $paid = CoopBooks::all($id, CoopBooks::SHARES, $partyIds);
        $out = [];

        foreach ($partyIds ?? $rows->keys()->merge(array_keys($paid))->unique()->all() as $party) {
            [$n, $v, $p] = [(int) ($rows[$party]->n ?? 0), (int) ($rows[$party]->v ?? 0), $paid[$party] ?? 0];
            $out[(string) $party] = ['count' => $n, 'paisa' => $p, 'value' => $v, 'due' => max(0, $v - $p)];
        }

        return $out;
    }

    /** All shares of the society. */
    public static function total(Business $business): int
    {
        return (int) CoopShareMove::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->standing()->sum('count');
    }

    /** What of the admission fee is still to come; null when no fee is set. */
    public static function feeLeft(Business $business, Party $party): ?int
    {
        $fee = CoopSettings::of($business)['fee_paisa'];

        return $fee === null ? null : max(0, (int) $fee - CoopBooks::of($party, CoopBooks::FEES));
    }

    /** More than a fifth of all shares, which section 15 does not allow a registered cooperative; a warning only. */
    public static function overFifth(Business $business, Party $party): bool
    {
        if (! CoopSettings::registered($business)) {
            return false;
        }

        $total = self::total($business);

        // While a society begins, a few people hold everything.
        return $total >= (int) CoopSettings::get('fifth') && self::figures($party)['count'] * (int) CoopSettings::get('fifth') > $total;
    }

    /**
     * Take the admission fee, money for new shares, or what was still to come for shares.
     *
     * @param  array{day: string, account_id: string, key: string, fee?: int, count?: int, paid?: ?int, note?: ?string}  $form  sums in paisa; paid: for the shares, null = all of it
     *
     * @throws CoopException|PostingException
     */
    public static function take(Business $business, Party $party, array $form, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $party, $form, $userId) {
            Members::lock($business);

            if (($done = self::done($business, $form['key'])) !== null) {
                return $done;
            }

            Members::isActive($party) || throw new CoopException('not_member', ['name' => (string) $party->name], 'party_id');
            $settings = CoopSettings::of($business->refresh());
            [$fee, $count] = [max(0, (int) ($form['fee'] ?? 0)), max(0, (int) ($form['count'] ?? 0))];
            $now = self::figures($party);
            $left = self::feeLeft($business, $party);
            $fee > 0 && $left !== null && $fee > $left && throw new CoopException($left === 0 ? 'fee_paid' : 'fee_more', ['sum' => Money::show($left)], 'fee');
            $price = $count > 0 ? (CoopSettings::sharePrice($business, $form['day']) ?? throw new CoopException('no_price', ['date' => self::day($form['day'])], 'count')) : 0;
            $count > 0 && self::within($settings, $now['count'] + $count);
            $value = $count * $price;
            $owed = $now['due'] + $value;
            $paid = $form['paid'] ?? ($count > 0 ? $owed : 0);
            $paid > $owed && throw new CoopException($owed === 0 ? 'no_shares' : 'paid_more', ['sum' => Money::show($owed)], 'paid');
            $count > 0 && $paid < $owed && ! $settings['share_parts'] && throw new CoopException('paid_less', ['sum' => Money::show($owed)], 'paid');
            $fee + $paid > 0 || throw new CoopException('no_money', [], 'fee');
            $lines = [];
            $fee > 0 && $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($business, CoopBooks::FEES), 'side' => 'credit', 'amount_paisa' => $fee];
            $paid > 0 && $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($business, CoopBooks::SHARES), 'side' => 'credit', 'amount_paisa' => $paid];
            $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $form['account_id'], 'amount_paisa' => $fee + $paid];
            $voucher = self::voucher($business, 'coop_join', $party, $form, ['kind' => 'take', 'count' => $count, 'price_paisa' => $price ?: null], $lines, $userId);
            ($count > 0 || $paid > 0) && self::write($voucher, $party, CoopShareMove::BUY, $count, $price ?: null, $value, $userId);

            return $voucher;
        });
    }

    /**
     * Shares from the book before HisabDali: they stand beside the money of the start, no money comes in now.
     *
     * @param  array{day: string, key: string, count: int, paid: int, value?: ?int, note?: ?string}  $form  paid: in all, in paisa
     *
     * @throws CoopException|PostingException
     */
    public static function old(Business $business, Party $party, array $form, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $party, $form, $userId) {
            Members::lock($business);

            if (($done = self::done($business, $form['key'])) !== null) {
                return $done;
            }

            Members::isActive($party) || throw new CoopException('not_member', ['name' => (string) $party->name], 'party_id');
            $count = (int) $form['count'];
            $count > 0 || throw new CoopException('count', [], 'count');
            $form['paid'] > 0 || throw new CoopException('old_paid', [], 'paid');
            self::within(['shares_least' => null] + CoopSettings::of($business->refresh()), self::figures($party)['count'] + $count);
            $voucher = self::voucher($business, 'coop_join', $party, $form, ['kind' => 'old', 'count' => $count], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($business, CoopBooks::SHARES), 'side' => 'credit', 'amount_paisa' => $form['paid']],
            ], $userId);
            self::write($voucher, $party, CoopShareMove::OLD, $count, $form['paid'] % $count === 0 ? intdiv($form['paid'], $count) : null, $form['paid'], $userId);

            return $voucher;
        });
    }

    /**
     * One member hands shares over to another. What they pay each other is
     * their own business and is not written.
     *
     * @param  array{day: string, key: string, count: int, approved_on: string, approved_words: string, note?: ?string}  $form
     *
     * @throws CoopException|PostingException
     */
    public static function handOver(Business $business, Party $from, Party $to, array $form, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $from, $to, $form, $userId) {
            Members::lock($business);

            if (($done = self::done($business, $form['key'])) !== null) {
                return $done;
            }

            (string) $from->getKey() === (string) $to->getKey() && throw new CoopException('same_member', [], 'to');
            Members::isActive($to) || throw new CoopException('not_member', ['name' => (string) $to->name], 'to');
            blank($form['approved_words'] ?? null) && throw new CoopException('approval', [], 'approved_words');
            [$count, $now] = [(int) $form['count'], self::figures($from)];
            self::has($from, $now, $count, $form['day']);
            $now['due'] > 0 && throw new CoopException('due_first', ['name' => (string) $from->name, 'sum' => Money::show($now['due'])], 'count');
            $settings = CoopSettings::of($business->refresh());
            $settings['shares_least'] !== null && $now['count'] - $count > 0 && $settings['shares_least'] > $now['count'] - $count && throw new CoopException('least_left', ['name' => (string) $from->name, 'n' => Display::number($settings['shares_least'])], 'count');
            self::within(['shares_least' => null] + $settings, self::figures($to)['count'] + $count);
            $value = self::part($now['value'], $count, $now['count']);
            $money = self::part($now['paisa'], $count, $now['count']);
            $voucher = self::voucher($business, 'coop_join', $to, $form, ['kind' => 'hand', 'count' => $count, 'from_party_id' => (string) $from->getKey()], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($business, CoopBooks::SHARES), 'side' => 'credit', 'amount_paisa' => $money],
            ], $userId);
            $said = ['approved_on' => $form['approved_on'], 'approved_words' => $form['approved_words']];
            $price = $value % $count === 0 ? intdiv($value, $count) : null;
            self::write($voucher, $from, CoopShareMove::HAND_OUT, -$count, $price, -$value, $userId, $said + ['other_party_id' => $to->getKey()]);
            self::write($voucher, $to, CoopShareMove::HAND_IN, $count, $price, $value, $userId, $said + ['other_party_id' => $from->getKey()]);
            Audit::record('community.association.share.handed', $from, summary: __('coop_members.audit.handed', ['name' => $from->name, 'to' => $to->name, 'n' => Display::number($count)], 'bn'), business: $business);

            return $voucher;
        });
    }

    /**
     * The money of shares given back. Not at a registered cooperative (section 15 of the act of 2001).
     *
     * @param  array{day: string, account_id: string, key: string, count: int, yes?: bool, note?: ?string}  $form
     *
     * @throws CoopException|PostingException
     */
    public static function giveBack(Business $business, Party $party, array $form, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $party, $form, $userId) {
            Members::lock($business);

            if (($done = self::done($business, $form['key'])) !== null) {
                return $done;
            }

            $settings = CoopSettings::of($business->refresh());
            $settings['kind'] === CoopSettings::REGISTERED && throw new CoopException('no_back', [], 'count');
            $settings['kind'] === null && throw new CoopException('kind_first', [], 'count');
            [$count, $now] = [(int) $form['count'], self::figures($party)];
            self::has($party, $now, $count, $form['day']);
            $money = self::part($now['paisa'], $count, $now['count']);
            ($form['yes'] ?? false) || throw new CoopException('back_yes', ['name' => (string) $party->name, 'n' => Display::number($count), 'sum' => Money::show($money)], 'yes');
            $money > 0 || throw new CoopException('nothing_paid', [], 'count');
            $value = self::part($now['value'], $count, $now['count']);
            $voucher = self::voucher($business, 'coop_share_back', $party, $form, ['count' => $count], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($business, CoopBooks::SHARES), 'side' => 'debit', 'amount_paisa' => $money],
                ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $form['account_id'], 'amount_paisa' => $money],
            ], $userId);
            self::write($voucher, $party, CoopShareMove::BACK, -$count, null, -$value, $userId);

            return $voucher;
        });
    }

    /** What of a sum goes with $n of $of shares; the whole with all of them. */
    public static function part(int $paisa, int $n, int $of): int
    {
        return $n >= $of ? $paisa : intdiv($paisa * $n, $of);
    }

    // ------------------------------------------------------------------ steps

    /** The voucher of a form that was sent before. */
    private static function done(Business $business, string $key): ?Voucher
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower($key))->first();
    }

    /** @param array{count: int} $now @throws CoopException count, more_than_has, not_yet */
    private static function has(Party $party, array $now, int $count, string $day): void
    {
        $count > 0 || throw new CoopException('count', [], 'count');
        $count > $now['count'] && throw new CoopException('more_than_has', ['name' => (string) $party->name, 'n' => Display::number($now['count'])], 'count');
        // A day before they were bought would leave fewer than none in the register of that day.
        $then = (int) CoopShareMove::query()->withoutGlobalScope('business')->where('party_id', $party->getKey())->standing()->where('on_day', '<=', $day)->sum('count');
        $count > $then && throw new CoopException('not_yet', ['name' => (string) $party->name, 'date' => self::day($day), 'n' => Display::number($then)], 'day');
    }

    /** Between the least and the most of the settings. @param array<string, mixed> $settings @throws CoopException least, most */
    private static function within(array $settings, int $count): void
    {
        $settings['shares_least'] !== null && $count < $settings['shares_least'] && throw new CoopException('least', ['n' => Display::number($settings['shares_least'])], 'count');
        $settings['shares_most'] !== null && $count > $settings['shares_most'] && throw new CoopException('most', ['n' => Display::number($settings['shares_most'])], 'count');
    }

    /** @param array<string, mixed> $form @param array<string, mixed> $meta @param list<array<string, mixed>> $lines */
    private static function voucher(Business $business, string $type, Party $party, array $form, array $meta, array $lines, string $userId): Voucher
    {
        return Vouchers::create($business, $type, ['voucher_date' => $form['day'], 'party_id' => (string) $party->getKey(), 'client_uuid' => $form['key'], 'notes' => $form['note'] ?? null, 'meta' => array_filter($meta, fn ($v) => $v !== null)], $lines, $userId);
    }

    /** @param array<string, mixed> $more */
    private static function write(Voucher $voucher, Party $party, string $kind, int $count, ?int $price, int $value, string $userId, array $more = []): void
    {
        (new CoopShareMove)->forceFill($more + ['business_id' => $voucher->business_id, 'party_id' => $party->getKey(), 'kind' => $kind, 'on_day' => $voucher->voucher_date, 'count' => $count, 'price_paisa' => $price, 'value_paisa' => $value, 'voucher_id' => $voucher->getKey(), 'created_by' => $userId])->save();
    }

    private static function account(Business $business, string $code): string
    {
        return (string) SystemAccounts::ensure($business, $code)->getKey();
    }

    private static function day(string $day): string
    {
        return Display::date(Carbon::parse($day));
    }
}
