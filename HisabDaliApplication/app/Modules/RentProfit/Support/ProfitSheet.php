<?php

namespace App\Modules\RentProfit\Support;

use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M55.06 The figures of HouseProfit as a table for the print and the files, and the times to choose from. Added by hand (batch 34). */
final class ProfitSheet
{
    public const KEY = 'home.rent.house_profit';

    private const MONEY = ['rent', 'bills', 'income', 'repairs', 'other', 'tax', 'let_off', 'left', 'in_hand', 'owed', 'advance'];

    /** @return list<array<string, mixed>> */
    public static function columns(): array
    {
        return [['key' => 'name', 'label' => (string) __('rent_profit.cols.name'), 'plain' => true], ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('rent_profit.cols.'.$k), 'money' => true, 'align' => 'right'], self::MONEY), ['key' => 'days', 'label' => (string) __('rent_profit.cols.days'), 'align' => 'right']];
    }

    /** Each house, its units below it, then what stands on no house. @param array<string, mixed> $report @return list<array<string, string>> */
    public static function rows(array $report): array
    {
        $out = [];

        foreach ($report['houses'] as $h) {
            $out[] = self::cells($h['name'], $h['sums'], $h);

            foreach ($h['units'] as $u) {
                $out[] = self::cells($h['name'].', '.$u['name'], $u['sums'], $u);
            }
        }

        array_filter($report['none']['sums']) === [] || $out[] = self::cells((string) __('rent_profit.none.title'), $report['none']['sums'], []);

        return $out;
    }

    /** @param array<string, mixed> $report @return array<string, string> */
    public static function totals(array $report): array
    {
        return self::cells((string) __('reports.total'), $report['total'], ['owed' => $report['owed'], 'advance' => $report['advance'], 'days' => array_sum(array_column($report['houses'], 'days'))]);
    }

    /** What the head of a print or file says besides. @return array<string, string> */
    public static function notes(): array
    {
        return [(string) __('rent_profit.how.title') => (string) __('rent_profit.how.count')];
    }

    /** Links to whole months and years besides the usual ones. @return list<array{label: string, from: string, to: string}> */
    public static function times(string $today): array
    {
        $now = CarbonImmutable::parse($today)->startOfMonth();
        $out = [];

        for ($i = 2; $i <= 12; $i++) {
            $m = $now->subMonths($i);
            $out[] = ['label' => Fmt::month($m->format('Y-m')), 'from' => $m->toDateString(), 'to' => $m->endOfMonth()->toDateString()];
        }

        $year = $now->year - 1;
        $fiscal = $now->month >= 7 ? $year : $year - 1;

        return [['label' => (string) __('rent_profit.year', ['year' => Display::digits((string) $year)]), 'from' => $year.'-01-01', 'to' => $year.'-12-31'],
            ['label' => (string) __('rent_profit.fiscal', ['year' => Display::digits($fiscal.'-'.substr((string) ($fiscal + 1), 2))]), 'from' => $fiscal.'-07-01', 'to' => ($fiscal + 1).'-06-30'], ...$out];
    }

    public static function isTime(ReportPeriod $period, array $time): bool
    {
        return $period->from->toDateString() === $time['from'] && $period->to->toDateString() === $time['to'];
    }

    /** @param array<string, int> $sums @param array<string, mixed> $more @return array<string, string> */
    private static function cells(string $name, array $sums, array $more): array
    {
        $all = $sums + ['owed' => $more['owed'] ?? 0, 'advance' => $more['advance'] ?? 0];

        return ['name' => $name] + array_combine(self::MONEY, array_map(fn (string $k) => Fmt::money((int) $all[$k]), self::MONEY)) + ['days' => ($more['days'] ?? 0) > 0 ? Display::number($more['days']) : ''];
    }
}
