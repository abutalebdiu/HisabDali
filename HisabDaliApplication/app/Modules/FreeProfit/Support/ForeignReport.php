<?php

namespace App\Modules\FreeProfit\Support;

use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FreeMoney\Support\Remittances;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M47.06 Money that came from abroad, for the tax adviser: day, from whom,
 * currency, rate, taka, what the bank took as tax, the certificate and
 * whether the paper is there. It works out no tax and never says that an
 * income is free of tax. Added by hand (batch 29).
 */
final class ForeignReport
{
    public const KEY = 'service.freelance.foreign_earnings';

    /**
     * @param  bool  $missingFirst  papers that are missing on top (the page), or by day (print and files)
     * @return array{rows: Collection<int, array<string, mixed>>, months: list<array<string, mixed>>, paisa: int, tax: int, incentive: int, missing: int, by_currency: array<string, int>}
     */
    public static function of(Business $business, ReportPeriod $period, bool $missingFirst = true): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $rows = Remittances::rows($business, $from, $to)->sortBy('day')->values();
        $incentive = self::incentive($business, $from, $to);
        $months = [];

        foreach ($rows->map(fn (array $r) => substr($r['day'], 0, 7))->concat(array_keys($incentive))->unique()->sort() as $month) {
            $those = $rows->filter(fn (array $r) => str_starts_with($r['day'], $month));
            $months[] = ['month' => $month, 'by_currency' => self::currencies($those), 'paisa' => (int) $those->sum('paisa'), 'tax' => (int) $those->sum('tax_paisa'), 'incentive' => $incentive[$month] ?? 0, 'missing' => $those->where('paper', false)->count()];
        }

        return ['rows' => $missingFirst ? $rows->sortBy(fn (array $r) => ($r['paper'] ? '1' : '0').$r['day'])->values() : $rows, 'months' => $months, 'paisa' => (int) $rows->sum('paisa'), 'tax' => (int) $rows->sum('tax_paisa'), 'incentive' => array_sum($incentive), 'missing' => $rows->where('paper', false)->count(), 'by_currency' => self::currencies($rows)];
    }

    /** @return list<array<string, mixed>> */
    public static function columns(): array
    {
        $c = fn (string $k, bool $right = false) => ['key' => $k, 'label' => (string) __('free_profit.foreign.cols.'.$k)] + ($right ? ['align' => 'right', 'money' => true] : []);

        return [$c('day'), $c('from'), $c('sum', true), $c('rate', true), $c('taka', true), $c('tax', true), $c('account'), $c('certificate'), $c('paper'), $c('number')];
    }

    /** @param array<string, mixed> $row of Remittances::rows() @return array<string, string> */
    public static function cells(array $row): array
    {
        return ['day' => Fmt::date($row['day']), 'from' => (string) $row['from'], 'sum' => Fx::showFull($row['minor'], $row['currency']), 'rate' => Display::digits(Fx::clean((string) $row['rate'])), 'taka' => Fmt::money($row['paisa']), 'tax' => $row['tax_paisa'] === 0 ? '—' : Fmt::money($row['tax_paisa']),
            'account' => (string) $row['account'], 'certificate' => (string) ($row['certificate_no'] ?: '—'), 'paper' => (string) __('free_profit.foreign.'.($row['paper'] ? 'paper_yes' : 'paper_no')), 'number' => (string) $row['number']];
    }

    /** @param array<string, mixed> $report @return array<string, string> */
    public static function totals(array $report): array
    {
        return ['day' => (string) __('reports.total'), 'sum' => self::words($report['by_currency']), 'taka' => Fmt::money($report['paisa']), 'tax' => Fmt::money($report['tax'])];
    }

    /** @return list<array<string, mixed>> */
    public static function monthColumns(): array
    {
        return array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('free_profit.foreign.months.'.$k)] + ($k === 'month' ? [] : ['align' => 'right', 'money' => $k !== 'missing']), ['month', 'sum', 'taka', 'tax', 'incentive', 'missing']);
    }

    /** @param array<string, mixed> $month @return array<string, string> */
    public static function monthCells(array $month): array
    {
        return ['month' => isset($month['month']) ? Fmt::month($month['month']) : (string) __('reports.total'), 'sum' => self::words($month['by_currency']) ?: '—', 'taka' => Fmt::money($month['paisa']), 'tax' => Fmt::money($month['tax']), 'incentive' => Fmt::money($month['incentive']), 'missing' => Display::number($month['missing'])];
    }

    /** What the head of a print or a file says besides. @param array<string, mixed> $report @param array<string, mixed> $settings @return array<string, string> */
    public static function notes(array $report, array $settings): array
    {
        return array_filter([(string) __('free_profit.foreign.months.incentive') => $report['incentive'] === 0 ? null : Fmt::money($report['incentive']), (string) __('free_profit.foreign.missing') => $report['missing'] === 0 ? null : Display::number($report['missing']), (string) __('free_profit.foreign.note') => (string) __('free_profit.foreign.no_word')]);
    }

    /** "$1,200, €300". @param array<string, int> $sums */
    public static function words(array $sums): string
    {
        return collect($sums)->map(fn (int $minor, string $currency) => Fx::showFull($minor, $currency))->implode(', ');
    }

    /** Cash incentive (4964) by month, whichever way it was written. @return array<string, int> */
    private static function incentive(Business $business, string $from, string $to): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.code', '4964')->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $to])
            ->groupByRaw("to_char(l.entry_date, 'YYYY-MM')")->selectRaw("to_char(l.entry_date, 'YYYY-MM') as month, sum(l.credit - l.debit) as n")->pluck('n', 'month')->map(fn ($n) => (int) $n)->filter()->all();
    }

    /** @param Collection<int, array<string, mixed>> $rows @return array<string, int> */
    private static function currencies(Collection $rows): array
    {
        return $rows->groupBy('currency')->map(fn (Collection $r) => (int) $r->sum('minor'))->sortKeys()->all();
    }
}
