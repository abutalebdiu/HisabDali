<?php

namespace App\Modules\Items\Support;

use App\Models\ProductCategory;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\StockBackfill;
use Illuminate\Support\Facades\DB;

/**
 * M04.02, M09.01 A new product out of the data ItemRequest has checked: what
 * ItemController did itself until batch 36, so that the form of a feed shop
 * (M60.01) makes its item the same way. Added by hand (batch 36).
 */
final class ItemBook
{
    /** Inside the open business. @param array<string, mixed> $data */
    public static function create(array $data): Item
    {
        $item = new Item(self::fields($data));
        $item->is_restricted = (bool) ProductCategory::find($data['category_id'])?->is_restricted;

        // BN-11: opening stock on the item, priced at the given rate or the buying price.
        if ($item->track_stock && (float) ($data['opening_qty'] ?? 0) > 0) {
            $item->forceFill([
                'opening_qty' => $data['opening_qty'],
                'opening_rate' => $data['opening_rate'] ?? $data['buy_price'] ?? 0,
                'opening_date' => $data['opening_date'] ?? now('Asia/Dhaka')->toDateString(),
            ]);
        }
        // Added by hand (batch 3, Stock): the opening stock becomes an opening paper in the main store
        // (movement, item_costs, Dr stock / Cr 3030), in the same transaction as the item.
        DB::transaction(function () use ($item) {
            $item->save();
            StockBackfill::forItem($item);
        });

        return $item;
    }

    /** Form fields from validated data; brand and pack size go into details. @param array<string, mixed> $data @return array<string, mixed> */
    public static function fields(array $data, ?Item $item = null): array
    {
        $fields = collect($data)->only([
            'item_type', 'name', 'name_en', 'category_id', 'code', 'base_unit_id', 'pack_unit_id', 'pack_factor',
            'buy_price', 'sell_price', 'track_stock', 'low_stock_qty', 'registration_no',
        ])->all();

        $fields['details'] = array_filter([
            'brand' => $data['brand'] ?? null,
            'pack_size' => $data['pack_size'] ?? null,
        ], fn ($v) => $v !== null && $v !== '') ?: null;

        if (empty($fields['pack_unit_id'])) {
            $fields['pack_unit_id'] = null;
            $fields['pack_factor'] = null;
        }
        if (($fields['item_type'] ?? $item?->item_type) === 'service') {
            $fields['track_stock'] = false;
            $fields['low_stock_qty'] = null;
        }

        return $fields;
    }
}
