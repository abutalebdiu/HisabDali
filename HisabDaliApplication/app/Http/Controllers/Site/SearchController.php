<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Site\SampleAds;
use App\Support\Site\SampleCatalog;
use App\Support\Site\SampleServices;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One search for the whole market (PG-P35; owner's decision, 13 December
 * 2026; M16.02): the same words look in shop products, personal ads and
 * services, and the results come in three tabs with a count each. Every
 * result says where it comes from.
 */
class SearchController extends Controller
{
    public const TABS = ['shop', 'ads', 'services'];

    public function index(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $results = [
            'shop' => $query === '' ? [] : SampleCatalog::search(null, $query),
            'ads' => $query === '' ? [] : SampleAds::search(null, $query),
            'services' => $query === '' ? [] : SampleServices::inCategory(null, $query),
        ];
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : null;
        // With no tab chosen, open the first tab that has results.
        $tab ??= collect(self::TABS)->first(fn ($t) => $results[$t] !== []) ?? 'shop';

        return view('site.search', ['query' => $query, 'tab' => $tab, 'results' => $results]);
    }
}
