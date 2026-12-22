<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use App\Support\Site\MarketCategories;
use App\Support\Site\SampleAds;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The public pages of personal ads (M80; PG-P24 to P26), still with the
 * sample ads, and only while samples are shown at all (SampleAds::ads()):
 * the real list, one real ad and the search come with M80.04 and M80.05.
 * Posting is real since batch 19: App\Modules\Classifieds.
 */
class AdController extends Controller
{
    public function index(Request $request): View
    {
        return view('site.ads.index', [
            'categories' => MarketCategories::in('ads'),
            'counts' => SampleAds::counts(),
            'top' => array_values(array_filter(SampleAds::search(), fn (array $a) => $a['top'])),
            'latest' => array_slice(SampleAds::search(), 0, 8),
        ]);
    }

    public function category(Request $request, string $category): View
    {
        $cat = MarketCategories::find($category);
        abort_unless($cat && in_array('ads', $cat['in'], true), 404);

        $filters = $this->filters($request);

        return view('site.ads.list', [
            'category' => $cat,
            'categories' => MarketCategories::in('ads'),
            'counts' => SampleAds::counts(),
            'ads' => SampleAds::search($category, $request->query('q'), $filters),
            'filters' => $filters,
            'conditions' => SampleAds::conditionsFor($category),
            'query' => (string) $request->query('q', ''),
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $ad = SampleAds::find($slug);
        abort_unless($ad !== null, 404);

        return view('site.ads.show', [
            'ad' => $ad,
            'category' => MarketCategories::find($ad['category']),
            'related' => array_slice(array_values(array_filter(SampleAds::search($ad['category']), fn (array $a) => $a['slug'] !== $slug)), 0, 4),
            'signedIn' => auth()->check(),
        ]);
    }

    /** Query filters, Bangla or English digits in the price range. */
    private function filters(Request $request): array
    {
        $num = fn ($v) => is_numeric($n = BanglaInput::number($v)) ? (int) $n : null;
        // With no district in the address, start from the person's own district (M03.10); "All districts" sends an empty one.
        $district = $request->has('district') ? $request->query('district') : BuyerArea::district();
        $condition = $request->query('condition');
        $sort = $request->query('sort');

        return [
            'district' => is_string($district) && Locations::district($district) ? $district : null,
            'condition' => in_array($condition, SampleAds::CONDITIONS, true) ? $condition : null,
            'min' => $num($request->query('min')),
            'max' => $num($request->query('max')),
            'sort' => in_array($sort, ['new', 'price_low', 'price_high'], true) ? $sort : 'new',
        ];
    }
}
