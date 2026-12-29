<?php

namespace App\Modules\FurnitureOrders\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Models\FurnitureOrderPiece;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SaleBuilder;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * M71.01 Orders for furniture in numbers, by the day they were ordered: by
 * month and by what was ordered. Sums come from the vouchers
 * (FurnitureMoney), cost from the ledger (OrderBook). Prices only for who sees
 * the money, cost and what is left only with the cost key. No names. Reads
 * only. Added by hand (batch 42).
 */
final class OrderReport
{
    public const REPORT = 'commerce.furniture.orders';

    public const BY = ['month', 'what'];

    private const COUNTS = ['n', 'pieces', 'done'];

    /** @return list<string> */
    private static function cols(string $by, bool $cost): array
    {
        return match (true) {
            $by === 'what' => ['n', 'pieces', 'worth'], $cost => ['n', 'pieces', 'done', 'worth', 'paid', 'due', 'price', 'cost', 'left'], default => ['n', 'pieces', 'done', 'worth', 'paid', 'due']
        };
    }

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, int>, off: array{n: int, kept: int, cost: int}} */
    public static function report(Business $business, ReportPeriod $period, string $by, bool $cost): array
    {
        $rows = [];
        $off = ['n' => 0, 'kept' => 0, 'cost' => 0];
        $cols = self::cols($by, $cost);

        FurnitureOrders::query($business)->whereBetween('ordered_on', [$period->from->toDateString(), $period->to->toDateString()])->with('pieces')->orderBy('ordered_on')->orderBy('id')->chunk(500, function (Collection $chunk) use ($business, $by, $cost, $cols, &$rows, &$off) {
            $money = FurnitureMoney::figuresOf($business, $chunk);
            $results = $cost ? OrderBook::results($business, $chunk) : [];

            foreach ($chunk as $order) {
                $id = (string) $order->getKey();
                $m = $money[$id];

                if ($order->state === FurnitureOrder::CANCELLED) {
                    $off['n']++;
                    $off['kept'] += $m['kept'];
                    $off['cost'] += $results[$id]['cost'] ?? 0;

                    continue;
                }

                if ($by === 'what') {
                    self::pieces($order, $rows, $cols);

                    continue;
                }

                $key = $order->ordered_on->format('Y-m');
                $rows[$key] ??= ['name' => Display::digits($order->ordered_on->format('m-Y'))] + array_fill_keys($cols, 0);
                // What is left is told only of those with a bill: before that nothing came in for what was spent.
                $r = $cost && $order->isBilled() ? $results[$id] : ['price' => 0, 'cost' => 0, 'left' => 0];

                foreach (['n' => 1, 'pieces' => (int) $order->pieces->sum('qty'), 'done' => $order->state === FurnitureOrder::DELIVERED ? 1 : 0, 'worth' => $m['total'], 'paid' => $m['paid'], 'due' => $m['due'], 'price' => $r['price'], 'cost' => $r['cost'], 'left' => $r['left']] as $c => $v) {
                    in_array($c, $cols, true) && $rows[$key][$c] += $v;
                }
            }
        });

        $by === 'month' ? ksort($rows) : uasort($rows, fn (array $a, array $b) => $b['pieces'] <=> $a['pieces']);
        $rows = array_values($rows);

        return ['rows' => $rows, 'sums' => $rows === [] ? null : array_combine($cols, array_map(fn (string $c) => (int) array_sum(array_column($rows, $c)), $cols)), 'off' => $off];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool, money?: bool}> */
    public static function columns(string $by, bool $cost): array
    {
        return [['key' => 'name', 'label' => (string) __('furniture_orders.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('furniture_orders.report.cols.'.$c), 'numeric' => true, 'align' => 'right', 'money' => ! in_array($c, self::COUNTS, true)], self::cols($by, $cost))];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        $out = [];

        foreach ($row as $c => $v) {
            $out[$c] = $c === 'name' ? (string) $v : (in_array($c, self::COUNTS, true) ? Display::number((int) $v) : Money::signed((int) $v));
        }

        return $out;
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, bool $cost, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by, $cost), array_map(self::cells(...), $report['rows']), $report['sums'] === null ? null : ['name' => (string) __('reports.total')] + self::cells($report['sums']), $format, true, [(string) __('furniture_orders.report.by_word') => (string) __('furniture_orders.report.by.'.$by)]);
    }

    /** Each kind of furniture with its share of the discount. The names are what a person typed; the same word is one row. @param array<string, array<string, mixed>> $rows @param list<string> $cols */
    private static function pieces(FurnitureOrder $order, array &$rows, array $cols): void
    {
        $worth = $order->pieces->pluck('paisa')->map(fn ($p) => (int) $p)->values()->all();
        $less = array_sum($worth) > 0 ? SaleBuilder::spread(min(array_sum($worth), $order->discount_paisa), $worth) : [];
        $seen = [];

        foreach ($order->pieces->values() as $i => $p) {
            /** @var FurnitureOrderPiece $p */
            $key = mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($p->what)));
            $rows[$key] ??= ['name' => $p->what] + array_fill_keys($cols, 0);
            $rows[$key]['n'] += isset($seen[$key]) ? 0 : 1;
            $rows[$key]['pieces'] += $p->qty;
            $rows[$key]['worth'] += $worth[$i] - ($less[$i] ?? 0);
            $seen[$key] = true;
        }
    }
}
