<?php

namespace App\Modules\MfsEntries\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M65.02 How many cash in, cash out and recharges, and how much, by day or by
 * company. Only entries that stand, so the sums are those of the vouchers
 * mfs_entry in the ledger. Commission has its own page. Reads only. Added by
 * hand (batch 39).
 */
final class EntryReport
{
    public const REPORT = 'commerce.mfs_agent.entries';

    public const BY = ['day', 'float', 'kind'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, int>} */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        $names = MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('name', 'id');
        $group = ['day' => 'day', 'float' => 'float_id', 'kind' => 'kind'][$by];
        $sums = DB::table('mfs_entries')->where('business_id', $business->getKey())->whereNull('undone_at')->whereBetween('day', [$period->from->toDateString(), $period->to->toDateString()])
            ->groupByRaw($group === 'kind' ? 'kind' : $group.', kind')->selectRaw(($group === 'kind' ? 'kind AS key' : $group.'::text AS key').', kind, SUM(n) AS n, SUM(amount_paisa) AS paisa')->get();
        $rows = [];
        $all = self::blank();

        foreach ($sums as $s) {
            $rows[$s->key] ??= ['key' => $s->key] + self::blank();
            foreach ([&$rows[$s->key], &$all] as &$to) {
                $to[$s->kind.'_n'] += (int) $s->n;
                $to[$s->kind] += (int) $s->paisa;
                $to['n'] += (int) $s->n;
                $to['paisa'] += (int) $s->paisa;
            }
            unset($to);
        }

        $rows = array_map(fn (array $r) => ['name' => match ($by) {
            'day' => Display::date(CarbonImmutable::parse($r['key'])),
            'kind' => (string) __('mfs_entries.kinds.'.$r['key']),
            default => (string) ($names[$r['key']] ?? ''),
        }] + $r, array_values($rows));
        usort($rows, fn ($a, $b) => $by === 'kind' ? array_search($a['key'], MfsEntry::KINDS, true) <=> array_search($b['key'], MfsEntry::KINDS, true) : ($by === 'day' ? $a['key'] <=> $b['key'] : $a['name'] <=> $b['name']));

        return ['rows' => $rows, 'sums' => $rows === [] ? null : $all];
    }

    /** @return array<string, int> */
    private static function blank(): array
    {
        return ['in_n' => 0, 'in' => 0, 'out_n' => 0, 'out' => 0, 'recharge_n' => 0, 'recharge' => 0, 'n' => 0, 'paisa' => 0];
    }

    /** @return list<string> */
    private static function keys(string $by): array
    {
        return $by === 'kind' ? ['n', 'paisa'] : ['in_n', 'in', 'out_n', 'out', 'recharge_n', 'recharge'];
    }

    /** @return list<array<string, mixed>> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('mfs_entries.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('mfs_entries.report.cols.'.$c), 'numeric' => true, 'align' => 'right', 'money' => $c !== 'n' && ! str_ends_with($c, '_n')], self::keys($by))];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row, string $by): array
    {
        return ['name' => $row['name']] + collect(self::keys($by))->mapWithKeys(fn ($k) => [$k => $k === 'n' || str_ends_with($k, '_n') ? Display::number($row[$k]) : Money::show($row[$k])])->all();
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(fn ($r) => self::cells($r, $by), $report['rows']), self::totals($report, $by), $format, true, [(string) __('mfs_entries.report.by_word') => (string) __('mfs_entries.report.by.'.$by)]);
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report @return ?array<string, string> */
    public static function totals(array $report, string $by): ?array
    {
        return $report['sums'] === null ? null : self::cells(['name' => (string) __('reports.total')] + $report['sums'], $by);
    }
}
