<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Modules\Storefront\Support\ShopFilters;
use App\Support\Site\SampleAds;
use App\Support\Site\SampleServices;
use App\Support\Site\ShopCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One search for the whole market (PG-P35; owner's decision, 13 December
 * 2026; M16.02): the same words look in shop products, personal ads and
 * services, and the results come in three tabs with a count each. Every
 * result says where it comes from. Shop products are the sellers' own
 * (ShopCatalog), read a page at a time, with the filters of the product
 * list (ShopFilters) and only what reaches the buyer's area (M16.06). The
 * filters are the shop's alone; ads and services get theirs with M80, M81.
 */
class SearchController extends Controller
{
    public const TABS = ['shop', 'ads', 'services'];

    public function index(Request $request): View
    {
        $filters = ShopFilters::read($request);
        $query = $filters->words;
        $results = [
            'shop' => $query === '' ? [] : $filters->products(),
            'ads' => $query === '' ? [] : SampleAds::search(null, $query),
            'services' => $query === '' ? [] : SampleServices::inCategory(null, $query),
        ];
        $counts = array_map(fn ($found) => is_array($found) ? count($found) : $found->total(), $results);
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : null;
        // With no tab chosen, open the first tab that has results.
        $tab ??= collect(self::TABS)->first(fn ($t) => $counts[$t] > 0) ?? 'shop';

        return view('site.search', [
            'query' => $query, 'tab' => $tab, 'results' => $results, 'counts' => $counts,
            'filters' => $filters, 'hidden' => $query === '' || $tab !== 'shop' ? 0 : $filters->notReaching($counts['shop']),
            'categories' => ShopCatalog::categories(),
        ]);
    }
}
