<?php

namespace App\Modules\MedReports\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\MedReturns\Support\MedReturnType;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Repairs\Support\RepairMoney;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M83 What a pharmacy sold, took in, bought and lost, by day; the way of
 * VetReports\Support\ClinicBook. Every sum comes out of the ledger, on the
 * day it stands there: sold (income of sales), what came back (4900), what
 * the goods had cost (5010), other income and costs, 5230 for what was thrown
 * away or not paid for by a company, 1195 for what a company still has to
 * answer. A bill counts when it is written, paid or not. The parts by form,
 * company, medicine and unit come from the lines of the sales; what they do
 * not tell (a return, a sale of an older day taken back, VAT inside a price)
 * stands on a line of its own, so the parts add up to the ledger. Pay of
 * staff is among the costs only for who may see salaries; others do not see
 * what was left either. It only reads, with a few queries however many days.
 * Added by hand (batch 46).
 */
final class MedBook
{
    private const BACK = '4900';

    private const COGS = '5010';

    private const LOST = '5230';

    /** Vouchers that bring money of customers in, or give it back. */
    private const MONEY = ['sale', 'collection', 'sale_return', 'advance_back'];

    public const KEYS = ['sold', 'back', 'cost', 'gain', 'other', 'lost', 'spent', 'left', 'less', 'taken', 'bought'];

    /** How the parts of the sales can be shown. */
    public const BY = ['form', 'company', 'medicine', 'unit'];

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
        [$back, $cogs, $lost] = ["a.code = '".self::BACK."'", "a.code = '".self::COGS."'", "a.code = '".self::LOST."'"];
        $books = self::lines($b, $from, $until)->whereIn('a.account_type', ['income', 'expense'])->when(! $pay, fn (Builder $q) => $q->whereNotIn('a.code', CostFigures::PAY))->groupBy('l.entry_date')->selectRaw("l.entry_date as day,
            sum(case when a.account_type = 'income' and not {$back} and v.voucher_type = 'sale' then l.credit - l.debit else 0 end) as sold, sum(case when {$back} then l.debit - l.credit else 0 end) as back,
            sum(case when {$cogs} then l.debit - l.credit else 0 end) as cost, sum(case when {$lost} then l.debit - l.credit else 0 end) as lost,
            sum(case when a.account_type = 'income' and not {$back} and v.voucher_type is distinct from 'sale' then l.credit - l.debit else 0 end) as other,
            sum(case when a.account_type = 'expense' and not {$cogs} and not {$lost} then l.debit - l.credit else 0 end) as spent")->get();

        foreach ($books as $r) {
            foreach (['sold', 'back', 'cost', 'lost', 'other', 'spent'] as $k) {
                $put($r->day, $k, $r->{$k});
            }
        }
        foreach (self::lines($b, $from, $until)->where('a.is_payment_account', true)->whereIn('v.voucher_type', self::MONEY)->groupBy('l.entry_date')->selectRaw('l.entry_date as day, sum(l.debit - l.credit) as n')->get() as $r) {
            $put($r->day, 'taken', $r->n);
        }
        foreach (self::stock($b, $from, $until)->whereIn('v.voucher_type', ['purchase', 'purchase_return'])->groupBy('l.entry_date')->selectRaw('l.entry_date as day, sum(l.debit - l.credit) as n')->get() as $r) {
            $put($r->day, 'bought', $r->n);
        }
        foreach (self::soldLines($b, $from, $until)->groupBy('v.voucher_date')->selectRaw('v.voucher_date as day, sum(coalesce(vl.discount_paisa, 0)) as n')->get() as $r) {
            $put($r->day, 'less', $r->n);
        }

        ksort($days);

        return array_values(array_map(function (string $day, array $r) {
            $gain = $r['sold'] - $r['back'] - $r['cost'];

            return ['day' => $day, 'gain' => $gain, 'left' => $gain + $r['other'] - $r['lost'] - $r['spent']] + $r;
        }, array_keys($days), $days));
    }

