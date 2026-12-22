<?php

namespace App\Modules\Listings\Support;

use App\Models\Business;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\OnlineStock\Support\OnlineMath;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\Access;

/**
 * What the form of an online product needs (M15.11, M15.04, M15.05): its
 * rows as the form sends them back, the products to pick from, and the
 * units, price and stock of one product. Added by hand (batch 12).
 */
final class ListingForm
{
    /** @return array<string, mixed> for listings::online_listings.create and .edit */
    public static function data(Business $business, ?OnlineListing $listing): array
    {
        $rows = $listing === null ? [self::blankRow()] : self::rows($business, $listing);
        // After a refusal the form shows what was typed.
        $rows = array_map(fn ($r) => array_replace(self::blankRow(), array_filter((array) $r, fn ($v) => $v !== null)), (array) old('variants', $rows));
        $picked = [];

        foreach (array_unique(array_filter(array_column($rows, 'item_id'))) as $itemId) {
            $item = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['baseUnit', 'packUnit'])->find((string) $itemId);

            if ($item !== null) {
                $picked[(string) $itemId] = self::product($business, $item, $listing);
            }
        }

        $taken = OnlineListingVariant::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->when($listing !== null, fn ($q) => $q->where('online_listing_id', '!=', $listing->getKey()))->pluck('item_id')->flip();

        return [
            'onlineListing' => $listing ?? new OnlineListing(['stock_location_id' => (string) Stores::ensureDefault($business)->getKey()]),
            'rows' => $rows === [] ? [self::blankRow()] : $rows,
            'specs' => (array) old('specs', $listing?->specRows() ?? []),
            'products' => $picked,
            'items' => Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)
                ->where('track_stock', true)->where('item_type', '!=', 'service')->orderBy('name')->get(['id', 'name', 'code'])
                ->reject(fn (Item $i) => isset($taken[(string) $i->id]) && ! isset($picked[(string) $i->id]))
                ->mapWithKeys(fn (Item $i) => [(string) $i->id => $i->name.($i->code ? ' ('.$i->code.')' : '')])->all(),
            'stores' => Listings::storeOptions($business),
            'categories' => BigListings::otherCategoryOptions(),
            'mayStock' => Access::allows('core.inventory.online.update'),
            'mayNarrow' => (bool) ShopRules::get('seller_may_narrow'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function rows(Business $business, OnlineListing $listing): array
    {
        $listing->loadMissing(['variants.item.baseUnit', 'variants.item.packUnit', 'variants.tiers']);
        $given = ListingStock::given($business, $listing);

        return $listing->variants->map(fn (OnlineListingVariant $v) => [
            'id' => (string) $v->id,
            'item_id' => (string) $v->item_id,
            'unit_id' => (string) $v->unit_id,
            'label' => $v->label,
            'price' => $v->price_paisa === null ? null : Money::toTaka((int) $v->price_paisa),
            'min_order' => self::plain((string) $v->min_order),
            'order_step' => self::plain((string) $v->order_step),
            'max_order' => $v->max_order === null ? null : self::plain((string) $v->max_order),
            'mode' => $given[(string) $v->id]['mode'],
            'online_qty' => self::plain($given[(string) $v->id]['qty']),
            'safety' => self::plain($given[(string) $v->id]['safety']),
            'tiers' => $v->tiers->map(fn ($t) => ['min_qty' => self::plain((string) $t->min_qty), 'price' => Money::toTaka((int) $t->price_paisa)])->all(),
        ])->all();
    }

    /** @return array<string, mixed> */
    public static function blankRow(): array
    {
        return ['id' => null, 'item_id' => null, 'unit_id' => null, 'label' => null, 'price' => null, 'min_order' => '1', 'order_step' => '1',
            'max_order' => null, 'mode' => OnlineMath::OFF, 'online_qty' => null, 'safety' => null, 'tiers' => []];
    }

    /**
     * Units with the price the product gives in each, and what the store has free.
     *
     * @return array{name: string, units: array<string, array{label: string, price: string}>, base: string, free: string}
     */
    public static function product(Business $business, Item $item, ?OnlineListing $listing = null): array
    {
        $item->loadMissing(['baseUnit', 'packUnit']);
        $storeId = (string) ($listing?->stock_location_id ?? Stores::ensureDefault($business)->getKey());
        $n = OnlineStock::of($business, (string) $item->id, $storeId);
        $units = [];

        foreach (ItemUnits::options($item, $business) as $id => $unit) {
            $row = new OnlineListingVariant(['item_id' => (string) $item->id, 'unit_id' => (string) $id]);
            $row->setRelation('item', $item);
            $price = ListingPrices::fromProduct($business, $row);
            $units[(string) $id] = ['label' => $unit['label'], 'price' => $price === null ? '' : Money::show($price)];
        }

        return [
            'name' => (string) $item->name,
            'units' => $units,
            'base' => (string) $item->base_unit_id,
            'free' => StockQty::text($item, Num::format(max(0, $n['on_hand'] - $n['reserved']), 3), $business),
        ];
    }

    /** "5.000" → "5", "0.500" → "0.5". */
    private static function plain(string $qty): string
    {
        return str_contains($qty, '.') ? rtrim(rtrim($qty, '0'), '.') : $qty;
    }
}
