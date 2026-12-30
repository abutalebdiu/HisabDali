<?php

namespace App\Modules\Sellers\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Support\Facades\DB;

/**
 * M83.05, M60, M78 Medicine of a pharmacy (M83) counts online as the closed category
 * "medicine", whatever name or category its product or its listing has: what
 * it is stands in feed_goods (medicine, vaccine or supplement). So it goes
 * online only when the admin's rule has the legal permission and the shop has
 * a checked drug licence (ListingPolicy, ModerationRule, Licences). It stays
 * so when the pharmacy module is switched off later, as long as the product
 * has its details as a medicine. In a pharmacy a product that is not on the
 * list of medicines (typed or imported elsewhere, taken off it) counts too,
 * until somebody writes there that it is no medicine ("tool"); that word does
 * not hold for one with a generic or in the form of a medicine.
 * Medicine and vaccine for animals, of a feed shop (M60), a vet clinic (M78) or
 * any other business that has them on that list, are held the same way (batch
 * 47): FeedGoods puts them in the category medicine, and moving or renaming
 * them does not take them out of it. Feed, supplements (which stand with feed
 * there) and tools go online as before, and so does a product that such a shop
 * never put on the list.
 * What was medicine there and was taken off the list is remembered
 * (items.closed_kind) and stays closed, whatever modules are on, until
 * somebody who may write that list puts it on it as something else (batch 48).
 * Added by hand (batch 46).
 */
final class ClosedGoods
{
    public const KINDS = ['medicine', 'vaccine', 'supplement'];

    /** Of animals: what the feed shop's own list calls medicine (FeedGood::VET). */
    public const ANIMAL = FeedGood::VET;

    /** Forms that only a medicine has. */
    private const FORMS = ['tablet', 'capsule', 'syrup', 'suspension', 'drops', 'injection', 'saline', 'inhaler', 'suppository'];

    public const CATEGORY = 'medicine';

    /** Which of these products are medicine, for people or for animals. @param array<int, ?string> $itemIds @return list<string> */
    public static function among(Business $business, array $itemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map(strval(...), $itemIds))));

        if ($ids === []) {
            return [];
        }

        $pharmacy = ModuleSwitch::on($business, 'M83');
        $rows = DB::table('items as i')->leftJoin('feed_goods as g', 'g.item_id', '=', 'i.id')->leftJoin('med_details as d', 'd.item_id', '=', 'i.id')
            ->where('i.business_id', $business->getKey())->whereIn('i.id', $ids)->get(['i.id', 'i.closed_kind', 'g.kind', 'd.id as med', 'd.generic_key', 'd.form']);

        return $rows->filter(fn (object $r) => in_array($r->kind, self::ANIMAL, true) || ($r->kind === null && $r->closed_kind !== null) || ($pharmacy || $r->med !== null)
            && ($r->kind === null || in_array($r->kind, self::KINDS, true) || filled($r->generic_key) || in_array($r->form, self::FORMS, true)))
            ->pluck('id')->map(strval(...))->values()->all();
    }

    /** This product goes off the list of the shop: if it counts as medicine now, that is kept. Before the row is deleted, in its transaction. */
    public static function remember(Business $business, string $itemId): void
    {
        self::among($business, [$itemId]) === [] || DB::table('items')->where('business_id', $business->getKey())->where('id', $itemId)->update(['closed_kind' => DB::raw("coalesce(closed_kind, (select kind from feed_goods where item_id = items.id and kind in ('medicine', 'vaccine')), 'medicine')")]);
    }

    /** It stands on the list again: what is said there counts from now on. */
    public static function forget(string $itemId): void
    {
        DB::table('items')->where('id', $itemId)->whereNotNull('closed_kind')->update(['closed_kind' => null]);
    }

    /** Was it taken off the list as a medicine, and is it closed because of that? */
    public static function wasMedicine(string $itemId): bool
    {
        return DB::table('items')->where('id', $itemId)->whereNotNull('closed_kind')->exists();
    }

    /** Does this listing sell one? Its rows, or the one product of a big one. */
    public static function inListing(Business $business, OnlineListing $listing): bool
    {
        $ids = DB::table('online_listing_variants')->where('online_listing_id', $listing->getKey())->pluck('item_id')->all();

        return self::among($business, [...$ids, $listing->isBig() ? DB::table('big_listings')->where('online_listing_id', $listing->getKey())->value('item_id') : null]) !== [];
    }

    /**
     * Where a pharmacy stands with selling online: has the admin's rule the
     * legal permission, and is there a checked drug licence today.
     *
     * @return array{legal: bool, licence: bool, open: bool}
     */
    public static function state(Business $business): array
    {
        $reasons = array_column(ListingPolicy::check($business, ['category_id' => self::categoryId()])->reasons, 'code');
        // One checked licence of the business; each shop's own is asked when a product goes online.
        $licence = Licences::query($business)->where('licence_type', 'drug')->valid()->exists();
        $legal = array_intersect(['legal_closed', 'category_closed', 'blocked'], $reasons) === [];

        return ['legal' => $legal, 'licence' => $licence, 'open' => $legal && $licence];
    }

    /** The closed category these goods are judged by; one that was put away still counts. */
    public static function categoryId(): ?string
    {
        $id = ProductCategory::query()->where('key', self::CATEGORY)->value('id');

        return $id === null ? null : (string) $id;
    }
}
