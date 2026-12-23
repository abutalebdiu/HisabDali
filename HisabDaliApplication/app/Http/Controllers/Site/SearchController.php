<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Modules\Classifieds\Support\AdCatalog;
use App\Modules\Classifieds\Support\AdFilters;
use App\Modules\Classifieds\Support\AdTree;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\Storefront\Support\BuyerArea;
use App\Modules\Storefront\Support\ShopFilters;
use App\Support\Site\ShopCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One search for the whole market (PG-P35; owner's decision, 13 December
 * 2026; M16.02): the same words look in shop products, personal ads and
 * services, and the results come in three tabs with a count each. Every
 * result says where it comes from. Shop products are the sellers' own
 * (ShopCatalog), read a page at a time, with the filters of the product
 * list (ShopFilters) and only what reaches the buyer's area (M16.06). Ads
 * are real since batch 20 (AdCatalog), with their own filters (AdFilters);
 * a search that means a vehicle shows people's own and those of showrooms
 * together there (M80.16). A tab that is not open counts by the words alone.
 * Services are the admin's list since batch 22 (Catalog), with the lowest
 * price of the providers in the buyer's district.
 */
class SearchController extends Controller
{
    public const TABS = ['shop', 'ads', 'services'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : null;
        // The filters of the ads and of the shop share names such as "min": they belong to the open tab.
        $shop = $tab === 'ads' ? $request->duplicate($request->only('q')) : $request;
        $filters = ShopFilters::read($shop);
        $query = $filters->words;
        $inAds = $tab === 'ads' ? AdTree::pick($request->query('in')) : null;
        $adFilters = AdFilters::read($request, $inAds, wordsOnly: $tab !== 'ads');
        $results = [
            'shop' => $query === '' ? [] : $filters->products(),
            'ads' => $query === '' ? [] : AdCatalog::search($adFilters, $tab === 'ads' ? null : 1),
            'services' => $query === '' ? [] : Catalog::items(null, $query)->all(),
        ];
        $counts = array_map(fn ($found) => is_array($found) ? count($found) : $found->total(), $results);
        // With no tab chosen, open the first tab that has results.
        $tab ??= collect(self::TABS)->first(fn ($t) => $counts[$t] > 0) ?? 'shop';

        return view('site.search', [
            'query' => $query, 'tab' => $tab, 'results' => $results, 'counts' => $counts,
            'serviceFrom' => $tab === 'services' ? Offers::from(array_map(fn ($item) => (string) $item->getKey(), $results['services']), BuyerArea::district()) : [],
            'filters' => $filters, 'hidden' => $query === '' || $tab !== 'shop' ? 0 : $filters->notReaching($counts['shop']),
            'categories' => ShopCatalog::categories(),
            'adFilters' => $adFilters, 'adCategories' => $tab === 'ads' ? AdTree::open() : [],
            'adsEverywhere' => $tab !== 'ads' || $query === '' || $adFilters->isWholeCountry() ? null : AdCatalog::total($adFilters->everywhere()),
        ]);
    }
}