    /** @param list<array<string, int|string>> $rows @return array<string, int> */
    public static function total(array $rows): array
    {
        return array_combine(self::KEYS, array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), self::KEYS));
    }

    /**
     * The sales by form, company, medicine or unit, the largest sum first:
     * after discount, as they stand on the lines. The key is a word of the
     * lang file (form), a name, or '' for what is not told.
     *
     * @return list<array{key: string, qty: float, sum: int}>
     */
    public static function parts(Business $b, string $from, string $until, string $by, int $most = 30): array
    {
        $en = app()->getLocale() === 'en';
        $key = match ($by) {
            'form' => "coalesce(d.form, '')",
            'company' => "coalesce(p.name, g.company_name, '')",
            'unit' => $en ? "coalesce(u.name_en, '')" : "coalesce(u.name_bn, '')",
            default => 'i.name',
        };

        return self::soldLines($b, $from, $until)->join('items as i', 'i.id', '=', 'vl.item_id')->leftJoin('units as u', 'u.id', '=', 'vl.unit_id')
            ->leftJoin('med_details as d', 'd.item_id', '=', 'i.id')->leftJoin('feed_goods as g', 'g.item_id', '=', 'i.id')->leftJoin('parties as p', 'p.id', '=', 'g.company_party_id')
            ->groupByRaw($key)->selectRaw($key.' as key, sum('.($by === 'unit' ? 'vl.qty' : 'vl.qty_base').') as qty, sum(vl.amount_paisa - coalesce(vl.discount_paisa, 0)) as sum')->orderByRaw('sum(vl.amount_paisa - coalesce(vl.discount_paisa, 0)) desc')->orderByRaw($key)->limit($most)
            ->get()->map(fn ($r) => ['key' => (string) $r->key, 'qty' => (float) $r->qty, 'sum' => (int) $r->sum])->all();
    }

    /** Money that came from customers, by where it went. @return array<string, int> name => paisa */
    public static function moneyBy(Business $b, string $from, string $until): array
    {
        return self::named(self::lines($b, $from, $until)->where('a.is_payment_account', true)->whereIn('v.voucher_type', self::MONEY), 'l.debit - l.credit');
    }

    /** Other costs by heading. @return array<string, int> name => paisa */
    public static function costs(Business $b, string $from, string $until, bool $pay = true): array
    {
        return self::named(self::lines($b, $from, $until)->where('a.account_type', 'expense')->whereNotIn('a.code', [self::COGS, self::LOST, ...($pay ? [] : CostFigures::PAY)]), 'l.debit - l.credit');
    }

    /**
     * What left the shop without being sold, out of the ledger: thrown away
     * (5230 of papers of the stock), given to companies, what they gave for it
     * (off what is owed, in hand, goods), and the difference on 5230.
     *
     * @return array{thrown: int, given: int, less: int, cash: int, goods: int, gap: int}
     */
    public static function losses(Business $b, string $from, string $until): array
    {
        $owed = "a.code = '".PurchaseSettings::account('payable')."'";
        $end = self::lines($b, $from, $until)->where('v.voucher_type', 'med_return_end')->selectRaw("coalesce(sum(case when {$owed} then l.debit - l.credit else 0 end), 0) as less, coalesce(sum(case when a.is_payment_account then l.debit - l.credit else 0 end), 0) as cash,
            coalesce(sum(case when a.subtype = 'inventory' then l.debit - l.credit else 0 end), 0) as goods, coalesce(sum(case when a.code = '".self::LOST."' then l.debit - l.credit else 0 end), 0) as gap")->first();

        return [
            'thrown' => (int) self::lines($b, $from, $until)->where('a.code', self::LOST)->whereRaw("v.voucher_type is distinct from 'med_return_end'")->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n'),
            'given' => (int) self::lines($b, $from, $until)->where('a.code', MedReturnType::WAITS)->where('v.voucher_type', 'med_return')->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n'),
            'less' => (int) $end->less, 'cash' => (int) $end->cash, 'goods' => (int) $end->goods, 'gap' => (int) $end->gap,
        ];
    }

    /** What is owed to companies (2010) and what they still have to answer (1195) at the end of a day. @return array{owed: int, waits: int} */
    public static function companies(Business $b, string $until): array
    {
        $net = fn (string $code) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->where('a.code', $code)->where('l.entry_date', '<=', $until)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');

        return ['owed' => -$net(PurchaseSettings::account('payable')), 'waits' => $net(MedReturnType::WAITS)];
    }

    /** What is still owed now on the sales of these days. */
    public static function owed(Business $b, string $from, string $until): int
    {
        $sales = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'sale')->where('status', Voucher::POSTED)->whereNotNull('party_id')->whereBetween('voucher_date', [$from, $until])->whereColumn('paid_paisa', '<', 'total_paisa')->get(['id', 'party_id', 'total_paisa', 'paid_paisa']);

        return $sales->isEmpty() ? 0 : array_sum(array_map(fn (int $n) => max(0, $n), RepairMoney::openOf((string) $b->getKey(), $sales->pluck('party_id')->unique()->map(strval(...))->values()->all(), $sales)));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // ---------------------------------------------------------------- steps

    /** @return array<string, int> */
    private static function named(Builder $q, string $sum): array
    {
        $name = app()->getLocale() === 'en' ? 'coalesce(a.name_en, a.name_bn)' : 'a.name_bn';
        $out = [];

        foreach ($q->groupByRaw('a.id, a.code, '.$name)->orderBy('a.code')->selectRaw($name.' as name, sum('.$sum.') as n')->get() as $r) {
            (int) $r->n !== 0 && $out[(string) $r->name] = ($out[(string) $r->name] ?? 0) + (int) $r->n;
        }

        return $out;
    }

    /** Lines of the books with the voucher they came from. */
    private static function lines(Business $b, string $from, string $until): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $b->getKey())->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until]);
    }

    private static function stock(Business $b, string $from, string $until): Builder
    {
        return self::lines($b, $from, $until)->where('a.subtype', 'inventory');
    }

    /** Lines of the sales that stand. */
    private static function soldLines(Business $b, string $from, string $until): Builder
    {
        return DB::table('vouchers as v')->join('voucher_lines as vl', 'vl.voucher_id', '=', 'v.id')->where('v.business_id', $b->getKey())->where('v.voucher_type', 'sale')->where('v.status', Voucher::POSTED)->where('vl.line_kind', 'item')->whereBetween('v.voucher_date', [$from, $until]);
    }
}
