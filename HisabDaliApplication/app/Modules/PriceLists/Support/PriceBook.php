<?php

namespace App\Modules\PriceLists\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\PriceLists\Models\PriceList;
use App\Modules\PriceLists\Models\PriceListLine;
use App\Modules\PriceLists\Models\PriceListParty;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;

/**
 * M12.06 / M14.03 The price of an item from the price lists (batch 9
 * contract 2). The most specific list wins:
 *
 *  1. the list given ($priceListId), when it is in force that day;
 *  2. the customer's own lists in force that day, the most specific kind
 *     first (special, dealer, wholesale, retail — party_kind_order), then
 *     the newest start date;
 *  3. the business's default list of the asked kind ($kind, else
 *     default_kind = retail);
 *  4. when that kind is not retail and fallback_to_retail is on, the
 *     default retail list.
 *
 * A step that has no rate for the item is skipped. Inside a list, a rate
 * in the asked unit wins; otherwise a rate in another unit of the item is
 * turned into the asked unit with the item's unit factors (ItemUnits, the
 * same factors the sale uses): rate = round₂(rate × factor(asked) ÷
 * factor(list unit)), the base-unit rate first. With no unit asked the
 * item's base unit is used. Only lists of the business, active and in
 * force on $date count.
 *
 * Returns null when no list price applies, else
 * ['rate' => '120.00', 'rate_paisa' => 12000, 'price_list_id' => ?string,
 *  'list_name' => string, 'kind' => 'retail'|'wholesale'|'dealer'|'special'].
 * Written by hand.
 */
