<?php

namespace App\Modules\AdPackages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdPackages\Support\AdShops;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Support\AdCatalog;
use App\Modules\Classifieds\Support\AdFilters;
use App\Modules\Classifieds\Support\AdTree;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** M80.12 The page of a shop among the ads (/ads/shop/{slug}) while its package has one: its words, its place and its ads, to be filtered. Without such a package it leads to who gives the ads, or is not there. Added by hand (batch 22). */
class ShopAdsController extends Controller
{
    public function show(Request $request, string $slug): View|RedirectResponse
    {
        $shop = AdShops::shown($slug);

        if ($shop === null) {
            $giver = AdShops::giverOf($slug);
            abort_if($giver === null, 404);

            return redirect()->route('ads.person', $giver);
        }

        $ads = fn () => Ad::query()->shown()->where('ads.business_id', $shop->business_id);
        // Every ad of the shop, wherever it is: the reader's own district is no filter here.
        $filters = AdFilters::read($request, AdTree::pick($request->query('in')))->everywhere();

        return view('ad_packages::site.shop', [
            'shop' => $shop, 'business' => $shop->business, 'place' => AdShops::place($shop->business), 'filters' => $filters,
            'since' => Display::digits($shop->business->created_at->copy()->timezone('Asia/Dhaka')->format('Y')),
            'total' => $ads()->count(), 'kinds' => $this->kinds($ads()->toBase()->groupBy('ads.ad_category_id')->selectRaw('ads.ad_category_id as id, count(*) as n')->pluck('n', 'id')),
            'ads' => AdCatalog::order($filters->apply($ads()), $filters->sort)->with(AdCatalog::WITH)->paginate(AdCatalog::PER_PAGE)->withQueryString(),
        ]);
    }

    /** @param Collection<string, int> $counts by category @return list<array{category: AdCategory, count: int}> the main categories this shop has ads in, the most first */
    private function kinds(Collection $counts): array
    {
        $out = [];

        foreach (AdCategory::query()->whereIn('id', $counts->keys())->with('parent')->get() as $category) {
            $main = $category->parent ?? $category;
            $out[$main->key] = ['category' => $main, 'count' => ($out[$main->key]['count'] ?? 0) + (int) $counts[$category->getKey()]];
        }

        usort($out, fn (array $a, array $b) => $b['count'] <=> $a['count']);

        return $out;
    }
}
