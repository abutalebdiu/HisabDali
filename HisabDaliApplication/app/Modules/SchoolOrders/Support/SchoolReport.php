<?php

namespace App\Modules\SchoolOrders\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SchoolOrders\Models\School;
use App\Modules\SchoolOrders\Models\SchoolOrder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M66.03 Dues, statement, orders, what to buy and the sums of schools, on paper and in Excel. Added by hand (batch 39). */
final class SchoolReport
{
    public const DUES = 'commerce.book_shop.school_dues';

    public const STATEMENT = 'commerce.book_shop.school_statement';

    public const ORDERS = 'commerce.book_shop.school_orders';

    public const TO_BUY = 'commerce.book_shop.school_to_buy';

    public const SUMMARY = 'commerce.book_shop.school_summary';

    /** @param Collection<int, School> $schools @param array<string, array<string, mixed>> $dues of SchoolDues::of() @param array<string, string> $filters */
    public static function dues(Business $b, User $user, Collection $schools, array $dues, array $filters, string $format): Response
    {
        $rows = [];

        foreach ($schools as $s) {
            $of = $dues[(string) $s->getKey()];

            foreach ($of['bills'] as $r) {
                $rows[] = ['school' => $s->label(), 'bill' => $r['number'], 'day' => Fmt::date($r['day']), 'total' => Fmt::money($r['total']), 'left' => Fmt::money($r['open']), 'over' => $r['over'] ? Fmt::count($r['over']) : ''];
            }
            $of['free'] === 0 || $rows[] = ['school' => $s->label(), 'bill' => __('school_orders.free.row'), 'day' => '', 'total' => '', 'left' => Fmt::money(-$of['free']), 'over' => ''];
            $of['rest'] === 0 || $rows[] = ['school' => $s->label(), 'bill' => __('school_orders.dues.'.($of['rest'] > 0 ? 'rest' : 'ahead')), 'day' => '', 'total' => '', 'left' => Fmt::money($of['rest']), 'over' => ''];
        }

        return self::respond($b, $user, self::DUES, self::today(), ['school', 'bill', 'day', 'total', 'left', 'over'], $rows, ['school' => __('school_orders.total'), 'left' => Fmt::money((int) $schools->sum(fn (School $s) => $dues[(string) $s->getKey()]['owed']))], $filters, $format);
    }

    /** @param list<array<string, mixed>> $rows oldest first */
    public static function statement(Business $b, User $user, School $school, array $rows, int $left, string $format): Response
    {
        $lines = array_map(fn (array $r) => ['day' => Fmt::date($r['day']), 'what' => $r['what'], 'said' => $r['said'], 'number' => (string) $r['number'], 'change' => Fmt::money($r['change']), 'left' => Fmt::money($r['left'])], $rows);
        $days = array_column($rows, 'day');

        return self::respond($b, $user, self::STATEMENT, ReportPeriod::make('custom', $days === [] ? SchoolSettings::today() : min($days), SchoolSettings::today()), ['day', 'what', 'said', 'number', 'change', 'left'], $lines, ['day' => __('school_orders.total'), 'left' => Fmt::money($left)], [__('schools.singular') => $school->label()], $format);
    }

    /** @param Collection<int, SchoolOrder> $orders @param array<string, array<string, mixed>> $figures of OrderBook::figures() */
    public static function orders(Business $b, User $user, Collection $orders, array $figures, string $tab, string $format): Response
    {
        $rows = $orders->map(function (SchoolOrder $o) use ($figures) {
            $of = $figures[(string) $o->getKey()];

            return ['number' => $o->number(), 'school' => $o->school->label(), 'needed' => $o->needed_by === null ? '' : Fmt::date($o->needed_by->toDateString()), 'state' => __('school_orders.states.'.$of['state']), 'pieces' => Fmt::qty($of['pieces']), 'out' => Fmt::qty($of['out']), 'ordered' => Fmt::money($of['ordered']), 'billed' => Fmt::money($of['billed']), 'paid' => Fmt::money($of['paid']), 'left' => Fmt::money($of['owed'])];
        })->all();
        $sum = fn (string $k) => Fmt::money((int) array_sum(array_column($figures, $k)));

        return self::respond($b, $user, self::ORDERS, self::today(), ['number', 'school', 'needed', 'state', 'pieces', 'out', 'ordered', 'billed', 'paid', 'left'], $rows, ['number' => __('school_orders.total'), 'ordered' => $sum('ordered'), 'billed' => $sum('billed'), 'paid' => $sum('paid'), 'left' => $sum('owed')], [__('school_orders.columns.state') => __('school_orders.tabs.'.$tab)], $format);
    }

    /** @param array<string, mixed> $list of OrderBook::toBuy() @param array<string, string> $filters */
    public static function toBuy(Business $b, User $user, array $list, array $filters, string $format): Response
    {
        $rows = [];

        foreach ($list['groups'] as $publisher => $goods) {
            foreach ($goods as $g) {
                $rows[] = ['publisher' => $publisher === '' ? __('school_orders.no_publisher') : $publisher, 'good' => $g['name'], 'need' => Fmt::qty($g['need'], $g['unit']), 'have' => Fmt::qty($g['have'], $g['unit']), 'short' => Fmt::qty($g['short'], $g['unit'])];
            }
        }

        return self::respond($b, $user, self::TO_BUY, self::today(), ['publisher', 'good', 'need', 'have', 'short'], $rows, null, $filters, $format);
    }

    /** @param array<string, mixed> $sum of OrderBook::summary() */
    public static function summary(Business $b, User $user, ReportPeriod $p, array $sum, string $by, string $format): Response
    {
        $rows = array_map(fn (array $r) => [$by => $r['name'], 'orders' => Fmt::count($r['orders']), 'ordered_qty' => Fmt::qty($r['ordered_qty']), 'ordered' => Fmt::money($r['ordered']), 'billed_qty' => Fmt::qty($r['billed_qty']), 'billed' => Fmt::money($r['billed'])], $sum['rows']);

        return self::respond($b, $user, self::SUMMARY, $p, [$by, 'orders', 'ordered_qty', 'ordered', 'billed_qty', 'billed'], $rows, [$by => __('school_orders.total'), 'ordered' => Fmt::money($sum['ordered']), 'billed' => Fmt::money($sum['billed'])], [], $format);
    }

    private static function today(): ReportPeriod
    {
        return ReportPeriod::make('custom', SchoolSettings::today(), SchoolSettings::today());
    }

    /** @param list<string> $keys @param list<array<string, mixed>> $rows @param array<string, mixed>|null $totals @param array<string, string> $filters */
    private static function respond(Business $b, User $user, string $key, ReportPeriod $p, array $keys, array $rows, ?array $totals, array $filters, string $format): Response
    {
        $money = ['total', 'left', 'change', 'ordered', 'billed', 'paid'];
        $right = [...$money, 'over', 'pieces', 'out', 'need', 'have', 'short', 'orders', 'ordered_qty', 'billed_qty'];

        return ReportExport::respond($b, $user, ReportRegistry::find($key), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('school_orders.columns.'.$k), 'money' => in_array($k, $money, true), 'align' => in_array($k, $right, true) ? 'right' : 'left'], $keys), $rows, $totals, $format, true, $filters);
    }
}
