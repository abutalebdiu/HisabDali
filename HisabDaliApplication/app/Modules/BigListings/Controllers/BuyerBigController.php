<?php

namespace App\Modules\BigListings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BigListings\Models\ListingViewing;
use App\Modules\BigListings\Requests\ViewingRequest;
use App\Modules\BigListings\Support\BigListingException;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\BigListings\Support\BigPage;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\BigListings\Support\ViewingTimes;
use App\Modules\BigListings\Support\Viewings;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\PublicListings;
use App\Support\Site\ShopCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M15.14 The buyer's side: the seller's number, asking for a time to come,
 * and what became of it. Whoever asked with an account finds it there; a
 * visitor without one opens it with the key in their own link. Added by hand
 * (batch 17).
 */
class BuyerBigController extends Controller
{
    /** To the sign-in page, and back to this thing afterwards. */
    public function login(Request $request, string $slug): RedirectResponse
    {
        $request->session()->put('url.intended', route('shop.show', $this->listing($slug)->slug));

        return redirect()->route('login');
    }

    public function call(string $slug): RedirectResponse
    {
        try {
            BigPage::call($this->listing($slug));
        } catch (BigListingException $e) {
            return redirect()->to(route('shop.show', $slug).'#call')->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to(route('shop.show', $slug).'#call');
    }

    public function ask(ViewingRequest $request, string $slug): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user('web');

        try {
            $viewing = Viewings::ask($this->listing($slug), $data['day'], $data['time'], $data['name'], $data['mobile'], $data['note'] ?? null, $user);
        } catch (BigListingException $e) {
            return redirect()->to(route('shop.show', $slug).'#viewing')->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('shop.viewings.show', array_filter([$viewing->getKey(), $user === null ? $viewing->view_key : null]))->with('status', __('listing_viewings.done.asked'));
    }

    /** "আমার দেখতে যাওয়া": those of this account. */
    public function index(Request $request): View
    {
        return view('big_listings::viewings.mine', [
            'viewings' => ListingViewing::query()->where('user_id', $request->user()->getKey())->with(['listing.photos', 'listing.big', 'business'])
                ->orderByRaw('over_at IS NULL DESC')->orderByDesc('created_at')->paginate((int) BigSettings::get('per_page')),
        ]);
    }

    public function show(string $viewing, ?string $key = null): Response
    {
        $row = $this->find($viewing, $key);
        $public = $row->listing !== null && PublicListings::find((string) $row->listing->slug) !== null;
        $big = BigListings::of($row->listing);

        return response()->view('big_listings::viewings.show', [
            'viewing' => $row,
            'key' => $key,
            'big' => $big,
            'seller' => ShopCatalog::seller(PublicListings::seller($row->business)),
            'public' => $public,
            // Once both agreed, the buyer needs the seller's number to find the place.
            'mobile' => $row->state === ListingViewing::AGREED ? BigListings::mobile($big) : null,
            'days' => $public ? ViewingTimes::days($big) : [],
            'times' => ViewingTimes::times($big),
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function step(ViewingRequest $request, string $viewing): RedirectResponse
    {
        $data = $request->validated();
        $row = $this->find($viewing, $data['key'] ?? null);
        $to = redirect()->route('shop.viewings.show', array_filter([$row->getKey(), $data['key'] ?? null]));

        try {
            match ($data['step']) {
                'accept' => Viewings::accept($row),
                'again' => Viewings::again($row, $data['day'], $data['time']),
                'withdraw' => Viewings::withdraw($row),
            };
        } catch (BigListingException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('status', __('listing_viewings.done.'.$data['step']));
    }

    private function listing(string $slug): OnlineListing
    {
        $listing = PublicListings::find($slug);
        abort_unless($listing?->isBig() ?? false, 404);

        return $listing;
    }

    /** The visitor's own, or 404: a stranger's and one that is not there look the same. */
    private function find(string $id, ?string $key): ListingViewing
    {
        $row = ListingViewing::query()->with(['listing.photos', 'business'])->find($id);
        $userId = auth('web')->id();
        abort_unless($row !== null && (($userId !== null && (string) $row->user_id === (string) $userId) || ($key !== null && hash_equals((string) $row->view_key, $key))), 404);

        return $row;
    }
}
