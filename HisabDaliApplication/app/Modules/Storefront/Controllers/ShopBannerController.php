<?php

namespace App\Modules\Storefront\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Storefront\Models\ShopBanner;
use App\Modules\Storefront\Requests\ShopBannerRequest;
use App\Modules\Storefront\Support\Banners;
use App\Modules\Storefront\Support\StorefrontSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M16.01 Shop banners: list, search, add, view, edit and delete. Generated
 * by "php artisan hisab:crud shop_banners", then hand-edited (Added by hand,
 * batch 12): saving through Banners (picture, audit) and the picture itself
 * for the admin, who also sees banners that are off or not begun.
 */
class ShopBannerController extends Controller
{
    public function index(Request $request): View
    {
        $search = (string) $request->query('q', '');

        $shopBanners = ShopBanner::query()
            ->with('category')
            ->search($search)
            ->orderBy('sort')
            ->orderByDesc('starts_on')
            ->paginate((int) StorefrontSettings::get('banners_per_page'))
            ->withQueryString();

        return view('storefront::shop_banners.index', ['shopBanners' => $shopBanners, 'search' => $search]);
    }

    public function create(): View
    {
        return view('storefront::shop_banners.create', ['shopBanner' => (new ShopBanner)->forceFill(['starts_on' => Banners::today()])]);
    }

    public function store(ShopBannerRequest $request): RedirectResponse
    {
        $shopBanner = Banners::save(null, $request->bannerData(), $request->picture());

        return redirect()
            ->route('admin.shop_banners.show', $shopBanner)
            ->with('success', __('ui.saved', ['item' => __('shop_banners.singular')]));
    }

    public function show(ShopBanner $shopBanner): View
    {
        return view('storefront::shop_banners.show', ['shopBanner' => $shopBanner->load('category'), 'link' => Banners::link($shopBanner)]);
    }

    public function edit(ShopBanner $shopBanner): View
    {
        return view('storefront::shop_banners.edit', ['shopBanner' => $shopBanner]);
    }

    public function update(ShopBannerRequest $request, ShopBanner $shopBanner): RedirectResponse
    {
        Banners::save($shopBanner, $request->bannerData(), $request->picture(), $request->boolean('remove_picture'));

        return redirect()
            ->route('admin.shop_banners.show', $shopBanner)
            ->with('success', __('ui.updated', ['item' => __('shop_banners.singular')]));
    }

    public function destroy(ShopBanner $shopBanner): RedirectResponse
    {
        Banners::delete($shopBanner);

        return redirect()
            ->route('admin.shop_banners.index')
            ->with('success', __('ui.deleted', ['item' => __('shop_banners.singular')]));
    }

    public function picture(ShopBanner $shopBanner): StreamedResponse
    {
        abort_if($shopBanner->picture_path === null || ! Banners::disk()->exists($shopBanner->picture_path), 404);

        return Banners::disk()->response($shopBanner->picture_path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
