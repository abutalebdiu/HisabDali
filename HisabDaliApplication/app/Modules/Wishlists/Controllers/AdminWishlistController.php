<?php

namespace App\Modules\Wishlists\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Wishlists\Models\WishlistItem;
use App\Modules\Wishlists\Requests\WishlistSettingsRequest;
use App\Modules\Wishlists\Support\WishlistSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M16.04 Saved products at HisabDali (/admin/wishlists): the limits, and what is saved most, never by whom. Added by hand (batch 17). */
class AdminWishlistController extends Controller
{
    public function index(): View
    {
        $most = WishlistItem::query()->toBase()->whereNotNull('online_listing_id')->groupBy('online_listing_id')->selectRaw('online_listing_id, count(*) as n')
            ->orderByDesc('n')->orderBy('online_listing_id')->limit(WishlistSettings::get('top'))->pluck('n', 'online_listing_id');
        $listings = OnlineListing::query()->withoutGlobalScope('business')->whereKey($most->keys()->all())->with('business')->get()->keyBy('id');

        return view('wishlists::admin.index', [
            'settings' => WishlistSettings::all(), 'defaults' => WishlistSettings::defaults(),
            'most' => $most->map(fn ($n, $id) => ['listing' => $listings->get($id), 'n' => (int) $n])->filter(fn (array $r) => $r['listing'] !== null)->values(),
        ]);
    }

    public function save(WishlistSettingsRequest $request): RedirectResponse
    {
        WishlistSettings::save($request->values());

        return redirect()->route('admin.wishlists.index')->with('success', __('wishlist.admin.saved'));
    }
}
