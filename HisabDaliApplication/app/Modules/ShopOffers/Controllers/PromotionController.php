<?php

namespace App\Modules\ShopOffers\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Coupons\Models\Coupon;
use App\Modules\Coupons\Support\CouponException;
use App\Modules\Coupons\Support\Coupons;
use App\Modules\ShopOffers\Models\ShopOffer;
use App\Modules\ShopOffers\Requests\PromotionSettingsRequest;
use App\Modules\ShopOffers\Requests\StopRequest;
use App\Modules\ShopOffers\Support\PromotionException;
use App\Modules\ShopOffers\Support\PromotionFigures;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Modules\ShopOffers\Support\ShopOffers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M21 Offers and coupons of all shops for HisabDali: what runs, stopping one with a reason, and the rules. Added by hand (batch 18). */
class PromotionController extends Controller
{
    public const TABS = ['offers', 'coupons'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : 'offers';
        $search = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
        $sellers = fn ($q) => $q->when($search !== '', fn ($w) => $w->where(fn ($x) => $x->whereRaw('lower(name) like ?', [$like])->orWhereIn('business_id', Business::query()->whereRaw('lower(name) like ?', [$like])->select('id'))));
        $lists = [
            'offers' => ShopOffer::query()->withoutGlobalScope('business')->running(),
            'coupons' => Coupon::query()->inState('running')->whereNotNull('business_id'),
        ];
        $counts = array_map(fn ($q) => (clone $q)->count(), $lists);
        $rows = $sellers($lists[$tab])->orderBy('ends_on')->orderBy('id')->paginate((int) PromotionSettings::get('per_page'))->withQueryString();

        return view('shop_offers::admin.index', [
            'rows' => $rows, 'tab' => $tab, 'counts' => $counts, 'search' => $search, 'sellers' => Business::query()->whereKey($rows->pluck('business_id')->unique()->all())->pluck('name', 'id'),
            'figures' => $tab === 'offers' ? PromotionFigures::offers($rows->modelKeys()) : PromotionFigures::coupons($rows->modelKeys()),
        ]);
    }

    public function stopOffer(StopRequest $request, string $offer): RedirectResponse
    {
        try {
            ShopOffers::stop(ShopOffer::query()->withoutGlobalScope('business')->findOrFail($offer), 'admin', (string) $request->validated('reason'), $this->admin());
        } catch (PromotionException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('admin.promotions.index')->with('success', __('shop_offer.done.stopped'));
    }

    public function stopCoupon(StopRequest $request, string $coupon): RedirectResponse
    {
        try {
            Coupons::stop(Coupon::query()->whereNotNull('business_id')->findOrFail($coupon), 'admin', (string) $request->validated('reason'), $this->admin());
        } catch (CouponException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('admin.promotions.index', ['status' => 'coupons'])->with('success', __('coupon.done.stopped'));
    }

    public function settings(): View
    {
        return view('shop_offers::admin.settings', ['settings' => PromotionSettings::all(), 'defaults' => PromotionSettings::defaults()]);
    }

    public function saveSettings(PromotionSettingsRequest $request): RedirectResponse
    {
        PromotionSettings::save($request->values());

        return redirect()->route('admin.promotions.settings')->with('success', __('shop_offer.settings.saved'));
    }

    private function admin(): ?string
    {
        return ((string) request()->user('admin')?->getKey()) ?: null;
    }
}
