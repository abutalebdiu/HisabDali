<?php

namespace App\Modules\ConProfit\Support;

use App\Models\Business;
use App\Modules\ConMaterials\Support\SiteStock;
use App\Modules\ConProjects\Models\ConProject;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M45.06 What a contractor's projects earned, read from the ledger by the
 * operation of the project and never stored:
 *
 *   billed     4961, the running bills
 *   income     every other income written on the project (sold scrap)
 *   materials  5992, wages 5140, hire 5993, tax 5996, lost 5995 (security money)
 *   other      5994 and every other expense written on the project
 *   cost       all of these together; profit = billed + income - cost
 *
 * Work that is done but not billed is not counted, goods that still lie on
 * the site are not a cost yet, and costs without a project are not shared
 * out: overheads() says how much they are. The entry that closes a year does
 * not count. Added by hand (batch 28).
 */
final class Profit
{
    /** Account => kind of cost; every other expense account is "other". */
    public const KINDS = ['5992' => 'materials', '5140' => 'wages', '5993' => 'hire', '5996' => 'tax', '5995' => 'lost'];

    public const COSTS = ['materials', 'wages', 'hire', 'other', 'tax', 'lost'];

    public const BILLED = '4961';

    private const START = ['billed' => 0, 'income' => 0, 'materials' => 0, 'wages' => 0, 'hire' => 0, 'other' => 0, 'tax' => 0, 'lost' => 0, 'cost' => 0, 'profit' => 0];

    /**
     * Every project asked for is in the answer, also one without a line.
     *
     * @param  list<string>  $projectIds  ids of ConProject of this business
     * @param  string|null  $from  first day; null = from the start
     * @param  string|null  $until  last day; null = until now
     * @return array<string, array{billed: int, income: int, materials: int, wages: int, hire: int, other: int, tax: int, lost: int, cost: int, profit: int, contract: ?int, left_to_bill: ?int}>
     */
    public static function of(Business $business, array $projectIds, ?string $from = null, ?string $until = null): array
    {
        $projects = self::projects($business, $projectIds);
        $lines = self::lines($business, $from, $until)->whereIn('l.operation_id', $projects->pluck('operation_id')->all())
            ->groupBy('l.operation_id', 'a.code', 'a.account_type')->selectRaw('l.operation_id as k, a.code, a.account_type, sum(l.credit - l.debit) as net')->get()->groupBy('k');
        $out = [];

        foreach ($projects as $project) {
            $sums = self::sum($lines->get((string) $project->operation_id) ?? collect());
            $contract = $project->contract_paisa === null ? null : (int) $project->contract_paisa;
            $out[(string) $project->id] = $sums + ['contract' => $contract, 'left_to_bill' => $contract === null ? null : $contract - $sums['billed']];
        }

        return $out;
    }

    /**
     * One project by month, the latest first; months without a line are left out.
     *
     * @return array<string, array<string, int>> "2026-12" => as START
     */
    public static function months(ConProject $project, ?string $from = null, ?string $until = null): array
    {
        $business = Business::query()->findOrFail($project->business_id);

        return self::lines($business, $from, $until)->where('l.operation_id', $project->operation_id)
            ->groupByRaw("to_char(l.entry_date, 'YYYY-MM'), a.code, a.account_type")->selectRaw("to_char(l.entry_date, 'YYYY-MM') as k, a.code, a.account_type, sum(l.credit - l.debit) as net")
            ->get()->groupBy('k')->map(self::sum(...))->sortKeysDesc()->all();
    }

    /**
     * Expenses of the business that stand on none of its projects (rent of the office, salaries, SMS), and income likewise.
     *
     * @return array{cost: int, income: int}
     */
    public static function overheads(Business $business, ?string $from = null, ?string $until = null): array
    {
        $row = self::lines($business, $from, $until)->whereNotExists(fn (Builder $q) => $q->from('con_projects as p')->whereColumn('p.operation_id', 'l.operation_id'))
            ->selectRaw("coalesce(sum(case when a.account_type = 'expense' then l.debit - l.credit end), 0) as cost, coalesce(sum(case when a.account_type = 'income' then l.credit - l.debit end), 0) as income")->first();

        return ['cost' => (int) $row->cost, 'income' => (int) $row->income];
    }

    /** Value of the goods that lie on each site now (not a cost yet), as M45.04 counts it. @param iterable<ConProject> $projects @return array<string, int> */
    public static function onSite(iterable $projects): array
    {
        $projects = collect($projects);
        // A site without a store has nothing lying on it.
        $stored = $projects->filter(fn (ConProject $p) => $p->store_id !== null)->values();
        $figures = $stored->isEmpty() ? [] : SiteStock::figures((string) $stored->first()->business_id, $stored);

        return $projects->mapWithKeys(fn (ConProject $p) => [(string) $p->getKey() => (int) ($figures[(string) $p->getKey()]['on_site'] ?? 0)])->all();
    }

    /** The columns of several rows of of() together. @param iterable<array<string, ?int>> $rows @return array<string, int> */
    public static function total(iterable $rows): array
    {
        $out = self::START + ['contract' => 0, 'left_to_bill' => 0];

        foreach ($rows as $row) {
            foreach ($out as $key => $sum) {
                $out[$key] = $sum + (int) ($row[$key] ?? 0);
            }
        }

        return $out;
    }

    /** Profit in tenths of a percent of what was billed and earned; null without income. */
    public static function margin(array $row): ?float
    {
        $income = (int) $row['billed'] + (int) $row['income'];

        return $income <= 0 ? null : round($row['profit'] * 100 / $income, 1);
    }

    /** @param Collection<int, object> $lines @return array<string, int> */
    private static function sum(Collection $lines): array
    {
        $out = self::START;

        foreach ($lines as $line) {
            if ($line->account_type === 'income') {
                $out[$line->code === self::BILLED ? 'billed' : 'income'] += (int) $line->net;
            } else {
                $out[self::KINDS[$line->code] ?? 'other'] -= (int) $line->net;
            }
        }

        $out['cost'] = array_sum(array_intersect_key($out, array_flip(self::COSTS)));
        $out['profit'] = $out['billed'] + $out['income'] - $out['cost'];

        return $out;
    }

    /** @param list<string> $ids @return Collection<int, object> */
    private static function projects(Business $business, array $ids): Collection
    {
        return $ids === [] ? collect() : DB::table('con_projects')->where('business_id', $business->getKey())->whereIn('id', $ids)->get(['id', 'operation_id', 'contract_paisa']);
    }

    private static function lines(Business $business, ?string $from, ?string $until): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->whereIn('a.account_type', ['income', 'expense'])->where('l.is_closing', false)
            ->when($from, fn (Builder $q) => $q->where('l.entry_date', '>=', $from))->when($until, fn (Builder $q) => $q->where('l.entry_date', '<=', $until));
    }
}
