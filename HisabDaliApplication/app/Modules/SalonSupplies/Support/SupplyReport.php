<?php

namespace App\Modules\SalonSupplies\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Budgets\Support\Months;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/** M42.05 Cosmetics used, on the page, on paper, in Excel and as CSV: the same rows (SupplySums) with the same words. Added by hand (batch 26). */
final class SupplyReport
{
    public const KEY = 'service.salon.supplies';

    private const MONEY = ['cost', 'income', 'left'];

    /** Columns of a view; what costs and brings is for those who may read the books. @return list<string> */
    public static function columns(string $by, bool $money): array
    {
        $all = ['item' => ['name', 'planned', 'by_bill', 'by_hand', 'missing', 'corrected', 'held', 'cost'], 'service' => ['name', 'times', 'income', 'cost', 'part', 'left'], 'staff' => ['name', 'times', 'income', 'cost', 'part'], 'month' => ['name', 'uses', 'income', 'cost', 'part']][$by];

        return $money ? $all : array_values(array_diff($all, [...self::MONEY, 'part']));
    }

    /** @return array{rows: list<array<string, string>>, totals: array<string, string>} every cell as it is shown */
    public static function table(Business $business, string $by, string $from, string $to): array
    {
        $raw = match ($by) {
            'service' => SupplySums::byService($business, $from, $to),
            'staff' => SupplySums::byStaff($business, $from, $to),
            'month' => SupplySums::byMonth($business, $from, $to),
            default => SupplySums::byItem($business, $from, $to),
        };
        $part = fn (int $cost, int $income) => $income > 0 ? Display::digits(rtrim(rtrim(number_format($cost * 100 / $income, 1, '.', ''), '0'), '.')).'%' : '';
        $rows = array_map(function (array $r) use ($by, $business, $part) {
            $out = ['name' => $by === 'item' ? $r['item']->name : ($by === 'month' ? Months::label($r['month']) : $r['name']), 'cost' => Fmt::money($r['cost'])];

            if ($by === 'item') {
                return $out + array_map(fn (string $k) => $r[$k] == 0 ? '' : ($k === 'corrected' && $r[$k] > 0 ? '+' : '').StockQty::text($r['item'], number_format($r[$k], 3, '.', ''), $business), array_combine($q = ['planned', 'by_bill', 'by_hand', 'missing', 'corrected', 'held'], $q));
            }

            return $out + ['income' => Fmt::money($r['income']), 'part' => $part($r['cost'], $r['income'])] + ($by === 'month' ? ['uses' => Fmt::count($r['uses'])] : ['times' => $r['times'] == 0 ? '' : Display::quantity($r['times'])]) + (isset($r['left']) ? ['left' => Fmt::money($r['left'])] : []);
        }, $raw);
        $sum = fn (string $k) => array_sum(array_column($raw, $k));
        $totals = ['name' => (string) __('salon_supplies.columns.all'), 'cost' => Fmt::money((int) $sum('cost'))];

        if ($by !== 'item') {
            $totals += ['income' => Fmt::money((int) $sum('income')), 'part' => $part((int) $sum('cost'), (int) $sum('income'))] + ($by === 'service' ? ['left' => Fmt::money((int) $sum('left'))] : []);
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    /** @param array{rows: list<array<string, string>>, totals: array<string, string>} $table */
    public static function send(Business $business, User $user, ReportPeriod $period, string $by, array $table, bool $money, string $format): Response
    {
        $columns = array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('salon_supplies.columns.'.$c), 'money' => in_array($c, self::MONEY, true), 'align' => $c === 'name' ? 'left' : 'right'], self::columns($by, $money));

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), $period, $columns, $table['rows'], $table['rows'] === [] || ! $money ? null : $table['totals'], $format, $money, [__('salon_supplies.by_label') => __('salon_supplies.by.'.$by)]);
    }
}
