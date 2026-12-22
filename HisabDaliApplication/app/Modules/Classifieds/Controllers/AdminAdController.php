<?php

namespace App\Modules\Classifieds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Requests\AdSettingsRequest;
use App\Modules\Classifieds\Requests\AdTakeDownRequest;
use App\Modules\Classifieds\Support\AdException;
use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * M80.02 The admin's first look at personal ads (/admin/ads): everything that
 * was sent, never a draft, with what the machine found in words and pictures;
 * one can be taken down with a reason. Approving is M80.07. Also the rules
 * and limits. Mobiles are masked. Added by hand (batch 19).
 */
class AdminAdController extends Controller
{
    public const TABS = ['review', 'marked', 'live', 'over', 'rejected', 'all'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($search === '' ? 'review' : 'all');
        $category = is_string($request->query('category')) && preg_match('/^[0-9a-f\-]{36}$/', $request->query('category')) === 1 ? AdCategory::query()->find($request->query('category')) : null;
        $found = fn () => Ad::query()->sent()->search($search)->when($category !== null, fn ($q) => $q->whereIn('ad_category_id', [$category->getKey(), ...$category->children()->pluck('id')]));

        return view('classifieds::admin.index', [
            'ads' => $this->of($found(), $tab)->with(['category.parent', 'user', 'business', 'photos'])->withExists(['photos as is_repeated' => fn ($q) => $q->whereExists(
                fn ($m) => $m->selectRaw('1')->from('ad_photo_matches')->whereColumn('ad_photo_matches.ad_photo_id', 'ad_photos.id')->orWhereColumn('ad_photo_matches.earlier_photo_id', 'ad_photos.id'))])
                // Who waits longest comes first.
                ->orderBy('submitted_at', $tab === 'review' || $tab === 'marked' ? 'asc' : 'desc')->orderBy('id')->paginate((int) AdSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'search' => $search, 'category' => $category,
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of(Ad::query()->sent(), $t)->count()])->all(),
            'categories' => AdCategory::treeOptions(),
        ]);
    }

    public function show(string $ad): View
    {
        $row = Ad::query()->sent()->with(['category.parent', 'user', 'business', 'brand', 'brandModel'])->findOrFail($ad);

        return view('classifieds::admin.show', [
            'ad' => $row, 'photos' => $row->photos()->get(), 'elsewhere' => AdPhotos::others($row),
            'others' => Ad::query()->sent()->where('user_id', $row->user_id)->whereKeyNot($row->getKey())->orderByDesc('submitted_at')->limit(10)->get(),
            'kind' => AdTree::kind($row->category),
        ]);
    }

    public function photo(string $ad, string $photo, string $size): FileResponse
    {
        return AdPhotos::showSent($ad, $photo, $size);
    }

    public function takeDown(AdTakeDownRequest $request, string $ad): RedirectResponse
    {
        try {
            $row = Ads::takeDown($ad, (string) $request->validated('reason'), (string) $request->user('admin')->getKey());
        } catch (AdException $e) {
            return redirect()->route('admin.ads.show', $ad)->with('error', $e->userMessage());
        }

        return redirect()->route('admin.ads.show', $row)->with('success', __('classifieds.done.taken_down', ['number' => $row->number]));
    }

    public function settings(): View
    {
        return view('classifieds::admin.settings', ['settings' => AdSettings::all(), 'defaults' => AdSettings::defaults()]);
    }

    public function saveSettings(AdSettingsRequest $request): RedirectResponse
    {
        AdSettings::save($request->values());

        return redirect()->route('admin.ads.settings')->with('success', __('classifieds.done.settings'));
    }

    /** @param Builder<Ad> $ads @return Builder<Ad> */
    private function of(Builder $ads, string $tab): Builder
    {
        return match ($tab) {
            'review' => $ads->whereIn('state', [Ad::REVIEW, Ad::FIX]),
            'marked' => $ads->whereIn('state', [Ad::REVIEW, Ad::LIVE])->where(fn ($q) => $q->whereNotNull('check_word')->orWhere(fn ($w) => $w->repeated())),
            'live' => $ads->where('state', Ad::LIVE),
            'over' => $ads->whereIn('state', [Ad::SOLD, Ad::CLOSED, Ad::EXPIRED]),
            'rejected' => $ads->where('state', Ad::REJECTED),
            default => $ads,
        };
    }
}
