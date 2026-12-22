<?php

namespace App\Modules\ShopReviews\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Modules\ShopReviews\Support\RatingSums;
use App\Modules\ShopReviews\Support\ReviewPhotos;
use App\Modules\ShopReviews\Support\Reviews;
use App\Support\BanglaInput;
use App\Support\Site\ShopCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M20.03 What everybody reads: all reviews of a product and of a shop, the rules with the figures of what was hidden, and the pictures. Added by hand (batch 17). */
class PublicReviewController extends Controller
{
    public function product(Request $request, string $slug): View
    {
        $listing = ShopCatalog::listing($slug) ?? abort(404);

        return view('shop_reviews::site.list', [
            'name' => $listing->title(), 'back' => route('shop.show', $slug), 'sum' => RatingSums::ofListing($listing), 'shop' => false,
            'route' => ['shop.product_reviews', $slug], 'stars' => $stars = $this->stars($request), 'reviews' => $reviews = Reviews::ofListing($listing, $stars), 'returned' => Reviews::returned($reviews),
        ]);
    }

    public function store(Request $request, string $slug): View
    {
        $store = SellerStores::visible($slug) ?? abort(404);

        return view('shop_reviews::site.list', [
            'name' => $store->name, 'back' => route('shop.store', $slug), 'sum' => RatingSums::ofShop((string) $store->business_id), 'shop' => true,
            'route' => ['shop.store_reviews', $slug], 'stars' => $stars = $this->stars($request), 'reviews' => $reviews = Reviews::ofShop((string) $store->business_id, $stars), 'returned' => Reviews::returned($reviews),
        ]);
    }

    public function rules(): View
    {
        return view('shop_reviews::site.rules', ['everywhere' => RatingSums::everywhere()]);
    }

    public function photo(string $review, string $photo, string $size): FileResponse
    {
        return ReviewPhotos::show(ShopReview::query()->findOrFail($review), $photo, $size);
    }

    private function stars(Request $request): ?int
    {
        $stars = BanglaInput::number($request->query('stars'));

        return is_string($stars) && preg_match('/^[1-5]$/', $stars) ? (int) $stars : null;
    }
}
