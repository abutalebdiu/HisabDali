<?php

namespace App\Modules\Sellers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Sellers\Support\Licences;
use App\Modules\Sellers\Support\SellerStores;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M15.03 The public store page, /shop/stores/{slug}. A page that is off,
 * or whose seller is not verified (or suspended), is a plain 404. Products
 * come with the listings of MS6 (M15.11). Added by hand (batch 10).
 */
class StorePageController extends Controller
{
    public function show(string $slug): View
    {
        $store = SellerStores::visible($slug) ?? abort(404);

        return view('sellers::store.public', [
            'store' => $store,
            // Type, shop and last day only; numbers stay masked (M15.03).
            'licences' => Licences::query($store->business)->with('outlet')->valid()->orderBy('licence_type')->get(),
        ]);
    }

    public function image(string $slug, string $image): StreamedResponse
    {
        /** @var SellerStore $store */
        $store = SellerStores::visible($slug) ?? abort(404);
        $path = $store->{$image.'_path'};
        abort_if($path === null || ! SellerStores::disk()->exists($path), 404);

        return SellerStores::disk()->response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=600']);
    }
}
