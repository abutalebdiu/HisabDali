<?php

namespace App\Modules\ShopOffers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ShopOffers\Models\ShopCampaign;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\Site\ShopCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M21.02 /shop/offers: what is cheaper today, of one fair or all. Added by hand (batch 18). */
class OfferPageController extends Controller
{
    public function __invoke(Request $request): View
    {
        $campaigns = ShopCampaign::open()->filter(fn (ShopCampaign $c) => $c->isRunning())->values();
        $campaign = $campaigns->firstWhere('id', (string) $request->query('fair'));
        $on = (bool) PromotionSettings::get('offers_on');

        return view('shop_offers::site.index', [
            'campaigns' => $campaigns, 'campaign' => $campaign,
            'products' => $on ? ShopCatalog::search(null, null, ['offer' => (string) $campaign?->getKey(), 'reach' => BuyerArea::district()]) : null,
        ]);
    }
}
