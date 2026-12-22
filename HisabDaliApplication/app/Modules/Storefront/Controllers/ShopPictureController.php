<?php

namespace App\Modules\Storefront\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Listings\Support\ListingPhotos;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Storefront\Models\ShopBanner;
use App\Modules\Storefront\Support\Banners;
use Illuminate\Contracts\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M16.01 The pictures of the shop for visitors. The files are on a private
 * disk: a product's photo is given out only while buyers may see the product
 * (so it is gone with a suspended seller), a banner's only while it runs.
 * Added by hand (batch 12).
 */
class ShopPictureController extends Controller
{
    public function listing(string $slug, string $photo, string $size): StreamedResponse
    {
        $listing = PublicListings::find($slug) ?? abort(404);
        $row = $listing->photos->firstWhere('id', $photo) ?? abort(404);

        return $this->give(ListingPhotos::disk(), $row->{ListingPhotos::SIZES[$size]});
    }

    public function banner(string $banner): StreamedResponse
    {
        $row = ShopBanner::query()->running()->find($banner) ?? abort(404);

        return $this->give(Banners::disk(), $row->picture_path);
    }

    /** Kept by the browser for ten minutes, as on the store page (M15.03). */
    private function give(Filesystem $disk, ?string $path): StreamedResponse
    {
        abort_if($path === null || ! $disk->exists($path), 404);

        return $disk->response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=600']);
    }
}
