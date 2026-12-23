<?php

namespace App\Modules\FreeProfit\Support;

use App\Models\Business;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeTime\Models\FreeTime;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M47.06 What the projects of a freelancer brought in, read from the ledger
 * by the operation of the project and never stored, all in taka:
 *
 *   invoiced  4962, the invoices less their discounts
 *   income    every other income written on the project (cash incentive)
 *   rate      4963 less 5997, gained and lost on rates; may be minus
 *   market    5998 marketplace fees, transfer 5999 withdrawal and transfer
 *   team      5976, other: every other expense written on the project
 *   cost      market + transfer + team + other
 *   profit    invoiced + income + rate - cost
 *   minutes   hours written on it (FreeTime), charged or not
 *
 * Costs without a project are not shared out: rest() says how much they
 * are. The entry that closes a year does not count. Added by hand (batch 29).
 */
final class Profit
{
    public const INVOICED = '4962';

    /** Account => column; every other expense account is "other". */
    private const COST = ['5998' => 'market', '5999' => 'transfer', '5976' => 'team'];

    public const COSTS = ['market', 'transfer', 'team', 'other'];

    public const START = ['invoiced' => 0, 'income' => 0, 'rate' => 0, 'market' => 0, 'transfer' => 0, 'team' => 0, 'other' => 0, 'cost' => 0, 'profit' => 0, 'minutes' => 0];

    /**
     * By project and month: everything the pages add up in their own way.
     *
     * @param  list<string>|null  $ids  projects of this business; null = all
     * @return array<string, array<string, array<string, int>>> project id => "2026-12" => as START
     */
    public static function table(Business $business, ?array $ids, ?string $from = null, ?string $until = null): array
    {
        $out = [];
        $lines = self::lines($business, $from, $until)->join('free_projects as p', 'p.operation_id', '=', 'l.operation_id')->when($ids !== null, fn (Builder $q) => $q->whereIn('p.id', $ids))
            ->groupByRaw("p.id, to_char(l.entry_date, 'YYYY-MM'), a.code, a.account_type")->selectRaw("p.id, to_char(l.entry_date, 'YYYY-MM') as month, a.code, a.account_type, sum(l.credit - l.debit) as net")->get();

        foreach ($lines as $line) {
            $row = $out[$line->id][$line->month] ?? self::START;
            $out[$line->id][$line->month] = self::put($row, $line);
        }

        $times = FreeTime::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($ids !== null, fn ($q) => $q->whereIn('project_id', $ids))->when($from, fn ($q) => $q->where('on_day', '>=', $from))->when($until, fn ($q) => $q->where('on_day', '<=', $until))
            ->groupByRaw("project_id, to_char(on_day, 'YYYY-MM')")->toBase()->selectRaw("project_id, to_char(on_day, 'YYYY-MM') as month, sum(minutes) as n")->get();

        foreach ($times as $time) {
            $out[$time->project_id][$time->month] ??= self::START;
            $out[$time->project_id][$time->month]['minutes'] = (int) $time->n;
        }

        return $out;
    }

    /** One project, all together. @return array<string, int> */
    public static function of(FreeProject $project, ?string $from = null, ?string $until = null): array
    {
        return self::sum(self::table(Business::query()->findOrFail($project->business_id), [(string) $project->getKey()], $from, $until)[(string) $project->getKey()] ?? []);
    }

    /** Income and costs of the business that stand on none of these projects. @return array{cost: int, income: int} income with what was gained and lost on rates */
    public static function rest(Business $business, ?string $from = null, ?string $until = null): array
    {
        $row = self::START;

        foreach (self::lines($business, $from, $until)->whereNotExists(fn (Builder $q) => $q->from('free_projects as p')->whereColumn('p.operation_id', 'l.operation_id'))->groupBy('a.code', 'a.account_type')->selectRaw('a.code, a.account_type, sum(l.credit - l.debit) as net')->get() as $line) {
            $row = self::put($row, $line);
        }

        return ['cost' => $row['cost'], 'income' => $row['invoiced'] + $row['income'] + $row['rate']];
    }

    /** Several rows together. @param iterable<array<string, int>> $rows @return array<string, int> */
    public static function sum(iterable $rows): array
    {
        $out = self::START;

        foreach ($rows as $row) {
            foreach ($out as $key => $sum) {
                $out[$key] = $sum + (int) ($row[$key] ?? 0);
            }
        }

        return $out;
    }

    /** Percent of what came in, with one place; null without income. @param array<string, int> $row */
    public static function margin(array $row): ?float
    {
        $in = $row['invoiced'] + $row['income'];

        return $in <= 0 ? null : round($row['profit'] * 100 / $in, 1);
    }

    /** What is left for one hour of work, in paisa, half up; null while no hours are written. @param array<string, int> $row */
    public static function anHour(array $row): ?int
    {
        if ($row['minutes'] <= 0) {
            return null;
        }

        $hour = intdiv(abs($row['profit']) * 60 + intdiv($row['minutes'], 2), $row['minutes']);

        return $row['profit'] < 0 ? -$hour : $hour;
    }

    /** @param array<string, int> $row @return array<string, int> */
    private static function put(array $row, object $line): array
    {
        $net = (int) $line->net;

        if (in_array($line->code, ['4963', '5997'], true)) {
            $row['rate'] += $net;
        } elseif ($line->account_type === 'income') {
            $row[$line->code === self::INVOICED ? 'invoiced' : 'income'] += $net;
        } else {
            $row[self::COST[$line->code] ?? 'other'] -= $net;
            $row['cost'] -= $net;
        }

        $row['profit'] += $net;

        return $row;
    }

    private static function lines(Business $business, ?string $from, ?string $until): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->whereIn('a.account_type', ['income', 'expense'])->where('l.is_closing', false)
            ->when($from, fn (Builder $q) => $q->where('l.entry_date', '>=', $from))->when($until, fn (Builder $q) => $q->where('l.entry_date', '<=', $until));
    }
}
