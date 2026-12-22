<?php

namespace App\Modules\Sellers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sellers\Requests\SellerStoreRequest;
use App\Modules\Sellers\Support\SellerException;
use App\Modules\Sellers\Support\Sellers;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M15.03 The store page's own form (/panel/seller/store) and a look at its
 * saved images. Added by hand (batch 10).
 */
class SellerStoreController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();
        $store = SellerStores::for($business);

        return view('sellers::store.edit', [
            'store' => $store ?? SellerStores::blank($business),
            'why' => Sellers::whyNotPublish($business),
            'public' => $store !== null && SellerStores::visible((string) $store->slug) !== null,
        ]);
    }

    public function update(SellerStoreRequest $request): RedirectResponse
    {
        try {
            $store = SellerStores::save(CurrentBusiness::get(), $request->storeData(), $request->images(), $request->removals());
        } catch (SellerException $e) {
            return back()->withInput($request->except(['logo', 'cover']))->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.seller_store.edit')
            ->with('success', __($store->is_published ? 'seller_store.msg.public' : 'seller_store.msg.saved'));
    }

    /** The owner sees the images before the page is public. */
    public function image(string $image): StreamedResponse
    {
        $path = SellerStores::for(CurrentBusiness::get())?->{$image.'_path'};
        abort_if($path === null || ! SellerStores::disk()->exists($path), 404);

        return SellerStores::disk()->response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
