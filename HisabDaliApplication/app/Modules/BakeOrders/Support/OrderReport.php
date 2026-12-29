<?php

namespace App\Modules\BakeOrders\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M67.03 Orders for events, what has to be made and the sums by month and occasion, on paper and in Excel. Added by hand (batch 40). */
final class OrderReport
{
    public const ORDERS = 'commerce.bakery.event_orders';

    public const TO_MAKE = 'commerce.bakery.event_to_make';

    public const SUMMARY = 'commerce.bakery.event_summary';

    /** @param Collection<int, BakeOrder> $orders @param array<string, array<string, mixed>> $figures of OrderBook::figures() */
    public static function orders(Business $b, User $user, Collection $orders, array $figures, string $tab, string $format): Response
    {
        $rows = $orders->map(function (BakeOrder $o) use ($figures) {
            $of = $figures[(string) $o->getKey()];

            return ['number' => $o->number(), 'customer' => $o->customer(), 'occasion' => __('bake_orders.options.occasion.'.$o->occasion), 'day' => self::when($o->needed_on->toDateString(), $o->hour()), 'state' => __('bake_orders.states.'.$of['state']), 'total' => Fmt::money($of['total']), 'paid' => Fmt::money($of['paid']), 'due' => Fmt::money($of['due'])];
        })->all();
        $sum = fn (string $k) => Fmt::money((int) array_sum(array_column($figures, $k)));

        return self::respond($b, $user, self::ORDERS, self::day(), ['number', 'customer', 'occasion', 'day', 'state', 'total', 'paid', 'due'], $rows, ['number' => __('bake_orders.total'), 'total' => $sum('total'), 'paid' => $sum('paid'), 'due' => $sum('due')], [__('bake_orders.columns.state') => __('bake_orders.tabs.'.$tab)], $format);
    }

    /** @param list<array<string, mixed>> $rows of OrderBook::toMake() */
    public static function toMake(Business $b, User $user, array $rows, string $span, string $format): Response
    {
        return self::respond($b, $user, self::TO_MAKE, self::day(), ['day', 'good', 'qty', 'orders', 'have'], array_map(fn (array $r) => ['day' => self::when($r['day'], $r['first']), 'good' => $r['name'], 'qty' => Fmt::qty($r['qty'], $r['unit']), 'orders' => Fmt::count($r['orders']), 'have' => Fmt::qty($r['have'], $r['unit'])], $rows), null, [__('bake_orders.columns.day') => __('bake_orders.spans.'.$span)], $format);
    }

    /** @param array<string, mixed> $sum of OrderBook::summary() */
    public static function summary(Business $b, User $user, ReportPeriod $p, array $sum, string $by, string $format): Response
    {
        return self::respond($b, $user, self::SUMMARY, $p, [$by, 'orders', 'total', 'paid', 'due'], array_map(fn (array $r) => [$by => self::name($by, $r['name']), 'orders' => Fmt::count($r['orders']), 'total' => Fmt::money($r['total']), 'paid' => Fmt::money($r['paid']), 'due' => Fmt::money($r['due'])], $sum['rows']),
            [$by => __('bake_orders.total'), 'orders' => Fmt::count($sum['orders']), 'total' => Fmt::money($sum['total']), 'paid' => Fmt::money($sum['paid']), 'due' => Fmt::money($sum['due'])], [], $format);
    }

    public static function name(string $by, string $key): string
    {
        return $by === 'month' ? Fmt::month($key) : (string) __('bake_orders.options.occasion.'.$key);
    }

    /** "১৫-০১-২০২৭, ১০:০০" */
    public static function when(string $day, ?string $hour): string
    {
        return Fmt::date($day).($hour === null ? '' : ', '.Display::digits($hour));
    }

    private static function day(): ReportPeriod
    {
        return ReportPeriod::make('custom', OrderSettings::today(), OrderSettings::today());
    }

    /** @param list<string> $keys @param list<array<string, mixed>> $rows @param array<string, mixed>|null $totals @param array<string, string> $filters */
    private static function respond(Business $b, User $user, string $key, ReportPeriod $p, array $keys, array $rows, ?array $totals, array $filters, string $format): Response
    {
        $money = ['total', 'paid', 'due'];

        return ReportExport::respond($b, $user, ReportRegistry::find($key), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('bake_orders.columns.'.$k), 'money' => in_array($k, $money, true), 'align' => in_array($k, [...$money, 'qty', 'orders', 'have'], true) ? 'right' : 'left'], $keys), $rows, $totals, $format, true, $filters);
    }
}
