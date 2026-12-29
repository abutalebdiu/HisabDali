<?php

namespace App\Modules\VetReports\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Repairs\Support\RepairMoney;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Modules\VetVisits\Models\VetVisit;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M78 What a vet clinic did, took in and spent, by day. Every sum comes out
 * of the ledger, on the day it stands there: fees (4990), goods sold, what
 * came back (4900), what the goods had cost (5010), other income and costs.
 * A bill counts when it is written, paid or not; what is owed stands beside
 * it. What was given less and the parts of the fees by kind come from the
 * lines of the sales; what they do not tell (a return, a sale of an older
 * day taken back) stands on a line of its own, so the parts add up to the
 * ledger. Pay of staff is among the costs only for who may see salaries;
 * others see the costs without it, and not what was left. It only reads, with
 * a few queries however many days. Added by hand (batch 45).
 */
final class ClinicBook
{
    public const FEES = '4990';

    private const BACK = '4900';

    private const COGS = '5010';

    /** Vouchers that bring money of owners in, or give it back. */
    private const MONEY = ['sale', 'collection', 'sale_return', 'advance_back'];

    public const KEYS = ['clinic', 'farm', 'fees', 'goods', 'cost', 'back', 'other', 'spent', 'left', 'less', 'taken'];

    public static function seesPay(): bool
    {
        return Access::allows('hr.salary.view');
    }

