<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdCatalog;
use App\Modules\Classifieds\Support\AdFilters;
use App\Modules\Classifieds\Support\AdStats;
use App\Modules\Classifieds\Support\AdTree;
use App\Modules\Classifieds\Support\AdVehicles;
use App\Support\Site\SampleAds;
use App\Support\Site\ShopCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M80.04, M80.05, M80.16 The public pages of personal ads (PG-P24 to P26,
 * the seller's page and the safety page). Real ads since batch 20, asked
 * for only through AdCatalog; sample ads stand after them while the shop's
 * samples are on. Posting, "my ads", getting in touch and reporting are in
 * App\Modules\Classifieds, AdChats and AdReview.
 */
class AdController extends Controller
{
    /** What in the address makes /ads a list instead of the front page of the ads. */
    private const LISTS = ['q', 'sort', 'page', 'min', 'max', 'by', 'upazila', 'union'];

    public function index(Request $request): View|RedirectResponse
    {
        // The category picked in the filters of the list of everything.
        if (($in = AdTree::pick($request->query('in'))) !== null) {
            return redirect()->route('ads.category', [$in->key] + $request->except('in', 'page'));
        }

        $filters = AdFilters::read($request);

        if ($request->hasAny(self::LISTS) || $request->has('in')) {
            return $this->list($filters);
        }

        $latest = AdCatalog::some(8, $filters);

        return view('classifieds::public.index', [
            'filters' => $filters,
            'categories' => AdTree::open(),
            'counts' => AdCatalog::counts($filters),
            'top' => AdCatalog::some(8, $filters, onlyTop: true),
            // Samples fill the page up, as in the shop.
            'latest' => array_slice([...AdCatalog::asTiles($latest), ...AdCatalog::samples($filters)], 0, 8),
            // An empty district is not an empty site.
            'elsewhere' => $latest->isEmpty() && ! $filters->isWholeCountry() ? AdCatalog::some(8) : collect(),
        ]);
    }

    public function category(Request $request, string $category): View|RedirectResponse
    {
        $cat = AdTree::pick($category) ?? AdCatalog::closing($category);
        abort_if($cat === null, 404);

        // Words of the first pages ("household") and capital letters lead to the one address.
        if ($cat->key !== $category) {
            return redirect()->route('ads.category', [$cat->key] + $request->query(), 301);
        }

        return $this->list(AdFilters::read($request, $cat));
    }

    public function show(Request $request, string $slug): View|RedirectResponse
    {
        $ad = AdCatalog::find($slug);

        if ($ad !== null) {
            AdStats::view($ad, $request);

            return view('classifieds::public.show', [
                'ad' => $ad,
                'photos' => $ad->photos,
                'seller' => AdCatalog::seller($ad),
                'similar' => AdCatalog::similar($ad),
                'own' => $request->user() !== null && (string) $request->user()->getKey() === (string) $ad->user_id,
                'about' => Str::limit(trim((string) preg_replace('/\s+/u', ' ', $ad->priceLabel().', '.$ad->placeLabel().'. '.$ad->description)), 155),
            ]);
        }

        // One's own, not on show: the page that says how it stands.
        if ($request->user() !== null && ($mine = Ad::query()->where('user_id', $request->user()->getKey())->where('slug', $slug)->first()) !== null) {
            return redirect()->route('account.ads.show', $mine);
        }

        if (($gone = AdCatalog::gone($slug)) !== null) {
            return view('classifieds::public.gone', ['ad' => $gone, 'similar' => AdCatalog::similar($gone)]);
        }

        $sample = SampleAds::find($slug);
        abort_if($sample === null, 404);

        return view('classifieds::public.sample', ['ad' => $sample, 'category' => AdTree::pick($sample['category'])]);
    }

    /** What one person has on show; nobody is found here who has nothing. */
    public function person(string $user): View
    {
        $ads = AdCatalog::ofPerson($user);
        abort_if($ads->total() === 0, 404);
        $first = Ad::query()->shown()->where('ads.user_id', $user)->with(['user', 'business'])->orderByDesc('ads.live_at')->first();

        return view('classifieds::public.person', ['ads' => $ads, 'seller' => AdCatalog::seller($first)]);
    }

    public function safety(): View
    {
        return view('classifieds::public.safety');
    }

    private function list(AdFilters $filters): View
    {
        $category = $filters->category;
        $ads = AdCatalog::search($filters);

        return view('classifieds::public.list', [
            'filters' => $filters,
            'category' => $category,
            'main' => $category?->parent ?? $category,
            'categories' => AdTree::open(),
            'counts' => AdCatalog::counts($filters),
            'ads' => $ads,
            'everywhere' => $filters->isWholeCountry() ? null : AdCatalog::total($filters->everywhere()),
            'vehicles' => AdVehicles::isOne($category),
            'shopCategory' => AdVehicles::isOne($category) ? (ShopCatalog::category(AdVehicles::CATEGORY)['slug'] ?? null) : null,
        ]);
    }
}
