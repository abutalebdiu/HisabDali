<?php

namespace App\Modules\Pos\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Models\Outlet;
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

        $out = [];

        $items = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Item::ACTIVE)->with(['baseUnit', 'packUnit'])->orderBy('name')->get();
        $many = ItemUnits::forMany($items, $business);

        foreach ($items as $item) {
            $units = [];
            foreach ($many[(string) $item->id]['options'] as $id => $o) {
                $units[(string) $id] = ['label' => $o['label'], 'factor' => $o['factor']];
            }

            if ($units === []) {
                continue;
            }

            $stocked = $item->item_type !== 'service' && (bool) $item->track_stock;

            $out[(string) $item->id] = [
                'name' => $item->name.($books[(string) $item->id]['tail'] ?? ''),
                'name_en' => (string) ($item->name_en ?? ''),
                'code' => (string) ($item->code ?? ''),
                'units' => $units,
                // The counter starts in the base unit (a piece, a kg), not the crop display unit.
                'unit' => $item->base_unit_id && isset($units[(string) $item->base_unit_id]) ? (string) $item->base_unit_id : array_key_first($units),
                'sell' => $item->sell_price === null ? null : Money::toPaisa(Num::format(Num::parse((string) $item->sell_price, 2), 2)),
                'stocked' => $stocked,
                'on_hand' => $stocked ? ($open[(string) $item->id] ?? $balances[(string) $item->id] ?? '0') : null,
            ] + (isset($serials[(string) $item->id]) ? ['serials' => $serials[(string) $item->id]] : []) + (isset($books[(string) $item->id]['isbn']) ? ['isbn' => (string) $books[(string) $item->id]['isbn']] : []);
        }

        return $out;
    }
}
