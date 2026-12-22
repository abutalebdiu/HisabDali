<?php

namespace App\Modules\Listings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingPhoto;
use App\Modules\Listings\Requests\ListingPhotosRequest;
use App\Modules\Listings\Support\ListingException;
use App\Modules\Listings\Support\ListingPhotos;
use App\Modules\Listings\Support\ListingStatus;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M15.11 The photos of an online product: add, look, make one the main
 * one, take one off. New photos of a live product are looked at like new
 * words (ListingStatus::afterEdit). Added by hand (batch 12).
 */
class OnlineListingPhotoController extends Controller
{
    public function store(ListingPhotosRequest $request, OnlineListing $onlineListing): RedirectResponse
    {
        $business = CurrentBusiness::get();

        if (! $onlineListing->isEditable()) {
            return redirect()->route('panel.online_listings.show', $onlineListing)->with('error', __('online_listings.errors.in_review'));
        }

        try {
            $added = ListingPhotos::add($business, $onlineListing, $request->photos());
        } catch (ListingException $e) {
            return $this->back($onlineListing)->withErrors([$e->field => $e->userMessage()]);
        }

        if ($added > 0) {
            ListingStatus::afterEdit($business, $onlineListing, true, (string) $request->user()->getKey());
        }

        return ($onlineListing->isEditable() ? $this->back($onlineListing) : redirect()->route('panel.online_listings.show', $onlineListing))
            ->with('success', __($added > 0 ? 'online_listings.msg.photos_added' : 'online_listings.msg.photos_same', ['n' => Display::number($added)]));
    }

    public function show(OnlineListing $onlineListing, string $photo, string $size): StreamedResponse
    {
        return self::file($this->photo($onlineListing, $photo), $size);
    }

    public function main(OnlineListing $onlineListing, string $photo): RedirectResponse
    {
        ListingPhotos::makeMain($onlineListing, $this->photo($onlineListing, $photo));

        return $this->back($onlineListing)->with('success', __('online_listings.msg.photo_main'));
    }

    public function destroy(OnlineListing $onlineListing, string $photo): RedirectResponse
    {
        if ($onlineListing->isLive() && $onlineListing->photos()->count() <= 1) {
            return $this->back($onlineListing)->with('error', __('online_listings.errors.last_photo'));
        }

        ListingPhotos::remove($onlineListing, $this->photo($onlineListing, $photo));

        return $this->back($onlineListing)->with('success', __('online_listings.msg.photo_removed'));
    }

    /** The picture itself, for the seller and the admin (never kept by a shared cache). */
    public static function file(OnlineListingPhoto $photo, string $size): StreamedResponse
    {
        $path = (string) $photo->{ListingPhotos::SIZES[$size]};
        abort_unless(ListingPhotos::disk()->exists($path), 404);

        return ListingPhotos::disk()->response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=600']);
    }

    private function photo(OnlineListing $listing, string $id): OnlineListingPhoto
    {
        return $listing->photos()->whereKey($id)->firstOrFail();
    }

    private function back(OnlineListing $listing): RedirectResponse
    {
        return redirect()->to(route('panel.online_listings.edit', $listing).'#photos');
    }
}
