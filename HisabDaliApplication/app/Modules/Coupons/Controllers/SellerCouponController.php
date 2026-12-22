<?php

namespace App\Modules\Coupons\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Coupons\Models\Coupon;
use App\Modules\Coupons\Requests\CouponRequest;
use App\Modules\Coupons\Support\CouponException;
use App\Modules\Coupons\Support\Coupons;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\ShopOffers\Controllers\ShopOfferController;
use App\Modules\ShopOffers\Models\ShopOffer;
use App\Modules\ShopOffers\Support\PromotionFigures;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Site\ShopCategories;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M21.01 The open business's coupons, with what each brought. Added by hand (batch 18). */
class SellerCouponController extends Controller
{
    public function index(Request $request): View
    {
        $counts = collect(ShopOffer::STATES)->mapWithKeys(fn (string $s) => [$s => $this->own()->inState($s)->count()])->all();
        $state = in_array($request->query('status'), ShopOffer::STATES, true) ? (string) $request->query('status') : 'running';
        $coupons = $this->own()->inState($state)->with('category')->withCount('listings')->orderByDesc('starts_on')->orderByDesc('id')->paginate((int) PromotionSettings::get('per_page'))->withQueryString();

        return view('coupons::panel.index', ['coupons' => $coupons, 'state' => $state, 'counts' => $counts, 'figures' => PromotionFigures::coupons($coupons->modelKeys()), 'on' => Coupons::on(false)]);
    }

    public function create(): View
    {
        return $this->form((new Coupon)->forceFill(['kind' => Coupon::PERCENT, 'scope' => Coupon::ALL, 'starts_on' => ShopOffer::today(), 'per_buyer' => PromotionSettings::get('uses_per_buyer'), 'is_public' => true]));
    }

    public function store(CouponRequest $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function edit(string $coupon): View|RedirectResponse
    {
        $row = $this->own()->findOrFail($coupon);

        return in_array($row->stateNow(), ['over', 'stopped'], true) ? redirect()->route('panel.coupons.index', ['status' => $row->stateNow()]) : $this->form($row);
    }

    public function update(CouponRequest $request, string $coupon): RedirectResponse
    {
        return $this->save($request, $this->own()->findOrFail($coupon));
    }

    public function stop(Request $request, string $coupon): RedirectResponse
    {
        try {
            Coupons::stop($this->own()->findOrFail($coupon), 'seller', null, (string) $request->user()->getKey());
        } catch (CouponException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.coupons.index')->with('success', __('coupon.done.stopped'));
    }

    private function save(CouponRequest $request, ?Coupon $coupon): RedirectResponse
    {
        try {
            $row = Coupons::save(CurrentBusiness::get(), $coupon, $request->values(), (string) $request->user()->getKey());
        } catch (CouponException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.coupons.index', ['status' => $row->stateNow()])->with('success', __('coupon.done.saved'));
    }

    private function form(Coupon $coupon): View
    {
        return view('coupons::panel.form', [
            'coupon' => $coupon, 'fixed' => $coupon->exists && ($coupon->stateNow() === 'running' || $coupon->uses()->exists()), 'categories' => ShopCategories::options(),
            'products' => ShopOfferController::products(), 'picked' => $coupon->exists ? $coupon->listings()->pluck('online_listings.id')->all() : [], 'limit' => DiscountLimits::limitFor(CurrentBusiness::get(), (string) request()->user()->getKey()),
        ]);
    }

    private function own(): Builder
    {
        return Coupon::query()->ofSeller(CurrentBusiness::get());
    }
}
