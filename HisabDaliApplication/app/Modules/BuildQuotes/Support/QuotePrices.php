<?php

namespace App\Modules\BuildQuotes\Support;

use App\Models\Business;
use App\Modules\BuildGoods\Support\GoodsChoices;
use App\Modules\Items\Models\Item;
use App\Modules\PriceChanges\Support\PriceChanges;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\PriceLists\Support\PriceBook;
use App\Modules\Quotations\Support\QuotationSettings;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;

/** M64.05 Prices of today for a quotation: the customer's own list, the usual list of the shop, then the price of the item, as the sale form does. Added by hand (batch 39). */
final class QuotePrices
{
    /** Goods to choose with price and stock in each unit, the usual price list over the price of the item. @return array<string, array<string, mixed>> as GoodsChoices::all() */
    public static function choices(Business $b): array
    {
        $out = GoodsChoices::all($b);

        if (PriceChanges::usualList($b) === null || $out === []) {
            return $out;
        }

        $units = [];

        foreach ($out as $what => $c) {
            [$itemId, $unitId] = explode(':', $what);
            $units[$itemId][$unitId] = ['factor' => $c['factor']];
        }

        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', array_keys($units))->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $ask = PriceNow::asker($b, array_keys($units));

        foreach ($out as $what => $c) {
            [$itemId, $unitId] = explode(':', $what);
            $now = $ask($items[$itemId], $unitId, $units[$itemId]);
            $out[$what]['sell'] = $now === null || $now <= 0 ? '' : Num::taka($now);
        }

        return $out;
    }

    /** Price of one unit today for this customer, in paisa; null when the good has none. */
    public static function now(Business $b, Item $item, string $unitId, ?string $partyId): ?int
    {
        $found = PriceBook::rate($b, (string) $item->getKey(), $unitId, $partyId, QuotationSettings::today());

        if ($found !== null) {
            return $found['rate_paisa'];
        }

        $factor = ItemUnits::factor($item, $b, $unitId);

        return $factor === null ? null : PriceNow::sell($item, $factor, PriceNow::lines($b, [(string) $item->getKey()])->first());
    }
}
