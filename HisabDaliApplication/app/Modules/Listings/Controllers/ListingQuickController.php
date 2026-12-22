<?php

namespace App\Modules\Listings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Support\ListingException;
use App\Modules\Listings\Support\Listings;
use App\Modules\Listings\Support\ListingStatus;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * M15.09 "অনলাইনে দিন" on a stock product: its draft is made (or the one it
 * is on already is opened) and the page says what is still missing before
 * it can go live. Added by hand (batch 12).
 */
class ListingQuickController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['item_id' => ['required', 'uuid']]);
        $business = CurrentBusiness::get();
        // The model's own scope: a product of another business is not found.
        $item = Item::query()->with(['category', 'baseUnit', 'packUnit'])->findOrFail($data['item_id']);

        // Batch 17 (M15.14): a vehicle or machine goes to its own form, with the product filled in.
        if (BigListings::isBig($item->category)) {
            return redirect()->route('panel.big_listings.create', ['item' => $item->getKey()]);
        }

        try {
            [$listing, $new] = Listings::draftFor($business, $item, (string) $request->user()->getKey());
        } catch (ListingException $e) {
            return back()->with('error', $e->userMessage());
        }

        $missing = $listing->sellerActions() === ['submit'] ? ListingStatus::missing($business, $listing) : [];
        $message = __('listing_bulk.quick.'.($new ? 'made' : 'there'), ['name' => $listing->name, 'state' => $listing->statusLabel()]);

        if ($listing->sellerActions() === ['submit']) {
            $message .= ' '.($missing === [] ? __('listing_bulk.quick.ready') : __('listing_bulk.quick.missing', ['list' => implode(', ', $missing)]));
        }

        $to = match (true) {
            $listing->isEditable() && Access::allows('commerce.seller.listing.update') => redirect()->route('panel.online_listings.edit', $listing),
            Access::allows('commerce.seller.listing.view') => redirect()->route('panel.online_listings.show', $listing),
            default => back(),
        };

        return $to->with('success', $message);
    }
}
