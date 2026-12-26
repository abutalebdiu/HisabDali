<?php

namespace App\Modules\ClothGoods\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\ClothGoods\Models\ClothVariant;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M62.01 The clothes with what is left of each size, and what was sold, on paper, in Excel and as CSV. Added by hand (batch 37). */
final class ClothReport
{
    public const GOODS = 'commerce.tailoring.cloth_goods';

    public const SOLD = 'commerce.tailoring.cloth_sold';

    /** @param Collection<int, ClothGood> $goods @param array<string, string> $filters */
    public static function goods(Business $b, User $user, Collection $goods, array $filters, string $format): Response
    {
        $rows = [];
        $all = ClothVariant::query()->withoutGlobalScope('business')->whereIn('cloth_good_id', $goods->map(fn (ClothGood $g) => (string) $g->getKey())->all())->with(['item.baseUnit', 'item.stockCost'])->orderBy('created_at')->orderBy('id')->get()->groupBy('cloth_good_id');

        foreach ($goods as $good) {
            $of = ($all[(string) $good->getKey()] ?? collect())->filter(fn (ClothVariant $v) => $v->active());

            foreach (ClothList::designs($of) as $design) {
                $grid = ClothList::grid($of, $design);

                foreach ($grid['sizes'] as $size) {
                    foreach ($grid['cells']['s'.$size] ?? [] as $v) {
                        $rows[] = ['name' => $good->name, 'design' => $v->design, 'colour' => $v->colour, 'size' => Display::digits($v->size), 'code' => (string) $v->item->code, 'left' => StockQty::text($v->item, $v->item->stockQty()), 'price' => $v->item->sell_price === null ? '' : Display::money($v->item->sell_price)];
                    }
                }
            }
        }

        $today = now('Asia/Dhaka')->toDateString();

        return self::respond($b, $user, self::GOODS, ReportPeriod::make('custom', $today, $today), ['name', 'design', 'colour', 'size', 'code', 'left', 'price'], $rows, null, $filters, $format);
    }

    /** @param array{rows: Collection<int, array<string, mixed>>, paisa: int, qty: string} $sold @param array<string, string> $filters */
    public static function sold(Business $b, User $user, ReportPeriod $p, array $sold, array $filters, string $format): Response
    {
        $rows = $sold['rows']->filter(fn (array $r) => $r['qty'] != 0.0 || $r['paisa'] !== 0)->sortByDesc('paisa')->map(fn (array $r) => [
            'name' => $r['variant']->good->name, 'design' => $r['variant']->design, 'colour' => $r['variant']->colour, 'size' => Display::digits($r['variant']->size),
            'sold' => StockQty::text($r['variant']->item, $r['qty']), 'left' => StockQty::text($r['variant']->item, $r['left']), 'sum' => Fmt::money($r['paisa']),
        ])->values()->all();

        return self::respond($b, $user, self::SOLD, $p, ['name', 'design', 'colour', 'size', 'sold', 'left', 'sum'], $rows, ['name' => __('cloth_goods.sold.total'), 'sold' => $sold['qty'], 'sum' => Fmt::money($sold['paisa'])], $filters, $format);
    }

    /** @param list<string> $keys @param list<array<string, string>> $rows @param array<string, string>|null $totals @param array<string, string> $filters */
    private static function respond(Business $b, User $user, string $key, ReportPeriod $p, array $keys, array $rows, ?array $totals, array $filters, string $format): Response
    {
        return ReportExport::respond($b, $user, ReportRegistry::find($key), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('cloth_goods.columns.'.$k), 'money' => $k === 'sum', 'align' => $k === 'sum' ? 'right' : 'left'], $keys), $rows, $totals, $format, true, $filters);
    }
}
