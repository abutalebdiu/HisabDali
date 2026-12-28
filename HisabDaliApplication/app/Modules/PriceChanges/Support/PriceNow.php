<?php

namespace App\Modules\PriceChanges\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\PriceChanges\Models\PriceChange;
use App\Modules\PriceChanges\Models\PriceChangeLine;
use App\Modules\PriceLists\Models\PriceListLine;
use App\Modules\Stock\Support\Num;
use Closure;
use Illuminate\Support\Collection;

/**
 * M64.04 What one ton, bag or thousand costs now. The item keeps its price
 * for one kilo or piece in whole paisa; while the price of a change still
 * stands on it, the price is reckoned from what was typed, so that a ton at
 * ৳92,005 stays ৳92,005. Added by hand (batch 39).
 */
final class PriceNow
{
    /**
     * The newest applied line of each item, by item id.
     *
     * @param  list<string>|null  $itemIds  null: every item of the business
     * @return Collection<string, PriceChangeLine>
     */
    public static function lines(Business $b, ?array $itemIds = null, string $of = 'sell'): Collection
    {
        return PriceChangeLine::query()->withoutGlobalScope('business')->from('price_change_lines')->join('price_changes as c', 'c.id', '=', 'price_change_lines.price_change_id')
            ->where('price_change_lines.business_id', $b->getKey())->where('c.state', PriceChange::APPLIED)->where('price_change_lines.skipped', false)->whereNotNull('price_change_lines.set_'.$of)->when($itemIds !== null, fn ($q) => $q->whereIn('price_change_lines.item_id', $itemIds))
            ->selectRaw('distinct on (price_change_lines.item_id) price_change_lines.*, c.holds_from as from_day')->orderBy('price_change_lines.item_id')->orderByDesc('c.holds_from')->orderByDesc('c.applied_at')->orderByDesc('price_change_lines.id')
            ->get()->keyBy(fn (PriceChangeLine $l) => (string) $l->item_id);
    }

    /**
     * What the sale form and the counter ask for a good now: the usual price
     * list of the shop, else the price of the item. Reads once for many goods.
     *
     * @param  list<string>  $itemIds
     * @return Closure(Item, string, array<string, array{factor: int}>): ?int item, unit, units of the item => paisa
     */
    public static function asker(Business $b, array $itemIds): Closure
    {
        $lines = self::lines($b, $itemIds);
        $list = PriceChanges::usualList($b);
        $on = $list === null ? collect() : PriceListLine::query()->withoutGlobalScope('business')->where('price_list_id', $list->getKey())->whereIn('item_id', $itemIds)->get()->groupBy(fn (PriceListLine $l) => (string) $l->item_id);

        return function (Item $item, string $unitId, array $units) use ($lines, $on): ?int {
            $factor = $units[$unitId]['factor'] ?? 1000000;

            // The same unit; else one of the others, the unit it is kept in first (as PriceBook::rateIn).
            $mine = $on->get((string) $item->getKey(), collect())->filter(fn (PriceListLine $l) => isset($units[(string) $l->unit_id]))
                ->sortBy(fn (PriceListLine $l) => (string) $l->unit_id === $unitId ? 0 : ($units[(string) $l->unit_id]['factor'] === 1000000 ? 1 : 2))->first();

            return $mine !== null ? Num::mulDiv((int) $mine->rate_paisa, $factor, $units[(string) $mine->unit_id]['factor']) : self::sell($item, $factor, $lines->get((string) $item->getKey()));
        };
    }

    /** Price of so many base units (millionths), in paisa; null when the item has none. */
    public static function sell(Item $item, int $factor, ?PriceChangeLine $line): ?int
    {
        return self::one($item->sell_price, $factor, $line?->set_sell, $line?->new_sell_paisa, $line);
    }

    public static function buy(Item $item, int $factor, ?PriceChangeLine $line): ?int
    {
        return self::one($item->buy_price, $factor, $line?->set_buy, $line?->new_buy_paisa, $line);
    }

    /**
     * Where the purchase form starts for goods whose company changed the price
     * since: item id => day, unit and price in taka.
     *
     * @return array<string, array{day: string, unit_id: string, rate: string}>
     */
    public static function toBuyAt(Business $b): array
    {
        return self::lines($b, of: 'buy')->map(fn (PriceChangeLine $l) => ['day' => (string) $l->getAttribute('from_day'), 'unit_id' => (string) $l->unit_id, 'rate' => Num::taka((int) $l->new_buy_paisa)])->all();
    }

    private static function one(mixed $price, int $factor, mixed $set, ?int $typed, ?PriceChangeLine $line): ?int
    {
        if ($price === null || (float) $price <= 0) {
            return null;
        }

        $now = Num::parse((string) $price, 2);

        return $line !== null && $set !== null && $typed !== null && Num::parse((string) $set, 2) === $now
            ? Num::mulDiv($typed, $factor, $line->factorSteps())
            : Num::mulDiv($now, $factor, 1000000);
    }
}
