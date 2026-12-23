<?php

namespace App\Modules\Listings\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\OnlineStock\Support\Allotments;
use App\Modules\OnlineStock\Support\OnlineMath;
use App\Modules\OnlineStock\Support\OnlineStockException;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use App\Support\Site\ShopCategories;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M15.04, M15.05, M15.09, M15.11, M15.13 Makes, changes and deletes online
 * listings: the only place that writes online_listings (besides the state,
 * ListingStatus), online_listing_variants and online_listing_tiers. The
 * online quantity goes through Allotments (M09.05), which checks it against
 * the free stock.
 *
 *     Listings::draftFor($business, $item, $userId)     // one click (M15.09)
 *     Listings::save($business, $listing, $fields, $rows, $userId)
 *
 * $rows: id (of a row there now), item_id, unit_id, label, price (taka or
 * null = the product's price), min_order, order_step, max_order, tiers
 * [[min_qty, price]], and mode (off, fixed, shared), online_qty, safety in
 * the row's unit; without "mode" the online quantity is left alone.
 * Added by hand (batch 12).
 */
final class Listings
{
    /**
     * The draft of a product: the one it is on already, or a new one with
     * name, unit, category, area and price filled in.
     *
     * @return array{0: OnlineListing, 1: bool} the listing, and whether it is new
     *
     * @throws ListingException not_stock when the product cannot be sold online
     */
    public static function draftFor(Business $business, Item $item, ?string $userId): array
    {
        if (! Allotments::usable($item) || (string) $item->business_id !== (string) $business->getKey()) {
            throw new ListingException('not_stock', ['item' => $item->name], 'items');
        }

        $there = OnlineListingVariant::withoutGlobalScope('business')->where('item_id', $item->getKey())->with('listing')->first();

        if ($there?->listing !== null) {
            return [$there->listing, false];
        }

        $category = self::marketCategory($item);

        if ($category === null) {
            throw new ListingException('no_category', field: 'items');
        }

        $listing = self::save($business, null, [
            'name' => mb_substr((string) $item->name, 0, 140),
            'name_en' => $item->name_en,
            'category_id' => (string) $category->getKey(),
            'stock_location_id' => (string) Stores::ensureDefault($business)->getKey(),
            'specs' => array_values(array_filter([
                filled($item->brand()) ? ['label' => __('items.fields.brand', [], 'bn'), 'value' => (string) $item->brand()] : null,
                filled($item->packSize()) ? ['label' => __('items.fields.pack_size', [], 'bn'), 'value' => (string) $item->packSize()] : null,
            ])),
            'sale_scope' => ShopCategories::startScope($category),
        ], [['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id]], $userId);

        return [$listing, true];
    }

    /**
     * @param  array<string, mixed>  $fields  fillable fields of the listing
     * @param  list<array<string, mixed>>|null  $rows  null = leave the products as they are
     *
     * @throws ListingException|OnlineStockException
     */
    public static function save(Business $business, ?OnlineListing $listing, array $fields, ?array $rows, ?string $userId): OnlineListing
    {
        $new = $listing === null;
        $words = false;

        $saved = DB::transaction(function () use ($business, $listing, $fields, $rows, $userId, $new, &$words) {
            $row = $new ? new OnlineListing : OnlineListing::query()->withoutGlobalScope('business')->whereKey($listing->getKey())->lockForUpdate()->firstOrFail();

            if (! $new && ! $row->isEditable()) {
                throw new ListingException('in_review');
            }

            // Batch 17 (M15.14): vehicles and big machines have a form of their own.
            if ($row->isBig() || (isset($fields['category_id']) && BigListings::isBig(ProductCategory::query()->with('parent')->find($fields['category_id'])))) {
                throw new ListingException('big_category', field: 'category_id');
            }

            $row->fill($fields);
            self::checkScope($row);

            if ($new) {
                $row->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId, 'slug' => self::slug($row)]);
            }

            $words = ! $new && $row->isDirty(['name', 'name_en', 'category_id', 'description', 'specs']);
            $row->save();

            if ($rows !== null) {
                $words = self::saveRows($business, $row, $rows, $userId) || $words;
            }

            Audit::record('commerce.seller.listing.'.($new ? 'created' : 'updated'), $row,
                summary: __('online_listings.audit.'.($new ? 'created' : 'updated'), ['name' => $row->name], 'bn'),
                changes: $new ? [] : Audit::diff($row, ['price_paisa', 'hold_reason', 'specs']), business: $business);

            return $row;
        });

        if ($new) {
            ListingRefresh::listing($business, $saved);
        } else {
            ListingStatus::afterEdit($business, $saved, $words, $userId);
        }

        return $saved->refresh();
    }

    /** Only one that buyers never saw is deleted; the others are switched off. */
    public static function delete(Business $business, OnlineListing $listing): void
    {
        DB::transaction(function () use ($business, $listing) {
            $row = OnlineListing::query()->withoutGlobalScope('business')->whereKey($listing->getKey())->lockForUpdate()->firstOrFail();

            if ($row->first_live_at !== null || $row->status === OnlineListing::IN_REVIEW) {
                throw new ListingException('delete_used');
            }

            ListingPhotos::forgetFiles($row);
            Audit::record('commerce.seller.listing.deleted', $row, summary: __('online_listings.audit.deleted', ['name' => $row->name], 'bn'), business: $business);
            $row->delete();
        });
    }

    /**
     * New prices and online quantities of many rows at once (M15.10); all or
     * none. A row leaves out what it does not change.
     *
     * @param  array<string, array{price?: ?string, mode?: string, online_qty?: ?string, safety?: ?string}>  $changes  variant id =>
     * @return int how many rows changed their price
     *
     * @throws ListingException|OnlineStockException with ->rowKey = the variant id
     */
    public static function bulkUpdate(Business $business, array $changes, ?string $userId): int
    {
        $listings = [];

        $changed = DB::transaction(function () use ($business, $changes, $userId, &$listings) {
            $variants = OnlineListingVariant::withoutGlobalScope('business')->where('business_id', $business->getKey())
                ->whereKey(array_keys($changes))->with(['listing', 'item.baseUnit', 'item.packUnit', 'unit', 'tiers'])->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($v) => (string) $v->id);
            $stock = [];
            $count = 0;

            foreach ($changes as $id => $change) {
                $variant = $variants->get($id) ?? throw new ListingException('row_gone', field: 'rows');
                $listings[(string) $variant->online_listing_id] = $variant->listing;

                if (array_key_exists('price', $change)) {
                    $was = $variant->price_paisa;
                    $variant->price_paisa = filled($change['price']) ? Money::toPaisa((string) $change['price']) : null;

                    if ($variant->isDirty('price_paisa')) {
                        self::checkTiers($business, $variant, $variant->tiers->map(fn ($t) => ['min_qty' => (string) $t->min_qty, 'price_paisa' => (int) $t->price_paisa])->all(), 'rows.'.$id.'.price');
                        $variant->save();
                        $count++;
                        Audit::record('commerce.seller.listing.price', $variant->listing,
                            summary: __('online_listings.audit.price', ['name' => $variant->listing->name.' ('.$variant->title().')'], 'bn'),
                            changes: ['price_paisa' => [$was, $variant->price_paisa]], business: $business);
                    }
                }

                if (isset($change['mode'])) {
                    $stock[$id] = self::allotment($business, $variant, $variant->listing, $change);
                }
            }

            Allotments::save($business, self::joinSameItem($stock), $userId);

            return $count;
        });

        foreach ($listings as $listing) {
            ListingRefresh::listing($business, $listing->refresh());
        }

        return $changed;
    }

    /** Stores a listing may sell from: id => name. @return array<string, string> */
    public static function storeOptions(Business $business): array
    {
        Stores::ensureDefault($business);

        return StockLocation::withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->noSites()->pickerOrder()->pluck('name', 'id')->all();
    }

    /** The shop category of a product: its own when the shop shows it, else "other". */
    public static function marketCategory(Item $item): ?ProductCategory
    {
        $inShop = fn (?ProductCategory $c) => $c !== null && $c->isActive() && in_array('shop', (array) $c->sections, true);

        return $inShop($item->category) ? $item->category
            : ProductCategory::query()->active()->whereJsonContains('sections', 'shop')->orderByRaw("CASE WHEN \"key\" = 'other' THEN 0 ELSE 1 END")->first();
    }

    // ------------------------------------------------------------------ inside

    /** @return bool whether what buyers read of the rows changed (another product, another label) */
    private static function saveRows(Business $business, OnlineListing $listing, array $rows, ?string $userId): bool
    {
        if ($rows === []) {
            throw new ListingException('no_rows', field: 'variants');
        }

        $there = $listing->variants()->with('tiers')->lockForUpdate()->get()->keyBy(fn ($v) => (string) $v->id);
        $keep = [];
        $words = false;
        $stock = [];

        foreach (array_values($rows) as $i => $data) {
            $field = 'variants.'.$i;
            $variant = filled($data['id'] ?? null) ? $there->get((string) $data['id']) : null;
            $variant ??= $there->first(fn ($v) => ! isset($keep[(string) $v->id]) && (string) $v->item_id === (string) $data['item_id'] && (string) $v->unit_id === (string) $data['unit_id']);
            $variant ??= new OnlineListingVariant;
            $item = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['baseUnit', 'packUnit'])->find($data['item_id']);

            if (! Allotments::usable($item)) {
                throw new ListingException('not_stock', ['item' => (string) $item?->name], $field.'.item_id');
            }

            if (ItemUnits::factor($item, $business, (string) $data['unit_id']) === null) {
                throw new ListingException('unit', ['item' => $item->name], $field.'.unit_id');
            }

            $taken = OnlineListingVariant::withoutGlobalScope('business')->where('item_id', $item->getKey())->where('unit_id', $data['unit_id'])
                ->where('online_listing_id', '!=', $listing->getKey())->with('listing')->first();

            if ($taken !== null) {
                throw new ListingException('item_taken', ['item' => $item->name, 'listing' => (string) $taken->listing?->name], $field.'.item_id');
            }

            $variant->fill([
                'item_id' => (string) $item->getKey(),
                'unit_id' => (string) $data['unit_id'],
                'label' => filled($data['label'] ?? null) ? (string) $data['label'] : null,
                'price_paisa' => filled($data['price'] ?? null) ? Money::toPaisa((string) $data['price']) : null,
                'min_order' => $data['min_order'] ?? '1',
                'order_step' => $data['order_step'] ?? '1',
                'max_order' => filled($data['max_order'] ?? null) ? $data['max_order'] : null,
                'sort' => $i + 1,
            ]);
            $variant->forceFill(['business_id' => $business->getKey(), 'online_listing_id' => $listing->getKey()]);
            $variant->setRelation('item', $item);
            $words = $words || $variant->isDirty(['item_id', 'label']);
            $variant->save();
            $keep[(string) $variant->id] = $variant;

            if (array_key_exists('tiers', $data)) {
                self::saveTiers($business, $variant, (array) $data['tiers'], $field);
            }

            if (isset($data['mode'])) {
                $stock[$i] = self::allotment($business, $variant, $listing, $data);
            }
        }

        foreach ($there as $id => $old) {
            if (! isset($keep[$id])) {
                $old->delete();
            }
        }

        if ($stock !== []) {
            try {
                Allotments::save($business, self::joinSameItem($stock), $userId);
            } catch (OnlineStockException $e) {
                throw $e->at('variants.'.$e->rowKey.'.online_qty');
            }
        }

        $listing->unsetRelation('variants');

        return $words;
    }

    private static function saveTiers(Business $business, OnlineListingVariant $variant, array $tiers, string $field): void
    {
        $rows = [];

        foreach ($tiers as $tier) {
            if (filled($tier['min_qty'] ?? null) && filled($tier['price'] ?? null)) {
                $rows[] = ['min_qty' => Num::format(Num::parse((string) $tier['min_qty'], Num::QTY), 3), 'price_paisa' => Money::toPaisa((string) $tier['price'])];
            }
        }

        usort($rows, fn ($a, $b) => Num::parse($a['min_qty'], Num::QTY) <=> Num::parse($b['min_qty'], Num::QTY));
        self::checkTiers($business, $variant, $rows, $field.'.tiers');
        $variant->tiers()->delete();

        foreach ($rows as $row) {
            $variant->tiers()->create($row);
        }

        $variant->unsetRelation('tiers');
    }

    /** More must cost less: each step begins higher and is cheaper than the one before it, the first cheaper than the price. */
    private static function checkTiers(Business $business, OnlineListingVariant $variant, array $rows, string $field): void
    {
        $price = ListingPrices::base($business, $variant);
        $qty = Num::parse((string) $variant->min_order, Num::QTY);

        foreach ($rows as $row) {
            $at = Num::parse((string) $row['min_qty'], Num::QTY);

            if ($at <= $qty) {
                throw new ListingException('tier_qty', field: $field);
            }

            if ($price !== null && $row['price_paisa'] >= $price) {
                throw new ListingException('tier_price', field: $field);
            }

            $qty = $at;
            $price = $row['price_paisa'];
        }
    }

    /** Never wider than the category allows (M15.13); a narrower one only while the admin lets sellers choose. */
    private static function checkScope(OnlineListing $listing): void
    {
        $category = ProductCategory::query()->with('parent')->find($listing->category_id);
        $widest = ShopCategories::widestScope($category);
        $scopes = array_flip(ShopRules::SCOPES);

        if ($scopes[$listing->sale_scope] > $scopes[$widest]) {
            throw new ListingException('scope_wide', ['widest' => (string) __('online_listings.options.sale_scope.'.$widest)], 'sale_scope');
        }

        if ($scopes[$listing->sale_scope] < $scopes[$widest] && ! ShopRules::get('seller_may_narrow')) {
            $listing->sale_scope = $widest;
        }
    }

    /** @return array{item_id: string, store_id: string, mode: string, qty: int, safety: int} a row for Allotments::save */
    private static function allotment(Business $business, OnlineListingVariant $variant, OnlineListing $listing, array $data): array
    {
        $base = fn (mixed $qty) => filled($qty) ? ListingStock::toBase($business, $variant, Num::parse((string) $qty, Num::QTY)) : 0;

        return [
            'item_id' => (string) $variant->item_id,
            'store_id' => (string) $listing->stock_location_id,
            'mode' => (string) $data['mode'],
            'qty' => $data['mode'] === OnlineMath::FIXED ? $base($data['online_qty'] ?? null) : 0,
            'safety' => $data['mode'] === OnlineMath::SHARED ? $base($data['safety'] ?? null) : 0,
        ];
    }

    /** The same product in two units shares one online quantity: the sum of both rows. @param array<string|int, array<string, mixed>> $rows */
    private static function joinSameItem(array $rows): array
    {
        $out = [];
        $first = [];

        foreach ($rows as $key => $row) {
            $pair = $row['item_id'].'|'.$row['store_id'];

            if (! isset($first[$pair])) {
                $first[$pair] = $key;
                $out[$key] = $row;

                continue;
            }

            if ($out[$first[$pair]]['mode'] !== $row['mode']) {
                throw new ListingException('same_item_mode', field: is_int($key) ? 'variants.'.$key.'.mode' : 'rows.'.$key.'.mode');
            }

            $out[$first[$pair]]['qty'] += $row['qty'];
            $out[$first[$pair]]['safety'] = max($out[$first[$pair]]['safety'], $row['safety']);
        }

        return $out;
    }

    /** "miniket-rice-k3v9xq": from the English name, or "product-…" when there are no Latin letters. */
    public static function slug(OnlineListing $listing): string
    {
        $stem = Str::limit(Str::slug((string) ($listing->name_en ?: $listing->name)), 70, '');
        $stem = preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', trim($stem, '-')) ? trim($stem, '-') : 'product';

        do {
            $slug = $stem.'-'.Str::lower(Str::random(6));
        } while (OnlineListing::query()->withoutGlobalScope('business')->where('slug', $slug)->exists());

        return $slug;
    }
}
