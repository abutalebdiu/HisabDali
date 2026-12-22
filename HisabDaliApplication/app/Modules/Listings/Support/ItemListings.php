<?php

namespace App\Modules\Listings\Support;

use App\Modules\BigListings\Models\BigListing;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\OnlineStock\Support\Allotments;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;

/**
 * M15.09 What the product pages (/panel/items) show about online sale: the
 * listing a product is on, or the "অনলাইনে দিন" button. Asked once for all
 * products of a page. Added by hand (batch 12).
 */
final class ItemListings
{
    /** @param  array<string, OnlineListing>  $listings  item id => */
    private function __construct(private readonly bool $on, private readonly array $listings = [], private readonly bool $mayView = false, private readonly bool $mayCreate = false) {}

    /** @param  iterable<Item>  $items  the products of the page */
    public static function for(iterable $items): self
    {
        $business = CurrentBusiness::get();
        $mayView = Access::allows('commerce.seller.listing.view');
        $mayCreate = Access::allows('commerce.seller.listing.create');

        if ($business === null || ! ($mayView || $mayCreate) || ! ListingRefresh::ready() || ! ModuleSwitch::on($business, 'M15')) {
            return new self(false);
        }

        $ids = [];

        // Not collect(): that turns a page of products into its arrays.
        foreach ($items as $item) {
            $ids[] = (string) $item->getKey();
        }

        $listings = $ids === [] ? [] : OnlineListingVariant::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('item_id', $ids)->with('listing')->orderBy('created_at')->get()
            ->filter(fn ($v) => $v->listing !== null)->unique('item_id')->mapWithKeys(fn ($v) => [(string) $v->item_id => $v->listing])->all();
        // Batch 17 (M15.14): a vehicle or machine sold as this product.
        $listings += $ids === [] ? [] : BigListing::query()->where('business_id', $business->getKey())->whereIn('item_id', $ids)->with('listing')->orderByDesc('created_at')->get()
            ->mapWithKeys(fn ($b) => [(string) $b->item_id => $b->listing])->all();

        return new self(true, $listings, $mayView, $mayCreate);
    }

    public function listing(Item $item): ?OnlineListing
    {
        return $this->on ? ($this->listings[(string) $item->getKey()] ?? null) : null;
    }

    /** Can this product be put online with one press? */
    public function offers(Item $item): bool
    {
        return $this->on && $this->mayCreate && $this->listing($item) === null && Allotments::usable($item);
    }

    /** Is there anything to show for this product? */
    public function has(Item $item): bool
    {
        return $this->listing($item) !== null || $this->offers($item);
    }

    public function mayView(): bool
    {
        return $this->mayView;
    }
}
