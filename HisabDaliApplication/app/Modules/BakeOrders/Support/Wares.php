<?php

namespace App\Modules\BakeOrders\Support;

use App\Models\Business;
use App\Modules\BakeGoods\Models\BakeGood;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Collection;

/**
 * M67.03, M67.04 What a bakery sells to order and to other shops: what it makes
 * first (M67.01), then its other goods; never flour or boxes. Prices, stock and
 * the main store come from SchoolOrders\Support\Goods, which knows nothing of
 * schools there. Added by hand (batch 40).
 */
final class Wares
{
    /** @return Collection<string, Item> by id, with the base unit */
    public static function all(Business $b): Collection
    {
        $kinds = BakeGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->get(['item_id', 'kind', 'sort'])->keyBy(fn (BakeGood $g) => (string) $g->item_id);

        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')
            ->whereNotIn('id', $kinds->where('kind', '!=', BakeGood::MADE)->keys())->with('baseUnit')->orderBy('name')->limit((int) OrderSettings::get('goods_max'))->get()
            ->sortBy(fn (Item $i) => [($made = $kinds->get((string) $i->getKey())) === null ? 1 : 0, (int) $made?->sort, mb_strtolower((string) $i->name)])->keyBy(fn (Item $i) => (string) $i->getKey());
    }

    /** @param Collection<string, Item> $items @return array<string, string> id => "রসগোল্লা (কেজি)" */
    public static function names(Collection $items): array
    {
        return $items->map(fn (Item $i) => $i->name.' ('.$i->unitSymbol().')')->all();
    }
}
