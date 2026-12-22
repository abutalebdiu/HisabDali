<?php

namespace App\Modules\AdReview\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AdReview\Models\AdDecision;
use App\Modules\AdReview\Models\AdRejectReason;
use App\Modules\AdReview\Models\AdReport;
use App\Modules\AdReview\Requests\AdLiftRequest;
use App\Modules\AdReview\Requests\AdPersonRequest;
use App\Modules\AdReview\Support\AdReports;
use App\Modules\AdReview\Support\AdReviewException;
use App\Modules\AdReview\Support\AdReviews;
use App\Modules\AdReview\Support\AdSanctions;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M80.08 People of the ads (/admin/ad_people): who is hidden, shut out or stands last, finding a person, and hiding, shutting out and lifting by hand. Numbers are masked. Added by hand (batch 20). */
class AdPeopleController extends Controller
{
    public const TABS = ['running', 'over'];

    public function index(Request $request): View
    {
        $search = mb_substr(trim((string) BanglaInput::text((string) $request->query('q', ''))), 0, 100);
        $tab = $request->query('status') === 'over' ? 'over' : 'running';
        $per = (int) AdSettings::get('per_page');

        return view('ad_review::admin.people', [
            'search' => $search, 'tab' => $tab,
            'people' => mb_strlen($search) < 2 ? null : $this->found($search)->orderBy('name')->orderBy('id')->paginate($per)->withQueryString(),
            'sanctions' => $this->of($tab)->with(['user', 'ad'])->orderByDesc('from_at')->orderBy('id')->paginate($per)->withQueryString(),
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all(),
        ]);
    }

    public function show(Request $request, string $user): View
    {
        $person = User::query()->findOrFail($user);
        $id = (string) $person->getKey();

        return view('ad_review::admin.person', [
            'person' => $person, 'known' => AdReviews::isKnown($person), 'step' => AdSanctions::nextStep($id), 'own' => $id === (string) $request->user('admin')->getKey(),
            'ads' => Ad::query()->sent()->where('user_id', $id)->orderByDesc('submitted_at')->limit(30)->get(),
            'sanctions' => AdSanction::query()->where('user_id', $id)->with('ad')->orderByDesc('from_at')->limit(50)->get(),
            'decisions' => AdDecision::query()->where('user_id', $id)->where('what', '!=', AdDecision::LIVE)->with('ad')->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get(),
            'about' => AdReport::query()->where('poster_id', $id)->count(), 'told' => AdReports::records([$id])[$id] ?? ['told' => 0, 'wrong' => 0], 'names' => AdRejectReason::names(),
        ]);
    }

    public function give(AdPersonRequest $request, string $user): RedirectResponse
    {
        $person = User::query()->findOrFail($user);
        $to = redirect()->route('admin.ad_people.show', $person);

        try {
            AdSanctions::give((string) $person->getKey(), (string) $request->validated('kind'), $request->until(), (string) $request->validated('why'), null, (string) $request->user('admin')->getKey());
        } catch (AdReviewException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('ad_review.done.'.$request->validated('kind'), ['name' => $person->name]));
    }

    public function lift(AdLiftRequest $request, string $sanction): RedirectResponse
    {
        $row = AdSanction::query()->findOrFail($sanction);
        $to = redirect()->route('admin.ad_people.show', $row->user_id);

        try {
            AdSanctions::lift((string) $row->getKey(), (string) $request->validated('lift_reason'), (string) $request->user('admin')->getKey());
        } catch (AdReviewException $e) {
            return $to->with('error', $e->userMessage());
        }

        return $to->with('success', __('ad_review.done.lifted'));
    }

    // -------------------------------------------------------------- inside

    /** @return Builder<AdSanction> */
    private function of(string $tab): Builder
    {
        return $tab === 'running' ? AdSanction::query()->running() : AdSanction::query()->where(fn ($q) => $q->whereNotNull('lifted_at')->orWhere('until_at', '<=', now()));
    }

    /** By name, the whole mobile number or the number of an ad; only people who have to do with ads. @return Builder<User> */
    private function found(string $search): Builder
    {
        $mobile = Mobile::normalize($search);
        $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';

        return User::query()->where(fn ($q) => $q->whereExists(fn ($a) => $a->selectRaw('1')->from('ads')->whereColumn('ads.user_id', 'users.id')->where('ads.state', '!=', Ad::DRAFT))
            ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('ad_sanctions')->whereColumn('ad_sanctions.user_id', 'users.id')))
            ->where(fn ($q) => $mobile !== null ? $q->where('mobile', $mobile) : $q->whereRaw('lower(name) like ?', [$like])
                ->orWhereExists(fn ($a) => $a->selectRaw('1')->from('ads')->whereColumn('ads.user_id', 'users.id')->where('ads.state', '!=', Ad::DRAFT)->whereRaw('lower(ads.number) = ?', [mb_strtolower((string) BanglaInput::digits($search))])));
    }
}
