<?php

namespace App\Modules\EidSeasons\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ProductCategory;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\EidSeasons\Models\EidDiscount;
use App\Modules\EidSeasons\Models\EidSeason;
use App\Modules\EidSeasons\Requests\EidDiscountRequest;
use App\Modules\EidSeasons\Support\SeasonDiscounts;
use App\Modules\EidSeasons\Support\SeasonException;
use App\Modules\EidSeasons\Support\SeasonSettings;
use App\Modules\Items\Models\Item;
use App\Modules\Sales\Support\DiscountLimits;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M62.05 What a season gives off: set by who may, with a word when a price goes below cost, and stopped. Added by hand (batch 38). */
class EidDiscountController extends Controller
{
    public function create(Request $request, EidSeason $eidSeason): View
    {
        $items = Item::query()->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->orderBy('name')->limit((int) SeasonSettings::get('items_max'))->get(['id', 'name', 'category_id']);
        $name = app()->getLocale() === 'en' ? 'name_en' : 'name_bn';

        return view('eid_seasons::discount', [
            'eidSeason' => $eidSeason, 'items' => $items->pluck('name', 'id')->all(), 'goods' => ClothGood::query()->orderByRaw('lower(name)')->pluck('name', 'id')->all(),
            // Only categories the shop has goods in.
            'categories' => ProductCategory::query()->whereIn('id', $items->pluck('category_id')->filter()->unique())->orderBy($name)->pluck($name, 'id')->all(),
            'limit' => DiscountLimits::limitFor(CurrentBusiness::get(), (string) $request->user()->getKey()), 'most' => (int) SeasonSettings::get('max_percent'),
        ]);
    }

    public function store(EidDiscountRequest $request, EidSeason $eidSeason): RedirectResponse
    {
        $business = CurrentBusiness::get();

        try {
            // Below what the goods cost is allowed, but only knowingly: told to who may see costs.
            if (Access::allows('core.ledger.account.view') && ! $request->boolean('confirm_below') && ($below = SeasonDiscounts::belowCost($business, $eidSeason, $request->values())) !== []) {
                return back()->withInput()->with('eid_below', array_slice($below, 0, 10))->with('eid_below_count', count($below));
            }

            SeasonDiscounts::add($business, $eidSeason, $request->values(), (string) $request->user()->getKey());
        } catch (SeasonException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.eid_seasons.show', $eidSeason)->with('success', __('eid_seasons.done.added'));
    }

    public function stop(EidSeason $eidSeason, EidDiscount $eidDiscount): RedirectResponse
    {
        abort_unless((string) $eidDiscount->season_id === (string) $eidSeason->getKey(), 404);
        SeasonDiscounts::stop(CurrentBusiness::get(), $eidDiscount);

        return redirect()->route('panel.eid_seasons.show', $eidSeason)->with('success', __('eid_seasons.done.stopped'));
    }
}
