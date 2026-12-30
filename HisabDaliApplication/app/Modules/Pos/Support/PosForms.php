<?php

namespace App\Modules\Pos\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Models\Outlet;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\Stock\Models\StockBalance;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;

/**
 * What the POS counter screen loads once (M14.01): every active item with
 * its code (the barcode), units and their factors, the unit the counter
 * starts with, its own sale price and the quantity in the outlet's store.
 * The page searches these by name or code without asking the server; the
 * price of a line comes from PosPrices (the rate route). Written by hand
 * (batch 9).
 */
final class PosForms
{
    /**
     * @return array<string, array{name: string, name_en: string, code: string, units: array<string, array{label: string, factor: int}>, unit: ?string, sell: ?int, stocked: bool, on_hand: ?string}>
     */
    public static function items(Business $business, Outlet $outlet): array
    {
        $balances = StockBalance::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('stock_location_id', $outlet->stock_location_id)->pluck('qty_base', 'item_id')
            ->mapWithKeys(fn ($qty, $id) => [(string) $id => (string) $qty])->all();

        // Batch 11 (M09.05): goods kept for online are not the counter's to sell.
        $open = \App\Modules\OnlineStock\Support\OnlineStock::openForShop($business, (string) $outlet->stock_location_id);

        $serials = \App\Modules\Serials\Support\PageSale::choices($business); // batch 38 (M63.01): goods sold by IMEI or serial

        $books = \App\Modules\BookGoods\Support\BookShelf::forCounter($business); // batch 39 (M66.01): ISBN, year and old edition of a book

        $meds = \App\Modules\MedGoods\Support\CounterWords::forCounter($business); // batch 46 (M83.03): generic, company, strip and box of a medicine

        $gone = \App\Modules\RestMenu\Support\Menu::forCounter($business); // batch 46 (M82.01): a dish that is finished today

        $out = [];

        $items = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Item::ACTIVE)->with(['baseUnit', 'packUnit'])->orderBy('name')->get();
        $many = ItemUnits::forMany($items, $business);

        $typed = PriceNow::lines($business); // batch 51

        foreach ($items as $item) {
            $units = $own = [];
            foreach ($many[(string) $item->id]['options'] as $id => $o) {
                $units[(string) $id] = ['label' => $o['label'], 'factor' => $o['factor']];
                // Batch 51: a unit whose price is not that of the base unit times its size (a ton at ৳88,333).
                $sell = PriceNow::sell($item, $o['factor'], $typed->get((string) $item->id));
                $sell === null || $sell === Num::mulDiv(Num::parse((string) $item->sell_price, 2), $o['factor'], 1000000) || $own[(string) $id] = $sell;
            }

            if ($units === []) {
                continue;
            }

            $stocked = $item->item_type !== 'service' && (bool) $item->track_stock;

            $out[(string) $item->id] = [
                'name' => $item->name.($books[(string) $item->id]['tail'] ?? $gone[(string) $item->id] ?? ''),
                'name_en' => (string) ($item->name_en ?? ''),
                'code' => (string) ($item->code ?? ''),
                'units' => $units,
                // The counter starts in the base unit (a piece, a kg), not the crop display unit.
                'unit' => $meds[(string) $item->id]['unit'] ?? ($item->base_unit_id && isset($units[(string) $item->base_unit_id]) ? (string) $item->base_unit_id : array_key_first($units)),
                'sell' => $item->sell_price === null ? null : Money::toPaisa(Num::format(Num::parse((string) $item->sell_price, 2), 2)),
                'stocked' => $stocked,
                'on_hand' => $stocked ? ($open[(string) $item->id] ?? $balances[(string) $item->id] ?? '0') : null,
            ] + ($meds[(string) $item->id] ?? []) + ($own === [] ? [] : ['prices' => $own]) + (isset($serials[(string) $item->id]) ? ['serials' => $serials[(string) $item->id]] : []) + (isset($books[(string) $item->id]['isbn']) ? ['isbn' => (string) $books[(string) $item->id]['isbn']] : []);
        }

        return $out;
    }
}