    /** One row for each day something happened, the oldest first; without $pay the costs, and so what is left, leave out the pay of staff. @return list<array<string, int|string>> day and KEYS, sums in paisa */
    public static function days(Business $b, string $from, string $until, bool $pay = true): array
    {
        $days = [];
        $put = function (mixed $day, string $key, mixed $n) use (&$days) {
            $day = substr((string) $day, 0, 10);
            $days[$day] ??= array_fill_keys(self::KEYS, 0);
            $days[$day][$key] += (int) $n;
        };

        foreach (self::visits($b, $from, $until)->groupBy('day', 'place')->selectRaw('day, place, count(*) as n')->get() as $r) {
            $put($r->day, (string) $r->place, $r->n);
        }

        [$fees, $back, $cogs] = ["a.code = '".self::FEES."'", "a.code = '".self::BACK."'", "a.code = '".self::COGS."'"];
        $books = self::lines($b, $from, $until)->whereIn('a.account_type', ['income', 'expense'])->when(! $pay, fn (Builder $q) => $q->whereNotIn('a.code', CostFigures::PAY))->groupBy('l.entry_date')->selectRaw("l.entry_date as day,
            sum(case when {$fees} then l.credit - l.debit else 0 end) as fees, sum(case when {$back} then l.debit - l.credit else 0 end) as back, sum(case when {$cogs} then l.debit - l.credit else 0 end) as cost,
            sum(case when a.account_type = 'income' and not {$fees} and not {$back} and v.voucher_type = 'sale' then l.credit - l.debit else 0 end) as goods,
            sum(case when a.account_type = 'income' and not {$fees} and not {$back} and v.voucher_type is distinct from 'sale' then l.credit - l.debit else 0 end) as other,
            sum(case when a.account_type = 'expense' and not {$cogs} then l.debit - l.credit else 0 end) as spent")->get();

        foreach ($books as $r) {
            foreach (['fees', 'goods', 'cost', 'back', 'other', 'spent'] as $k) {
                $put($r->day, $k, $r->{$k});
            }
        }
        foreach (self::lines($b, $from, $until)->where('a.is_payment_account', true)->whereIn('v.voucher_type', self::MONEY)->groupBy('l.entry_date')->selectRaw('l.entry_date as day, sum(l.debit - l.credit) as n')->get() as $r) {
            $put($r->day, 'taken', $r->n);
        }
        foreach (self::sold($b, $from, $until)->groupBy('v.voucher_date')->selectRaw('v.voucher_date as day, sum(coalesce(vl.discount_paisa, 0)) as n')->get() as $r) {
            $put($r->day, 'less', $r->n);
        }

        ksort($days);

        return array_values(array_map(fn (string $day, array $r) => ['day' => $day, 'left' => $r['fees'] + $r['goods'] + $r['other'] - $r['back'] - $r['cost'] - $r['spent']] + $r, array_keys($days), $days));
    }

    /** @param list<array<string, int|string>> $rows @return array<string, int> */
    public static function total(array $rows): array
    {
        return array_combine(self::KEYS, array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), self::KEYS));
    }

    /** Fees by kind out of the bills that stand: how many, and the sum less what was given less. @return array<string, array{n: float, sum: int}> kinds of vet_bill_lines without goods */
    public static function kinds(Business $b, string $from, string $until): array
    {
        $out = [];

        foreach (self::sold($b, $from, $until)->join('vet_bill_lines as x', 'x.voucher_line_id', '=', 'vl.id')->where('x.kind', '!=', 'goods')->groupBy('x.kind')->selectRaw('x.kind, sum(vl.qty) as n, sum(vl.amount_paisa - coalesce(vl.discount_paisa, 0)) as sum')->orderBy('x.kind')->get() as $r) {
            $out[(string) $r->kind] = ['n' => (float) $r->n, 'sum' => (int) $r->sum];
        }

        return $out;
    }

    /** Medicine and other goods that were sold, by name, the largest sum first. @return list<array{name: string, qty: float, sum: int, item_id: string}> */
    public static function goods(Business $b, string $from, string $until, int $most = 20): array
    {
        return self::sold($b, $from, $until)->join('items as i', 'i.id', '=', 'vl.item_id')->where('i.item_type', '!=', 'service')->groupBy('i.id', 'i.name')->orderByRaw('sum(vl.amount_paisa - coalesce(vl.discount_paisa, 0)) desc')->orderBy('i.name')->limit($most)
            ->selectRaw('i.id, i.name, sum(vl.qty_base) as qty, sum(vl.amount_paisa - coalesce(vl.discount_paisa, 0)) as sum')->get()->map(fn ($r) => ['item_id' => (string) $r->id, 'name' => (string) $r->name, 'qty' => (float) $r->qty, 'sum' => (int) $r->sum])->all();
    }

    /** Visits that were done, by animal: visits and heads. @return list<array{species: string, visits: int, heads: int}> */
    public static function species(Business $b, string $from, string $until): array
    {
        return self::visits($b, $from, $until)->join('vet_visit_animals as va', 'va.visit_id', '=', 'vet_visits.id')->join('vet_animals as an', 'an.id', '=', 'va.animal_id')->groupBy('an.species')->orderByRaw('count(distinct vet_visits.id) desc')->orderBy('an.species')
            ->selectRaw('an.species, count(distinct vet_visits.id) as visits, sum(an.count) as heads')->get()->map(fn ($r) => ['species' => (string) $r->species, 'visits' => (int) $r->visits, 'heads' => (int) $r->heads])->all();
    }

    /** Costs or other income by heading, out of the ledger. @return array<string, int> name => paisa */
    public static function headings(Business $b, string $from, string $until, bool $costs, bool $pay = true): array
    {
        $name = app()->getLocale() === 'en' ? 'coalesce(a.name_en, a.name_bn)' : 'a.name_bn';
        $rows = self::lines($b, $from, $until)->where('a.account_type', $costs ? 'expense' : 'income')->when($costs, fn (Builder $q) => $q->whereNotIn('a.code', [self::COGS, ...($pay ? [] : CostFigures::PAY)]), fn (Builder $q) => $q->whereNotIn('a.code', [self::FEES, self::BACK])->whereRaw("v.voucher_type is distinct from 'sale'"))
            ->groupByRaw('a.id, a.code, '.$name)->orderBy('a.code')->selectRaw($name.' as name, sum('.($costs ? 'l.debit - l.credit' : 'l.credit - l.debit').') as n')->get();
        $out = [];

        foreach ($rows as $r) {
            (int) $r->n !== 0 && $out[(string) $r->name] = ($out[(string) $r->name] ?? 0) + (int) $r->n;
        }

        return $out;
    }

    /** What is still owed now on the sales of these days. */
    public static function owed(Business $b, string $from, string $until): int
    {
        $sales = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'sale')->where('status', Voucher::POSTED)->whereNotNull('party_id')->whereBetween('voucher_date', [$from, $until])->whereColumn('paid_paisa', '<', 'total_paisa')->get(['id', 'party_id', 'total_paisa', 'paid_paisa']);

        return $sales->isEmpty() ? 0 : array_sum(array_map(fn (int $n) => max(0, $n), RepairMoney::openOf((string) $b->getKey(), $sales->pluck('party_id')->unique()->map(strval(...))->values()->all(), $sales)));
    }

    /** Visits at farms of these days that were not called off. @return Collection<int, VetVisit> */
    public static function atFarms(Business $b, string $from, string $until): Collection
    {
        return VetVisit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('place', VetVisit::FARM)->where('state', '!=', VetVisit::CANCELLED)->whereBetween('day', [$from, $until])->with(['party', 'animals'])->orderBy('day')->orderBy('serial')->limit(500)->get()->toBase();
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // ---------------------------------------------------------------- steps

    private static function visits(Business $b, string $from, string $until): Builder
    {
        return DB::table('vet_visits')->where('vet_visits.business_id', $b->getKey())->where('vet_visits.state', VetVisit::DONE)->whereBetween('vet_visits.day', [$from, $until]);
    }

    /** Lines of the books with the voucher they came from. */
    private static function lines(Business $b, string $from, string $until): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $b->getKey())->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until]);
    }

    /** Lines of the sales that stand. */
    private static function sold(Business $b, string $from, string $until): Builder
    {
        return DB::table('vouchers as v')->join('voucher_lines as vl', 'vl.voucher_id', '=', 'v.id')->where('v.business_id', $b->getKey())->where('v.voucher_type', 'sale')->where('v.status', Voucher::POSTED)->where('vl.line_kind', 'item')->whereBetween('v.voucher_date', [$from, $until]);
    }
}
