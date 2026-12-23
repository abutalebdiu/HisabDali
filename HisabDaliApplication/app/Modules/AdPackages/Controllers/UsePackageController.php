<?php

namespace App\Modules\AdPackages\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\AdPackages\Support\AdPackageException;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\AdPackages\Support\AdPackageStats;
use App\Modules\AdPackages\Support\AdShops;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdStats;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M80.12 What the business does with its package: which ads stand on top (/panel/ad_package/ads), the figures of all its ads (/stats), and the words of its page among the ads (/shop). Added by hand (batch 22). */
class UsePackageController extends Controller
{
    /** The ads of the shop, whoever of its people gave them; a draft is seen only by who writes it. */
    public function ads(Request $request): View
    {
        $id = (string) $this->business()->getKey();
        $all = $request->query('show') === 'all';
        $ads = Ad::query()->sent()->where('business_id', $id)->when(! $all, fn ($q) => $q->live())->with(['category.parent', 'photos', 'user'])
            ->orderByRaw('case when package_top_until > ? then 0 else 1 end', [now()])->orderByRaw('listed_at DESC NULLS LAST')->orderByDesc('id')->paginate(20)->withQueryString();

        return view('ad_packages::panel.ads', [
            'ads' => $ads, 'all' => $all, 'running' => AdPackages::running($id), 'onTop' => AdPackages::onTop($id)->count(), 'used' => AdPackages::used($id),
            'figures' => AdStats::sums($ads->getCollection()->map(fn (Ad $ad) => (string) $ad->getKey())->all()),
        ]);
    }

    public function top(string $ad): RedirectResponse
    {
        return $this->act('panel.ad_package.ads', 'top_on', fn () => AdPackages::putOnTop($this->business(), $ad));
    }

    public function untop(string $ad): RedirectResponse
    {
        return $this->act('panel.ad_package.ads', 'top_off', fn () => AdPackages::takeFromTop($this->business(), $ad));
    }

    public function stats(Request $request): View
    {
        $id = (string) $this->business()->getKey();
        $days = in_array((int) $request->query('days'), AdPackageStats::SPANS, true) ? (int) $request->query('days') : 30;
        $may = (bool) AdPackages::running($id)?->has_stats;

        return view('ad_packages::panel.stats', [
            'may' => $may, 'days' => $days, 'sums' => $may ? AdPackageStats::sums($id, $days) : [], 'byDay' => $may ? AdPackageStats::byDay($id, $days) : [], 'byAd' => $may ? AdPackageStats::byAd($id, $days) : [],
        ]);
    }

    public function shop(): View
    {
        $running = AdPackages::running((string) $this->business()->getKey());

        return view('ad_packages::panel.shop', ['may' => (bool) $running?->has_shop_page, 'shop' => $running?->has_shop_page ? AdShops::of($this->business()) : null]);
    }

    public function words(Request $request): RedirectResponse
    {
        abort_unless((bool) AdPackages::running((string) $this->business()->getKey())?->has_shop_page, 404);
        $about = $request->validate(['about' => ['nullable', 'string', 'max:600']], [], ['about' => __('ad_package.shop.about')])['about'] ?? null;

        return $this->act('panel.ad_package.shop', 'words', fn () => AdShops::write($this->business(), $about === null ? null : (string) BanglaInput::text($about)));
    }

    private function act(string $page, string $done, Closure $step): RedirectResponse
    {
        try {
            $step();
        } catch (AdPackageException $e) {
            return back(fallback: route($page))->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return back(fallback: route($page))->with('success', __('ad_package.done.'.$done));
    }

    private function business(): Business
    {
        /** @var Business $business the "business" middleware saw to it */
        $business = CurrentBusiness::get();

        return $business;
    }
}
