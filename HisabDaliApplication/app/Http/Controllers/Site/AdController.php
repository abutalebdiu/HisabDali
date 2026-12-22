<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\AdPostRequest;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use App\Support\Site\MarketCategories;
use App\Support\Site\SampleAccount;
use App\Support\Site\SampleAds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Personal ads (M80; PG-P24–P28) with sample ads. Anyone with an account can
 * post, no business needed; every ad is reviewed before it goes live; an ad
 * lasts 60 days; buyers call (signed in) or chat. Nothing is saved in MS1a:
 * posting checks the form and shows "under review". Live in R2 (MS9).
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

    public function create(Request $request): View|RedirectResponse
    {
        // Posting needs an account (mobile OTP), not a business; the person comes back here after log-in.
        if (! auth()->check()) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('login')->with('status', __('market.post.login_first'));
        }

        return view('site.ads.post', [
            'categories' => MarketCategories::in('ads'),
            'selected' => MarketCategories::find($request->query('category')) ? $request->query('category') : null,
            // District and upazila come from the person's address and can be changed (M03.10).
            'person' => SampleAccount::person($request->user() ? ['name' => $request->user()->name, 'mobile' => $request->user()->localMobile(), 'district' => $request->user()->district, 'upazila' => $request->user()->upazila] : []),
        ]);
    }

    public function store(AdPostRequest $request): RedirectResponse
    {
        abort_unless(auth()->check(), 403);
        // MS1a sample: the ad is checked, not saved. In R2 it goes to the review queue (M80.07).
        $request->session()->flash('ad_title', $request->validated('title'));

        return redirect()->route('account.ads')->with('status', __('market.post.sent'));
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
