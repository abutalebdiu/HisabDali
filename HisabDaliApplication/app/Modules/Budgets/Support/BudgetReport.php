<?php

namespace App\Modules\Budgets\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use Symfony\Component\HttpFoundation\Response;

/** M23.07 The month on paper, in Excel and as CSV, through the one way of every report (ReportExport: rights, limits, change log). Added by hand (batch 23). */
final class BudgetReport
{
    public const KEY = 'core.report.budget';

    public static function respond(Business $business, User $user, array $entry, Sheet $sheet, ?Asset $asset, string $format): Response
    {
        $top = $sheet->top();
        $rows = array_map(fn (array $l) => self::row($l['label'], $l['limit'], $l['used'], $l['percent'], $l['likely'], $l['state']), $sheet->lines);

        foreach ($sheet->others as $o) {
            $rows[] = ['name' => $o['label'], 'limit' => '—', 'used' => self::money($o['used']), 'left' => '—', 'percent' => '—', 'likely' => '—', 'state' => __('budgets.none')];
        }

        $filters = array_filter([
            __('budgets.month') => Months::label($sheet->month),
            __('budgets.asset') => $asset?->label(),
            __('budgets.guess_title') => $sheet->likely === null ? null : __('budgets.guess_help'),
        ]);

        return ReportExport::respond($business, $user, $entry, self::period($sheet->month), self::columns(), $rows,
            $sheet->isEmpty() ? null : ['name' => __($sheet->whole === null ? 'budgets.headings_together' : 'budgets.all')] + self::row('', $top['limit'], $top['used'], $top['percent'], $sheet->whole['likely'] ?? null, $top['state']),
            $format, true, $filters);
    }

    /** The days of the month that have been. */
    public static function period(string $month): ReportPeriod
    {
        return $month === Months::now() ? ReportPeriod::make('this_month') : ReportPeriod::make('custom', Months::first($month), Months::last($month));
    }

    private static function columns(): array
    {
        $c = fn (string $key, string $align = 'right') => ['key' => $key, 'label' => __('budgets.cols.'.$key), 'money' => in_array($key, ['limit', 'used', 'left', 'likely'], true), 'align' => $align];

        return [$c('name', 'left'), $c('limit'), $c('used'), $c('left'), $c('percent'), $c('likely'), $c('state', 'left')];
    }

    private static function row(string $name, int $limit, int $used, int $percent, ?int $likely, string $state): array
    {
        return ['name' => $name, 'limit' => self::money($limit), 'used' => self::money($used), 'left' => self::money($limit - $used), 'percent' => Fmt::count($percent).'%',
            'likely' => $likely === null ? '—' : self::money($likely), 'state' => __('budgets.states.'.($used > $limit ? 'over' : $state))];
    }

    /** With a plain minus sign, so that Excel reads a number. */
    private static function money(int $paisa): string
    {
        return str_replace('−', '-', Fmt::money($paisa));
    }
}
