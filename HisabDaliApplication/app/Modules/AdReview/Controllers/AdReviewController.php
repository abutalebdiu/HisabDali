<?php

namespace App\Modules\AdReview\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdReview\Models\AdDecision;
use App\Modules\AdReview\Models\AdRejectReason;
use App\Modules\AdReview\Models\AdReport;
use App\Modules\AdReview\Requests\AdRefuseRequest;
use App\Modules\AdReview\Requests\AdTakeDownRequest;
use App\Modules\AdReview\Support\AdReviewException;
use App\Modules\AdReview\Support\AdReviews;
use App\Modules\AdReview\Support\AdSanctions;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdMarket;
use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdTree;
use App\Support\Access\Access;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M80.07 The queue of personal ads (/admin/ads) and one ad with everything
 * needed to decide on it: approve, send back, refuse, take down. After a
 * decision the next one that waits comes up. Never a draft; mobiles are
 * masked. Took the place of the first look of batch 19. Added by hand (batch 20).
 */
class AdReviewController extends Controller
{
    public const TABS = ['review', 'marked', 'fix', 'machine', 'held', 'live', 'over', 'rejected', 'all'];

    /** Tabs where who waits longest comes first. */
    private const WAITING = ['review', 'marked', 'machine', 'held'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($search === '' ? 'review' : 'all');
        $category = is_string($request->query('category')) && preg_match('/^[0-9a-f\-]{36}$/', $request->query('category')) === 1 ? AdCategory::query()->find($request->query('category')) : null;
        $found = Ad::query()->sent()->search($search)->when($category !== null, fn ($q) => $q->whereIn('ad_category_id', [$category->getKey(), ...$category->children()->pluck('id')]));

        return view('ad_review::admin.index', [
            'ads' => $this->of($found, $tab)->with(['category.parent', 'user', 'business', 'photos'])->withExists(['photos as is_repeated' => fn ($q) => $q->whereExists(
                fn ($m) => $m->selectRaw('1')->from('ad_photo_matches')->whereColumn('ad_photo_matches.ad_photo_id', 'ad_photos.id')->orWhereColumn('ad_photo_matches.earlier_photo_id', 'ad_photos.id'))])
                ->orderBy('submitted_at', in_array($tab, self::WAITING, true) ? 'asc' : 'desc')->orderBy('id')->paginate((int) AdSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'search' => $search, 'category' => $category,
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of(Ad::query()->sent(), $t)->count()])->all(),
            'late' => Ad::query()->where('state', Ad::REVIEW)->where('submitted_at', '<', now()->subHours((int) AdSettings::get('review_hours')))->count(),
            'categories' => AdCategory::treeOptions(),
        ]);
    }

    public function show(Request $request, string $ad): View
    {
        $row = Ad::query()->sent()->with(['category.parent', 'user', 'business', 'brand', 'brandModel'])->findOrFail($ad);
        $userId = (string) $row->user_id;
        $step = AdSanctions::nextStep($userId);

        return view('ad_review::admin.show', [
            'ad' => $row, 'photos' => $row->photos()->get(), 'elsewhere' => AdPhotos::others($row), 'kind' => AdTree::kind($row->category), 'range' => AdMarket::of($row),
            'others' => Ad::query()->sent()->where('user_id', $userId)->whereKeyNot($row->getKey())->orderByDesc('submitted_at')->limit(10)->get(),
            'decisions' => AdDecision::query()->where('ad_id', $row->getKey())->with('admin')->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get(),
            'before' => AdDecision::query()->where('user_id', $userId)->where('ad_id', '!=', $row->getKey())->where('what', '!=', AdDecision::LIVE)->with('ad')->orderByDesc('created_at')->orderByDesc('id')->limit(10)->get(),
            'approved' => AdDecision::query()->where('user_id', $userId)->where('what', AdDecision::LIVE)->distinct()->count('ad_id'),
            'sanctions' => AdSanction::query()->where('user_id', $userId)->orderByDesc('from_at')->limit(10)->get(),
            'reports' => AdReport::query()->open()->where('ad_id', $row->getKey())->orderBy('created_at')->get(),
            'toLook' => $row->state === Ad::LIVE && AdDecision::query()->toLook()->where('ad_id', $row->getKey())->exists(),
            'names' => AdRejectReason::names(), 'ladder' => AdRejectReason::query()->active()->where('starts_ladder', true)->get(),
            'step' => $step, 'mayStep' => ! AdSanctions::isHard($step) || Access::allows('admin.ad.sanction'),
            'own' => $userId === (string) $request->user('admin')->getKey(),
        ]);
    }

    public function approve(Request $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, fn (string $admin) => AdReviews::approve($ad, $admin, (string) $request->input('seen')), 'approved');
    }

    public function sendBack(AdRefuseRequest $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, fn (string $admin) => AdReviews::refuse($ad, AdRejectReason::FIX, $request->key(), $request->words(), $admin, (string) $request->input('seen')), 'sent_back');
    }

    public function refuse(AdRefuseRequest $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, fn (string $admin) => AdReviews::refuse($ad, AdRejectReason::REJECT, $request->key(), $request->words(), $admin, (string) $request->input('seen'), $request->ladder()), 'refused');
    }

    public function takeDown(AdTakeDownRequest $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, fn (string $admin) => AdReviews::takeDown($ad, $request->key(), $request->words(), $admin, $request->ladder()), 'down', next: false);
    }

    /** What the machine let through is all right. */
    public function looked(Request $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, function (string $admin) use ($ad) {
            AdReviews::looked($ad, $admin);

            return Ad::query()->findOrFail($ad);
        }, 'looked', next: false);
    }

    // -------------------------------------------------------------- inside

    /** @param Closure(string): Ad $do @param string $done lang ad_review.done.* */
    private function act(Request $request, string $ad, Closure $do, string $done, bool $next = true): RedirectResponse
    {
        $admin = (string) $request->user('admin')->getKey();

        try {
            $row = $do($admin);
        } catch (AdReviewException $e) {
            $to = redirect()->route('admin.ads.show', $ad);

            // Something of the form is said beside it, the rest on top of the page.
            return $e->field === 'ad' ? $to->with('error', $e->userMessage()) : $to->withInput()->withErrors([($request instanceof AdRefuseRequest ? $request->field($e->field) : $e->field) => $e->userMessage()]);
        }

        $said = __('ad_review.done.'.$done, ['number' => $row->number]);
        $after = $next ? AdReviews::next($admin) : null;

        return match (true) {
            ! $next => redirect()->route('admin.ads.show', $row)->with('success', $said),
            $after === null => redirect()->route('admin.ads.index')->with('success', $said.' '.__('ad_review.done.none_left')),
            default => redirect()->route('admin.ads.show', $after)->with('success', $said.' '.__('ad_review.done.next')),
        };
    }

    /** @param Builder<Ad> $ads @return Builder<Ad> */
    private function of(Builder $ads, string $tab): Builder
    {
        return match ($tab) {
            'review' => $ads->where('state', Ad::REVIEW),
            'fix' => $ads->where('state', Ad::FIX),
            'marked' => $ads->whereIn('state', [Ad::REVIEW, Ad::LIVE])->where(fn ($q) => $q->whereNotNull('check_word')->orWhere(fn ($w) => $w->repeated())->orWhere(fn ($w) => $w->where('state', Ad::REVIEW)->whereRaw("ads.flags <> '[]'::jsonb"))),
            'machine' => $ads->where('state', Ad::LIVE)->whereExists(fn ($q) => $q->selectRaw('1')->from('ad_decisions')->whereColumn('ad_decisions.ad_id', 'ads.id')->where('ad_decisions.by_machine', true)->whereNull('ad_decisions.looked_at')),
            'held' => $ads->where('state', Ad::LIVE)->whereNotNull('held_at'),
            'live' => $ads->where('state', Ad::LIVE),
            'over' => $ads->whereIn('state', [Ad::SOLD, Ad::CLOSED, Ad::EXPIRED]),
            'rejected' => $ads->where('state', Ad::REJECTED),
            default => $ads,
        };
    }
}
