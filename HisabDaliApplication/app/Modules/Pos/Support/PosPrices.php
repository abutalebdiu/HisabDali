<?php

namespace App\Modules\Pos\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Models\Outlet;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\PriceLists\Models\PriceList;
use App\Modules\PriceLists\Support\PriceBook;
use App\Modules\Stock\Support\ItemUnits;

/**
 * M14.03 The price of an item on the POS counter (retail / wholesale from
 * the M12.06 price lists). Written by hand (batch 9). The most specific
 * price wins:
 *
 *  1. the customer's own price list (PriceBook::forParty);
 *  2. the outlet's own price list, when it is of the kind the counter is on
 *     (the retail / wholesale switch starts at the outlet's price_kind);
 *  3. the business's default list of that kind, then the default retail
 *     list (PriceBook::rate);
 *  4. the item's own sale price (per base unit, turned into the unit).
 */
final class PosPrices
{
    /**
     * @return array{rate: string, rate_paisa: int, list_name: ?string, source: string}|null
     */
    public static function rate(Business $business, Outlet $outlet, string $itemId, ?string $unitId, ?string $partyId, ?string $kind = null, ?string $date = null): ?array
    {
        $date ??= PosSettings::today();
        $kind = in_array($kind, PosSettings::kinds(), true) ? $kind : ((string) $outlet->price_kind ?: 'retail');

        $found = PriceBook::forParty($business, $itemId, $unitId, $partyId, $date);

        if ($found === null) {
            $listId = null;
            if ($outlet->price_list_id) {
                $listKind = PriceList::withoutGlobalScope('business')->whereKey($outlet->price_list_id)->value('kind');
                $listId = $listKind === $kind ? (string) $outlet->price_list_id : null;
            }

            $found = PriceBook::rate($business, $itemId, $unitId, null, $date, $listId, $kind);
        }

        if ($found !== null) {
            return ['rate' => $found['rate'], 'rate_paisa' => $found['rate_paisa'], 'list_name' => $found['list_name'], 'source' => 'list'];
        }

        return self::itemPrice($business, $itemId, $unitId, $date);
    }

    /**
     * The item's own sale price (sell_price, per base unit) in the asked unit.
     *
     * @return array{rate: string, rate_paisa: int, list_name: ?string, source: string}|null
     */
    public static function itemPrice(Business $business, string $itemId, ?string $unitId, string $date): ?array
    {
        $item = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['baseUnit', 'packUnit'])->find($itemId);

        if (! $item || $item->sell_price === null) {
            return null;
        }

        $unitId = $unitId ?: (string) $item->base_unit_id;

        // Batch 46 (M83.03): a strip or box of medicine with a price of its own.
        if (($own = \App\Modules\MedGoods\Support\UnitPrices::own($business, [(string) $item->id])[(string) $item->id][$unitId] ?? null) !== null) {
            return ['rate' => Money::toTaka($own), 'rate_paisa' => $own, 'list_name' => null, 'source' => 'item'];
        }
        $factor = ItemUnits::factor($item, $business, $unitId, $date);

        if ($factor === null) {
            return null;
        }

        // Batch 51: a ton costs what was typed for a ton, not a thousand times the rounded price of a kilo.
        $paisa = (int) PriceNow::sell($item, $factor, PriceNow::lines($business, [(string) $item->id])->get((string) $item->id));

        if ($paisa <= 0) {
            return null;
        }

        return ['rate' => Money::toTaka($paisa), 'rate_paisa' => $paisa, 'list_name' => null, 'source' => 'item'];
    }
}
