<?php

namespace App\Modules\BigListings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BigListings\Models\ListingViewing;
use App\Modules\BigListings\Requests\ViewingRequest;
use App\Modules\BigListings\Support\BigListingException;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\BigListings\Support\Viewings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M15.14 Who wants to come and see the seller's vehicles and machines (/panel/viewings). Added by hand (batch 17). */
class SellerViewingController extends Controller
{
    /** Tab => states. */
    private const TABS = ['new' => [ListingViewing::ASKED], 'waiting' => [ListingViewing::OFFERED], 'agreed' => [ListingViewing::AGREED], 'over' => null];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $tab = array_key_exists((string) $request->query('show'), self::TABS) ? (string) $request->query('show') : null;
        $of = fn (string $tab) => ListingViewing::query()->ofSeller($business)->when(self::TABS[$tab] !== null, fn ($q) => $q->whereIn('state', self::TABS[$tab]), fn ($q) => $q->whereNotNull('over_at'));
        $counts = array_map(fn (string $t) => $of($t)->count(), array_combine(array_keys(self::TABS), array_keys(self::TABS)));
        // Without a choice: what waits for an answer, else what was agreed.
        $tab ??= $counts['new'] > 0 || $counts['agreed'] === 0 ? 'new' : 'agreed';

        return view('big_listings::viewings.seller', [
            'viewings' => $of($tab)->with(['listing.big'])
                ->when($tab === 'over', fn ($q) => $q->orderByDesc('over_at'), fn ($q) => $q->orderByRaw('COALESCE(meets_at, offered_at, wanted_at)'))->orderBy('id')
                ->paginate((int) BigSettings::get('per_page'))->withQueryString(),
            'tab' => $tab,
            'counts' => $counts,
        ]);
    }

    public function step(ViewingRequest $request, string $viewing): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $row = ListingViewing::query()->ofSeller($business)->findOrFail($viewing);
        $data = $request->validated();

        try {
            Viewings::bySeller($business, $row, $data['step'], $data['answer'] ?? null, $data['day'] ?? null, $data['time'] ?? null, (string) $request->user()->getKey());
        } catch (BigListingException $e) {
            return back()->withInput($request->input() + ['viewing' => $viewing])->withErrors([$e->field => $e->userMessage()]);
        }

        return back()->with('success', __('listing_viewings.done.'.$data['step']));
    }
}
