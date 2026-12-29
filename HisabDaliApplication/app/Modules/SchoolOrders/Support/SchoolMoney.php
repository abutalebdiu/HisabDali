<?php

namespace App\Modules\SchoolOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BuyerAdvances\Support\AdvanceBackType;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SchoolOrders\Models\School;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M66.03 Money of a school that came free: a bill was paid and then goods came
 * back, or the whole bill was taken back. It stands on 1100 of the school and
 * is still set against that bill in the paper of the money. Here it is found
 * (free), set against another bill, or given back (KF, advance_back). Nothing
 * is stored but in the papers themselves, as BakeOrders\Support\OrderMoney
 * does it. Locks: the business, the customer, then the papers of the money, the oldest
 * first. Added by hand (batch 41).
 */
final class SchoolMoney
{
    /**
     * Free money by the bill it was paid for.
     *
     * @param  list<string>  $partyIds
     * @param  array<string, list<array{voucher_id: string, open: int}>>|null  $open  of SchoolDues::open() with $over, when it is there already
     * @return array<string, array<string, int>> party id => bill id => paisa
     */
    public static function free(Business $b, array $partyIds, ?array $open = null): array
    {
        $out = array_fill_keys($partyIds, []);

        if ($partyIds === []) {
            return $out;
        }

        $over = self::over($open ?? SchoolDues::open($b, $partyIds, true));
        $papers = self::papers($b, $partyIds)->get(['id', 'party_id', 'meta']);
        $gone = self::gone($papers);

        foreach ($papers as $paper) {
            foreach (self::sets($paper) as $a) {
                $bill = (string) ($a['voucher_id'] ?? '');
                $sum = (int) ($a['amount_paisa'] ?? 0);

                if (! isset($gone[$bill])) {
                    $sum = min($sum, $over[$bill] ?? 0);
                    isset($over[$bill]) && $over[$bill] -= $sum;
                }

                $sum > 0 && $out[(string) $paper->party_id][$bill] = ($out[(string) $paper->party_id][$bill] ?? 0) + $sum;
            }
        }

        return $out;
    }

