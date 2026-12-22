<?php

namespace App\Modules\Wishlists\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Wishlists\Support\Wishlist;
use App\Modules\Wishlists\Support\WishlistNews;
use App\Modules\Wishlists\Support\WishlistSettings;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M16.04 Saved products (PG-P23): a visitor's at /shop/wishlist, a signed-in person's at /account/wishlist. Added by hand (batch 17). */
class WishlistController extends Controller
{
    public function visitor(Request $request): View|RedirectResponse
    {
        return $request->user() !== null ? redirect()->route('account.wishlist') : view('wishlists::site.index', ['rows' => Wishlist::rows(), 'news' => null]);
    }

    public function mine(Request $request): View
    {
        return view('wishlists::site.index', ['rows' => Wishlist::rows(), 'news' => WishlistNews::wanted($request->user())]);
    }

    /** Save or take off, from a card, a product's page or the list. */
    public function toggle(Request $request): RedirectResponse
    {
        $done = Wishlist::toggle((string) $request->validate(['slug' => ['required', 'string', 'max:100']])['slug']);
        abort_if($done === 'gone', 404);

        return $done === 'full' ? back()->withErrors(['slug' => __('wishlist.full', ['max' => Display::number(WishlistSettings::get('max'))])])
            : back()->with('status', __('account.wishlist.'.$done));
    }

    public function news(Request $request): RedirectResponse
    {
        WishlistNews::set($request->user(), $on = $request->boolean('news'));

        return redirect()->route('account.wishlist')->with('status', __('wishlist.news.'.($on ? 'on' : 'off')));
    }
}
