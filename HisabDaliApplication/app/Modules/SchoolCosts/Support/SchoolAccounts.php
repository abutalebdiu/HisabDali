<?php

namespace App\Modules\SchoolCosts\Support;

use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Funds\Support\FundReport;
use App\Modules\Funds\Support\Funds;
use App\Modules\SchoolGifts\Support\SchoolGiftType;
use App\Support\Access\Access;
use Illuminate\Support\Facades\DB;

/**
 * M73.05 Income and costs of a school or madrasa by month or by fund, from
 * the books: fees, donations, other income, costs, pay, and what is left
 * over. Each column has a key of its own; who lacks one sees neither the
 * column nor what is left over. Also what one fund got and spent, for the
 * page of that fund. Added by hand (batch 43).
 */
final class SchoolAccounts
{
    public const REPORT = 'education.school.accounts';

    public const BY = ['month', 'fund'];

    /** Where the fees of students stand (EduFees). */
    private const FEES = ['4995', '4996', '4997', '4977'];

    /** column => permission; null = with the report itself */
    private const COLUMNS = ['fees' => 'education.school.fee.view', 'gifts' => 'education.school.gift.view', 'income' => null, 'costs' => null, 'pay' => 'education.school.pay.view'];

    /** Columns the reader may see; "left" only with all of them. @return list<string> */
    public static function columns(): array
    {
        $seen = array_keys(array_filter(self::COLUMNS, fn (?string $key) => $key === null || Access::allows($key)));

        return count($seen) === count(self::COLUMNS) ? [...$seen, 'left'] : $seen;
    }

    /** @return list<array<string, mixed>> key, label and a sum in paisa for every column */
    public static function rows(Business $business, string $from, string $until, string $by): array
    {
        $in = fn (array $codes) => "a.code in ('".implode("', '", $codes)."')";
        [$fees, $gifts, $pay] = [$in(self::FEES), $in(array_values(SchoolGiftType::ACCOUNTS)), $in(CostFigures::PAY)];
        $key = $by === 'fund' ? "coalesce(l.fund_id::text, '')" : "to_char(l.entry_date, 'YYYY-MM')";
        $found = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->whereIn('a.account_type', ['income', 'expense'])->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until])->groupByRaw($key)
            ->selectRaw("{$key} as key, sum(case when {$fees} then l.credit - l.debit else 0 end) as fees, sum(case when {$gifts} then l.credit - l.debit else 0 end) as gifts,
                sum(case when a.account_type = 'income' and not {$fees} and not {$gifts} then l.credit - l.debit else 0 end) as income,
                sum(case when a.account_type = 'expense' and not {$pay} then l.debit - l.credit else 0 end) as costs, sum(case when {$pay} then l.debit - l.credit else 0 end) as pay")->get()->keyBy('key');
        // The pay of a month is written on the general money; what a fund gave of it is that fund's, as on its own page (fund()).
        foreach ($by === 'fund' ? self::payOfFunds($business, $from, $until) : [] as $id => $paisa) {
            $found[$id] ??= (object) ['fees' => 0, 'gifts' => 0, 'income' => 0, 'costs' => 0, 'pay' => 0];
            $found[''] ??= (object) ['fees' => 0, 'gifts' => 0, 'income' => 0, 'costs' => 0, 'pay' => 0];
            $found[$id]->pay += $paisa;
            $found['']->pay -= $paisa;
        }

        $names = $by === 'fund' ? Funds::names($business) : $found->keys()->mapWithKeys(fn (string $m) => [$m => Fmt::month($m)])->all();
        $rows = [];

        foreach ($by === 'fund' ? array_keys($names) : $found->keys()->sort()->values() as $k) {
            if (($r = $found[(string) $k] ?? null) === null) {
                continue;
            }

            $row = array_map(intval(...), ['fees' => $r->fees, 'gifts' => $r->gifts, 'income' => $r->income, 'costs' => $r->costs, 'pay' => $r->pay]);
            $rows[] = ['key' => (string) $k, 'label' => $names[$k] ?? (string) $k] + $row + ['left' => $row['fees'] + $row['gifts'] + $row['income'] - $row['costs'] - $row['pay']];
        }

        return $rows;
    }

    /** Pay and advances to staff given out of the funds between two days (as Funds\Support\FundReport reckons them), what was taken back left out. @return array<string, int> fund id => paisa */
    private static function payOfFunds(Business $business, string $from, string $until): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->whereIn('a.code', ['2020', '1110'])->whereNotNull('l.fund_id')->whereBetween('l.entry_date', [$from, $until])
            ->groupBy('l.fund_id')->selectRaw('l.fund_id, sum(l.debit - l.credit) as paisa')->pluck('paisa', 'fund_id')->map(fn (mixed $n) => (int) $n)->filter()->all();
    }

    /** @param list<array<string, mixed>> $rows @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    public static function sheet(array $rows, string $by): array
    {
        $columns = self::columns();
        $cells = fn (array $r) => ['label' => $r['label']] + array_combine($columns, array_map(fn (string $c) => Fmt::money((int) $r[$c]), $columns));

        return [
            'columns' => [['key' => 'label', 'label' => (string) __('school_costs.report.columns.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('school_costs.report.columns.'.$c), 'money' => true, 'align' => 'right'], $columns)],
            'rows' => array_map($cells, $rows),
            'totals' => $rows === [] ? null : $cells(['label' => (string) __('reports.total')] + array_combine($columns, array_map(fn (string $c) => (int) array_sum(array_column($rows, $c)), $columns))),
        ];
    }

    /**
     * One fund between two days: what was given, spent on food, on pay and on the rest, and what is left; money that came and went.
     *
     * @return array{given: int, came_other: int, moved: int, food: int, pay: int, other: int, left: int}
     */
    public static function fund(Business $business, string $fundId, string $from, string $until): array
    {
        $row = collect(FundReport::month($business, $from, $until))->firstWhere('fund_id', $fundId);
        $sum = fn (string $side, \Closure $of) => (int) collect($row[$side] ?? [])->filter($of)->sum('paisa');
        $given = $sum('in', fn (array $h) => in_array($h['code'], SchoolGiftType::ACCOUNTS, true));
        [$food, $pay] = [$sum('out', fn (array $h) => $h['code'] === '5946'), $sum('out', fn (array $h) => $h['key'] === 'pay')];

        return ['given' => $given, 'came_other' => ($row['in_total'] ?? 0) - $given, 'moved' => ($row['moved_in'] ?? 0) - ($row['moved_out'] ?? 0), 'food' => $food, 'pay' => $pay, 'other' => ($row['out_total'] ?? 0) - $food - $pay, 'left' => $row['closing'] ?? 0];
    }
}