    /**
     * Set against a bill that is open, or the oldest first. The same form twice does it once. $data: form_key, bill (or null), amount (taka, or null = all that fits).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SchoolException free_none, free_over, no_open
     */
    public static function set(Business $b, School $school, array $data, string $userId): void
    {
        DB::transaction(function () use ($b, $school, $data) {
            $party = self::hold($b, $school);
            $key = strtolower((string) $data['form_key']);

            if (self::papers($b, [$party])->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['school_key' => $key]])])->exists()) {
                return;
            }

            $free = array_sum(self::free($b, [$party])[$party]);
            $bills = array_filter(SchoolDues::open($b, [$party])[$party], fn (array $r) => blank($data['bill'] ?? null) || $r['voucher_id'] === $data['bill']);
            $open = array_sum(array_column($bills, 'open'));
            $free <= 0 && throw new SchoolException('free_none', [], 'amount');
            $open <= 0 && throw new SchoolException('no_open', [], 'bill');
            $paisa = filled($data['amount'] ?? null) ? Money::toPaisa((string) $data['amount']) : min($free, $open);
            ($paisa <= 0 || $paisa > min($free, $open)) && throw new SchoolException('free_over', ['sum' => Money::show(min($free, $open))], 'amount');
            $left = $paisa;

            foreach ($bills as $bill) {
                $sum = min($left, $bill['open']);
                $sum > 0 && self::move($b, $party, $sum, ['voucher_id' => $bill['voucher_id'], 'number' => $bill['number'], 'school_key' => $key]);
                $left -= max(0, $sum);
            }

            Audit::record('commerce.book_shop.school.money_set', $school, summary: (string) __('school_orders.audit.money_set', ['name' => $school->label(), 'sum' => Money::toTaka($paisa)], 'bn'), business: $b);
        });
    }

    /**
     * Given back to the school: a paper KF, and what was set against the old bill is less. $data: form_key, amount (taka, or null = all), account_id.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SchoolException free_none, free_over and those of Sales and Vouchers
     */
    public static function giveBack(Business $b, School $school, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($b, $school, $data, $userId) {
            $party = self::hold($b, $school);
            $again = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('client_uuid', strtolower((string) $data['form_key']))->first();

            if ($again !== null) {
                return $again;
            }

            $free = array_sum(self::free($b, [$party])[$party]);
            $free <= 0 && throw new SchoolException('free_none', [], 'amount');
            $paisa = filled($data['amount'] ?? null) ? Money::toPaisa((string) $data['amount']) : $free;
            ($paisa <= 0 || $paisa > $free) && throw new SchoolException('free_over', ['sum' => Money::show($free)], 'amount');
            $voucher = Vouchers::create($b, 'advance_back', ['voucher_date' => SchoolSettings::today(), 'party_id' => $party, 'client_uuid' => strtolower((string) $data['form_key']), 'notes' => (string) __('school_orders.free.paper', [], 'bn'), 'meta' => ['school_id' => (string) $school->getKey()]],
                [['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $b->getKey(), AdvanceBackType::DUE), 'amount_paisa' => $paisa], ...SaleBuilder::moneyLines($b, [['account_id' => ($data['account_id'] ?? null) ?: SalesBook::cashAccountId($b), 'amount' => Money::toTaka($paisa)]], 'account_id')], $userId);
            self::move($b, $party, $paisa, ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'school_done' => 'back']);

            return $voucher;
        });
    }

    /** A paper KF of here was taken back: the money is set against the bill it was paid for again, so it is free again. */
    public static function returned(Voucher $back): void
    {
        foreach (self::papersOf((string) $back->business_id, [(string) $back->party_id])->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => (string) $back->getKey()]])])->lockForUpdate()->get() as $paper) {
            $rows = array_map(fn (array $a) => (string) ($a['voucher_id'] ?? '') === (string) $back->getKey() && ! empty($a['from']) ? $a['from'] + ['amount_paisa' => (int) $a['amount_paisa']] : $a, self::sets($paper));
            $paper->forceFill(['meta' => ['allocations' => $rows] + (array) $paper->meta])->save();
        }
    }

    // --------------------------------------------------------------- inside

    /** So much of the free money goes from the bills it was paid for to another paper, the oldest money first. @param array<string, mixed> $to */
    private static function move(Business $b, string $party, int $paisa, array $to): void
    {
        $over = self::over(SchoolDues::open($b, [$party], true));
        $papers = self::papers($b, [$party])->lockForUpdate()->get();
        $gone = self::gone($papers);

        foreach ($papers as $paper) {
            $rows = [];
            $new = [];

            foreach (self::sets($paper) as $a) {
                $bill = (string) ($a['voucher_id'] ?? '');
                $sum = (int) ($a['amount_paisa'] ?? 0);
                $take = min($paisa, $sum, isset($gone[$bill]) ? $sum : ($over[$bill] ?? 0));

                if ($take > 0) {
                    isset($over[$bill]) && $over[$bill] -= $take;
                    $paisa -= $take;
                    $new[] = $to + ['amount_paisa' => $take] + (isset($to['school_done']) ? ['from' => ['voucher_id' => $bill, 'number' => (string) ($a['number'] ?? '')]] : []);
                }

                $sum - $take > 0 && $rows[] = ['amount_paisa' => $sum - $take] + $a;
            }

            $new === [] || $paper->forceFill(['meta' => ['allocations' => [...$rows, ...$new]] + (array) $paper->meta])->save();
        }

        $paisa > 0 && throw new SchoolException('free_none', [], 'amount');
    }

    /** Bills with more set against them than they come to by now. @param array<string, list<array{voucher_id: string, open: int}>> $open @return array<string, int> */
    private static function over(array $open): array
    {
        return array_map(fn (int $n) => -$n, array_filter(array_merge(...array_values(array_map(fn (array $rows) => array_column($rows, 'open', 'voucher_id'), $open)) ?: [[]]), fn (int $n) => $n < 0));
    }

    /** Bills money is set against that do not stand any more. @param iterable<Voucher> $papers @return array<string, true> */
    private static function gone(iterable $papers): array
    {
        $ids = collect($papers)->flatMap(fn (Voucher $v) => array_column(self::sets($v), 'voucher_id'))->filter()->unique()->values();

        return $ids->isEmpty() ? [] : DB::table('vouchers')->whereIn('id', $ids)->where('status', '!=', Voucher::POSTED)->where('voucher_type', 'sale')->pluck('id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** @return list<array<string, mixed>> */
    private static function sets(Voucher $paper): array
    {
        return array_values(array_filter((array) $paper->metaValue('allocations', []), 'is_array'));
    }

    /** @param list<string> $partyIds @return Builder<Voucher> */
    private static function papers(Business $b, array $partyIds): Builder
    {
        return self::papersOf((string) $b->getKey(), $partyIds);
    }

    /** @param list<string> $partyIds @return Builder<Voucher> */
    private static function papersOf(string $businessId, array $partyIds): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('party_id', $partyIds)->where('voucher_type', 'collection')->where('status', Voucher::POSTED)->orderBy('created_at')->orderBy('id');
    }

    private static function hold(Business $b, School $school): string
    {
        // The business before the person, as every voucher does: a sale to this school at the same moment waits.
        Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

        return (string) Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereKey($school->party_id)->lockForUpdate()->firstOrFail(['id'])->getKey();
    }
}
