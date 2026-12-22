<?php

namespace App\Modules\CommerceReports\Controllers;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Controllers\CoreReportController;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M23.05 What the seller's four reports share: the page, the choices above it and how figures become text. Added by hand (batch 16). */
abstract class SellerReportController extends CoreReportController
{
    protected const VIEW = 'commerce_reports::panel.report';

    /**
     * @param  list<array{0: string, 1: string, 2?: string}>  $columns  key, kind (text, count or money) and a label key of commerce_reports.columns
     * @param  list<array<string, string>>  $rows
     * @param  array<string, string>|null  $totals
     * @param  array<string, mixed>  $data  selects, boxes, notes, keep
     */
    protected function page(Request $request, array $open, array $columns, array $rows, ?array $totals, array $words, array $data): Response|View
    {
        /** @var array{0: Business, 1: User, 2: array, 3: ReportPeriod, 4: bool} $open */
        [$business, $user, $entry, $period, $money] = $open;
        $columns = array_map(fn (array $c) => ['key' => $c[0], 'label' => (string) __('commerce_reports.columns.'.($c[2] ?? $c[0])), 'money' => $c[1] === 'money', 'align' => $c[1] === 'text' ? 'left' : 'right'], $columns);

        return $this->respond($request, $business, $user, $entry, $period, $columns, $rows, $totals, $money, $words, self::VIEW, $data + ['selects' => [], 'boxes' => [], 'notes' => [], 'keep' => []]);
    }

    /** One of the choices, or the first of them. @param list<string> $of */
    protected function one(Request $request, string $name, array $of): string
    {
        $value = $request->query($name);

        return is_string($value) && in_array($value, $of, true) ? $value : $of[0];
    }

    /** A filter: one of the choices or nothing. @param list<string> $of */
    protected function maybe(Request $request, string $name, array $of): ?string
    {
        $value = $request->query($name);

        return is_string($value) && in_array($value, array_map(strval(...), $of), true) ? $value : null;
    }

    /** @param array<string, string> $options @return array<string, mixed> for core_reports::partials.select */
    protected function select(string $name, array $options, ?string $value, bool $all = false): array
    {
        return ['name' => $name, 'id' => 'f_'.$name, 'label' => __('commerce_reports.filters.'.$name), 'options' => $options, 'value' => $value, 'all' => $all ? __('core_reports.all') : null];
    }

    /** @param list<string> $keys @return array<string, string> */
    protected function groups(array $keys): array
    {
        return array_combine($keys, array_map(fn (string $k) => (string) __('commerce_reports.group_by.'.$k), $keys));
    }

    /** The figures of a row as text. @param list<string> $counts @param list<string> $money @return array<string, string> */
    protected function figures(array $row, array $counts, array $money): array
    {
        $out = [];

        foreach ($counts as $k) {
            $out[$k] = Fmt::count((int) $row[$k]);
        }

        foreach ($money as $k) {
            $out[$k] = Fmt::money((int) $row[$k]);
        }

        return $out;
    }

    /** The address of this same report grouped another way, for one day, month or value. @param array<string, string|null> $over */
    protected function link(Request $request, array $over): string
    {
        return $request->url().'?'.http_build_query(array_filter(array_replace($this->query($request), $over), filled(...)));
    }

    /** The days of a row "2026-12-22" or "2026-12" as a period, never outside the one shown. @return array{period: string, from: string, to: string} */
    protected function days(string $key, ReportPeriod $period): array
    {
        [$from, $to] = strlen($key) === 7 ? [$key.'-01', date('Y-m-t', strtotime($key.'-01'))] : [$key, $key];

        return ['period' => 'custom', 'from' => max($from, $period->from->toDateString()), 'to' => min($to, $period->to->toDateString())];
    }

    /** A total's first cell. */
    protected function rowsWord(int $n): string
    {
        return (string) __('core_reports.total_rows', ['n' => Fmt::count($n)]);
    }
}
