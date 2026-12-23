<?php

namespace App\Modules\PriceBoard\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\PriceBoard\Requests\WatchRequest;
use App\Modules\PriceBoard\Support\BoardSettings;
use App\Modules\PriceBoard\Support\Place;
use App\Modules\PriceBoard\Support\Watches;
use App\Modules\PriceBoard\Support\WatchException;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** M29.02 The prices a person follows (/panel/market_prices/watches). Added by hand (batch 25). */
class WatchController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();

        return view('price_board::panel.watches', ['watches' => Watches::mine($request->user(), $business), 'place' => Place::of($business), 'newsOn' => (bool) BoardSettings::get('news_on'), 'hour' => BoardSettings::get('news_hour')]);
    }

    public function store(WatchRequest $request, string $subject): RedirectResponse
    {
        $subject = PriceSubject::query()->active()->whereKey($subject)->firstOrFail();

        try {
            $done = Watches::save($request->user(), CurrentBusiness::get(), $subject, $request->market(), $request->watch($subject));
        } catch (WatchException $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return redirect()->route('panel.market_prices.watches')->with('success', __($done['standing'] ? 'price_board.watch.saved_standing' : 'price_board.watch.saved', ['name' => $subject->label()]));
    }

    public function destroy(Request $request, string $watch): RedirectResponse
    {
        abort_unless(Watches::remove($request->user(), CurrentBusiness::get(), $watch), 404);

        return redirect()->route('panel.market_prices.watches')->with('success', __('price_board.watch.removed'));
    }

    /** Markets somebody can follow a price at: those of the district. @return Collection<int, PriceMarket> */
    public static function markets(Place $place): Collection
    {
        return $place->districtId === null ? collect() : PriceMarket::query()->active()->with(['upazila', 'district'])->where('district_id', $place->districtId)
            ->limit(100)->get()->sortBy(fn (PriceMarket $m) => $m->upazila_id === $place->upazilaId ? 0 : 1)->values();
    }
}
