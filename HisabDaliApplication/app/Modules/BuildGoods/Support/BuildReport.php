<?php

namespace App\Modules\BuildGoods\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\PriceChanges\Models\PriceChangeLine;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M64.01 The stock of building materials in the units people speak in, on paper and in Excel. Added by hand (batch 38). */
final class BuildReport
{
    public const GOODS = 'commerce.hardware.build_goods';

    /** @param Collection<int, BuildGood> $goods @param array<string, string> $filters */
    public static function goods(Business $b, User $user, Collection $goods, bool $costs, array $filters, string $format): Response
    {
        $keys = $costs ? ['name', 'kind', 'left', 'price', 'worth'] : ['name', 'kind', 'left', 'price'];
        $typed = PriceNow::lines($b, $goods->pluck('item_id')->map(strval(...))->all()); // batch 51
        $rows = $goods->map(fn (BuildGood $g) => ['name' => $g->item->name, 'kind' => (string) __('build_goods.options.kind.'.$g->kind), 'left' => BuildUnits::spoken($g->item, $g->item->stockQty()), 'price' => self::price($g, $typed->get((string) $g->item_id)), 'worth' => Reckoner::money(self::worth($g))])->all();
        $today = BuildBook::today();

        return ReportExport::respond($b, $user, ReportRegistry::find(self::GOODS), ReportPeriod::make('custom', $today, $today), array_map(fn (string $k) => ['key' => $k, 'label' => __('build_goods.columns.'.$k), 'money' => $k === 'worth', 'align' => in_array($k, ['price', 'worth'], true) ? 'right' : 'left'], $keys), $rows,
            $costs ? ['name' => __('build_goods.total'), 'worth' => Reckoner::money((int) $goods->sum(self::worth(...)))] : null, $format, true, $filters);
    }

    /** What the stock of one cost, in paisa. */
    public static function worth(BuildGood $g): int
    {
        return (int) ($g->item->stockCost?->value_paisa ?? 0);
    }

    /** The price told in the usual unit: "৳95,000 / টন". */
    public static function price(BuildGood $g, ?PriceChangeLine $line = null): string
    {
        if ($g->item->sell_price === null) {
            return '';
        }

        $item = $g->item;
        $big = $item->pack_unit_id && in_array($item->packUnit?->key, ['ton', 'thousand'], true);

        return Display::money($big ? Num::taka((int) PriceNow::sell($item, Num::parse((string) $item->pack_factor, Num::FACTOR), $line)) : $item->sell_price).' / '.BuildUnits::word((string) ($big ? $item->packUnit->key : $item->baseUnit?->key));
    }
}
