<?php

namespace App\Modules\SellerOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SellerOrders\Requests\SellerDeliveryRuleRequest;
use App\Modules\SellerOrders\Support\DeliveryRules;
use App\Modules\Settings\ShopRules;
use App\Support\Access\CurrentBusiness;
use App\Support\Site\Locations;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M15.06 Delivery area, own charges and pickup, one page (/panel/seller/delivery). Added by hand (batch 12). */
class SellerDeliveryController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('seller_orders::delivery.edit', [
            'rule' => DeliveryRules::for($business),
            'charges' => ShopRules::charges(),
            'freeFrom' => ShopRules::freeFrom(),
            'perItem' => ShopRules::get('basis') === 'item',
            'district' => Locations::district(PublicListings::seller($business)['district']),
        ]);
    }

    public function update(SellerDeliveryRuleRequest $request): RedirectResponse
    {
        DeliveryRules::save(CurrentBusiness::get(), $request->validated(), (string) $request->user()->getKey());

        return redirect()->route('panel.seller_delivery.edit')->with('success', __('seller_delivery_rules.saved'));
    }
}
