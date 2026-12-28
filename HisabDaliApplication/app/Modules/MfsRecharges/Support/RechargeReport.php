<?php

namespace App\Modules\MfsRecharges\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsCommissions\Support\CommissionRates;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsRecharges\Models\RechargeLoad;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/**
 * M65.04 Recharge of a time by company or by day: what was sold and what the
 * customers paid, the balance that was bought and what was paid for it, and
 * what was earned (by the rate at once, on packs, and on top of what was
 * bought). Commission that comes later stands in the report of commission.
 * Reads only. Added by hand (batch 39).
 */
final class RechargeReport
{
    public const REPORT = 'commerce.mfs_agent.recharge';

    public const BY = ['company', 'day'];

    private const COLS = ['n', 'amount', 'taken', 'paid', 'got', 'earned'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, int>} */
    public static function report(Business $business, string $from, string $to, string $by): array
    {
        $names = MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('name', 'id');
        $rows = [];
        $add = function (string $float, string $day, array $sums) use (&$rows, $by, $names) {
            $key = $by === 'day' ? $day : $float;
            $rows[$key] ??= ['name' => $by === 'day' ? Display::date(CarbonImmutable::parse($day)) : (string) $names[$float], 'key' => $key] + array_fill_keys(self::COLS, 0);

            foreach ($sums as $c => $sum) {
                $rows[$key][$c] += $sum;
            }
        };

        foreach (CommissionRates::expected($business, $from, $to, byDay: true, kind: 'recharge') as $r) {
            $add($r['float_id'], $r['day'], ['n' => $r['n'], 'amount' => $r['amount'], 'taken' => $r['amount'] + $r['extra'], 'earned' => $r['at_once'] + $r['extra']]);
        }

        foreach (RechargeLoad::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->standing()->whereBetween('day', [$from, $to])->groupBy('float_id', 'day')->selectRaw('float_id::text as id, day::text as on_day, sum(paid_paisa) as paid, sum(got_paisa) as got')->toBase()->get() as $l) {
            $add($l->id, $l->on_day, ['paid' => (int) $l->paid, 'got' => (int) $l->got, 'earned' => (int) $l->got - (int) $l->paid]);
        }

        usort($rows, fn ($a, $b) => $by === 'day' ? $b['key'] <=> $a['key'] : $a['name'] <=> $b['name']);

        return ['rows' => $rows, 'sums' => $rows === [] ? null : array_map(fn (string $c) => array_sum(array_column($rows, $c)), array_combine(self::COLS, self::COLS))];
    }

    /** What was earned is only for who may see commission, and so what the customers paid and what the balance cost: the difference is the same sum. @return list<array<string, mixed>> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('mfs_recharges.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('mfs_recharges.report.cols.'.$c), 'numeric' => true, 'align' => 'right', 'money' => in_array($c, ['taken', 'paid', 'earned'], true)], self::COLS)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        return ['name' => (string) $row['name'], 'n' => Display::number((int) $row['n'])] + array_map(fn ($n) => Money::show((int) $n), array_intersect_key($row, array_flip(array_slice(self::COLS, 1))));
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report @return array<string, string>|null */
    public static function totals(array $report): ?array
    {
        return $report['sums'] === null ? null : self::cells(['name' => (string) __('reports.total')] + $report['sums']);
    }

    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format, bool $money): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(self::cells(...), $report['rows']), self::totals($report), $format, $money, [(string) __('mfs_recharges.report.by_word') => (string) __('mfs_recharges.report.by.'.$by)]);
    }
}
