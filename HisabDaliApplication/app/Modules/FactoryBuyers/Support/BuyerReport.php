<?php

namespace App\Modules\FactoryBuyers\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FactoryBuyers\Models\FactoryBuyerOrder;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M70.05 Orders of buyers, deliveries by day, what has to be made and the sums by buyer, product and month, on paper and in Excel. Added by hand (batch 42). */
final class BuyerReport
{
    public const ORDERS = 'commerce.factory.buyer_orders';

    public const DUE = 'commerce.factory.buyer_due';

    public const TO_MAKE = 'commerce.factory.buyer_to_make';

    public const SUMMARY = 'commerce.factory.buyer_summary';

    private const MONEY = ['total', 'billed', 'back', 'paid', 'due', 'over'];

    private const PIECES = ['orders', 'ordered', 'given', 'left', 'store', 'making', 'short'];

    /** @param Collection<int, FactoryBuyerOrder> $orders @param array<string, array<string, mixed>> $figures of BuyerBook::figures() */
    public static function orders(Business $b, User $user, Collection $orders, array $figures, string $tab, string $format): Response
    {
        $rows = $orders->map(function (FactoryBuyerOrder $o) use ($figures) {
            $of = $figures[(string) $o->getKey()];

            return ['number' => $o->number(), 'buyer' => $o->buyer(), 'buyer_number' => (string) $o->buyer_number, 'day' => Fmt::date($o->needed_on->toDateString()), 'state' => __('factory_buyers.states.'.$of['state'])] + self::money($of, ['total', 'paid', 'due', 'over']);
        })->all();

        return self::respond($b, $user, self::ORDERS, self::day(), ['number', 'buyer', 'buyer_number', 'day', 'state', 'total', 'paid', 'due', 'over'], $rows, ['number' => __('factory_buyers.total')] + self::money(array_combine($k = ['total', 'paid', 'due', 'over'], array_map(fn (string $x) => (int) array_sum(array_column($figures, $x)), $k)), $k), [__('factory_buyers.columns.state') => __('factory_buyers.tabs.'.$tab)], $format);
    }

    /** @param list<array<string, mixed>> $rows of BuyerBook::due() */
    public static function due(Business $b, User $user, array $rows, string $format): Response
    {
        $out = [];

        foreach ($rows as $r) {
            foreach ($r['goods'] as $g) {
                $out[] = ['day' => Fmt::date($r['day']), 'number' => $r['order']->number(), 'buyer' => $r['order']->buyer(), 'good' => $g['name'], 'left' => Fmt::qty($g['left'], $g['unit']), 'store' => Fmt::qty($g['store'], $g['unit'])];
            }
        }

        return self::respond($b, $user, self::DUE, self::day(), ['day', 'number', 'buyer', 'good', 'left', 'store'], $out, null, [], $format);
    }

    /** @param list<array<string, mixed>> $rows of BuyerBook::toMake() */
    public static function toMake(Business $b, User $user, array $rows, string $format): Response
    {
        $keys = ['ordered', 'given', 'store', 'making', 'short'];

        return self::respond($b, $user, self::TO_MAKE, self::day(), ['good', ...$keys, 'day'], array_map(fn (array $r) => ['good' => $r['name'], 'day' => Fmt::date($r['first'])] + array_combine($keys, array_map(fn (string $k) => Fmt::qty($r[$k], $r['unit']), $keys)), $rows), null, [], $format);
    }

    /** @param array{rows: list<array<string, mixed>>, sum: array<string, int>} $sum of BuyerBook::summary() */
    public static function summary(Business $b, User $user, ReportPeriod $p, array $sum, string $by, string $format): Response
    {
        if ($by === 'product') {
            $rows = array_map(fn (array $r) => ['good' => $r['name'], 'ordered' => Fmt::qty($r['ordered'], $r['unit']), 'given' => Fmt::qty($r['given'], $r['unit']), 'left' => Fmt::qty($r['left'], $r['unit']), 'billed' => Fmt::money($r['billed'])], $sum['rows']);

            return self::respond($b, $user, self::SUMMARY, $p, ['good', 'ordered', 'given', 'left', 'billed'], $rows, ['good' => __('factory_buyers.total'), 'billed' => Fmt::money($sum['sum']['billed'])], [], $format);
        }

        $rows = array_map(fn (array $r) => [$by => self::name($by, $r['name']), 'orders' => Fmt::count($r['orders'])] + self::money($r, self::MONEY), $sum['rows']);

        return self::respond($b, $user, self::SUMMARY, $p, [$by, 'orders', ...self::MONEY], $rows, [$by => __('factory_buyers.total'), 'orders' => Fmt::count($sum['sum']['orders'])] + self::money($sum['sum'], self::MONEY), [], $format);
    }

    public static function name(string $by, string $key): string
    {
        return $by === 'month' ? Fmt::month($key) : $key;
    }

    /** @param array<string, mixed> $of @param list<string> $keys @return array<string, string> */
    private static function money(array $of, array $keys): array
    {
        return array_combine($keys, array_map(fn (string $k) => Fmt::money((int) $of[$k]), $keys));
    }

    private static function day(): ReportPeriod
    {
        return ReportPeriod::make('custom', BuyerSettings::today(), BuyerSettings::today());
    }

    /** @param list<string> $keys @param list<array<string, mixed>> $rows @param array<string, mixed>|null $totals @param array<string, string> $filters */
    private static function respond(Business $b, User $user, string $key, ReportPeriod $p, array $keys, array $rows, ?array $totals, array $filters, string $format): Response
    {
        return ReportExport::respond($b, $user, ReportRegistry::find($key), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('factory_buyers.columns.'.$k), 'money' => in_array($k, self::MONEY, true), 'align' => in_array($k, [...self::MONEY, ...self::PIECES], true) ? 'right' : 'left'], $keys), $rows, $totals, $format, true, $filters);
    }
}