final class PriceBook
{
    /**
     * @return array{rate: string, rate_paisa: int, price_list_id: ?string, list_name: string, kind: string}|null
     */
    public static function rate(Business $business, string $itemId, ?string $unitId, ?string $partyId, string $date, ?string $priceListId = null, ?string $kind = null): ?array
    {
        [$item, $units, $unitId] = self::itemAndUnit($business, $itemId, $unitId, $date);

        if ($item === null) {
            return null;
        }

        foreach (self::candidates($business, $partyId, $date, $priceListId, $kind) as $list) {
            if (($found = self::rateIn($list, (string) $item->id, $unitId, $units)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Only the customer's own lists (step 2), for callers that put the
     * customer before a list of their own (the POS counter: customer's list,
     * then the outlet's list, then the business default, M14.03).
     *
     * @return array{rate: string, rate_paisa: int, price_list_id: ?string, list_name: string, kind: string}|null
     */
    public static function forParty(Business $business, string $itemId, ?string $unitId, ?string $partyId, string $date): ?array
    {
        if ($partyId === null || $partyId === '') {
            return null;
        }

        [$item, $units, $unitId] = self::itemAndUnit($business, $itemId, $unitId, $date);

        if ($item === null) {
            return null;
        }

        foreach (self::partyLists($business, $partyId, $date) as $list) {
            if (($found = self::rateIn($list, (string) $item->id, $unitId, $units)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The lists to look in, in order, each once.
     *
     * @return list<PriceList>
     */
    public static function candidates(Business $business, ?string $partyId, string $date, ?string $priceListId = null, ?string $kind = null): array
    {
        $businessId = (string) $business->getKey();
        $kinds = PriceListSettings::kinds();
        $kind = in_array($kind, $kinds, true) ? $kind : (string) PriceListSettings::get('default_kind');
        $out = [];

        if ($priceListId !== null && $priceListId !== '') {
            $given = self::base($businessId, $date)->whereKey($priceListId)->first();
            if ($given) {
                $out[(string) $given->id] = $given;
            }
        }

        foreach (self::partyLists($business, $partyId, $date) as $list) {
            $out[(string) $list->id] ??= $list;
        }

        $defaults = [$kind];
        if ($kind !== 'retail' && PriceListSettings::get('fallback_to_retail')) {
            $defaults[] = 'retail';
        }

        foreach ($defaults as $k) {
            $default = self::base($businessId, $date)->where('kind', $k)->where('is_default', true)->first();
            if ($default) {
                $out[(string) $default->id] ??= $default;
            }
        }

        return array_values($out);
    }

    /**
     * A customer's lists in force on a day, most specific kind first.
     *
     * @return list<PriceList>
     */
    public static function partyLists(Business $business, ?string $partyId, string $date): array
    {
        if ($partyId === null || $partyId === '') {
            return [];
        }

        $businessId = (string) $business->getKey();
        $ids = PriceListParty::withoutGlobalScope('business')->where('business_id', $businessId)
            ->where('party_id', $partyId)->pluck('price_list_id')->all();

        if ($ids === []) {
            return [];
        }

        $order = array_flip(array_values((array) PriceListSettings::get('party_kind_order')));

        return self::base($businessId, $date)->whereIn('id', $ids)->get()
            ->sort(function (PriceList $a, PriceList $b) use ($order) {
                $ka = $order[$a->kind] ?? 99;
                $kb = $order[$b->kind] ?? 99;
                if ($ka !== $kb) {
                    return $ka <=> $kb;
                }

                // Newest start first; a list with no start counts as the oldest.
                return strcmp((string) $b->valid_from?->format('Y-m-d'), (string) $a->valid_from?->format('Y-m-d'));
            })
            ->values()->all();
    }

    /**
     * The rate of one item in one list, in the asked unit, or null.
     *
     * @param  array<string, array{label: string, factor: int, key: string}>  $units  ItemUnits::options of the item
     * @return array{rate: string, rate_paisa: int, price_list_id: ?string, list_name: string, kind: string}|null
     */
    public static function rateIn(PriceList $list, string $itemId, string $unitId, array $units): ?array
    {
        $want = $units[$unitId]['factor'] ?? null;

        if ($want === null) {
            return null;
        }

        $lines = PriceListLine::withoutGlobalScope('business')->where('price_list_id', $list->getKey())
            ->where('item_id', $itemId)->get();

        if ($lines->isEmpty()) {
            return null;
        }

        $exact = $lines->firstWhere('unit_id', $unitId);
        $paisa = null;

        if ($exact) {
            $paisa = (int) $exact->rate_paisa;
        } else {
            // Another unit of the item: the base unit (factor 1,000,000) first, then the others.
            $usable = $lines->filter(fn (PriceListLine $l) => isset($units[(string) $l->unit_id]))
                ->sortBy(fn (PriceListLine $l) => $units[(string) $l->unit_id]['factor'] === 1000000 ? 0 : 1)
                ->values();
            $line = $usable->first();

            if ($line) {
                $paisa = Num::mulDiv((int) $line->rate_paisa, $want, $units[(string) $line->unit_id]['factor']);
            }
        }

        if ($paisa === null || $paisa <= 0) {
            return null;
        }

        return [
            'rate' => Money::toTaka($paisa),
            'rate_paisa' => $paisa,
            'price_list_id' => (string) $list->getKey(),
            'list_name' => (string) $list->name,
            'kind' => (string) $list->kind,
        ];
    }

    /**
     * The item of the business, its units (ItemUnits) and the unit to price
     * in (the asked one, else the base unit).
     *
     * @return array{0: ?Item, 1: array<string, array{label: string, factor: int, key: string}>, 2: string}
     */
    private static function itemAndUnit(Business $business, string $itemId, ?string $unitId, string $date): array
    {
        $item = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->with(['baseUnit', 'packUnit'])->find($itemId);

        if (! $item) {
            return [null, [], ''];
        }

        $units = ItemUnits::options($item, $business, $date);
        $unitId = $unitId !== null && $unitId !== '' ? $unitId : (string) $item->base_unit_id;

        if (! isset($units[$unitId])) {
            return [null, [], ''];
        }

        return [$item, $units, $unitId];
    }

    /** Active lists of the business in force on $date. */
    private static function base(string $businessId, string $date)
    {
        return PriceList::withoutGlobalScope('business')->where('business_id', $businessId)->validOn($date);
    }
}
