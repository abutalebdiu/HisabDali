<?php

namespace App\Modules\Classifieds\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\AdBoosts\Support\AdBoosts;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Requests\AdDraftRequest;
use App\Modules\Classifieds\Requests\AdStartRequest;
use App\Modules\Classifieds\Support\AdCheck;
use App\Modules\Classifieds\Support\AdException;
use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdTree;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * M80.02, M80.03 "বিজ্ঞাপন দিন" (/ads/post): the first words, then one page
 * with everything the category asks for, a look at it, and sending. Every
 * button is a plain form button, so it works without javascript. An ad is
 * found only among the signed-in person's own (Ads::mine). Added by hand
 * (batch 19).
 */
class PostAdController extends Controller
{
    /** A visitor is told to log in first and comes back here; "mobile.proved" on the route asks for the code. */
    public function create(Request $request): View|RedirectResponse|Response
    {
        $user = $request->user();

        if ($user === null) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('login')->with('status', __('classifieds.post.login_first'));
        }

        if (($why = Ads::whyNot($user)) !== null) {
            return response()->view('classifieds::site.stopped', ['why' => $why], 200);
        }

        return $this->own(view('classifieds::site.start', [
            'options' => AdTree::options(),
            'selected' => AdTree::pick($request->query('category'))?->getKey(),
            // Batch 36 (M59.04): a page of the farm may bring a title to begin with; the person reads and sends it.
            'title' => is_string($request->query('title')) ? mb_substr(trim($request->query('title')), 0, 70) : null,
            'drafts' => Ad::query()->where('user_id', $user->getKey())->where('state', Ad::DRAFT)->with(['category', 'photos'])->orderByDesc('touched_at')->limit((int) AdSettings::get('max_drafts'))->get(),
        ]));
    }

    public function store(AdStartRequest $request): RedirectResponse
    {
        try {
            $ad = Ads::start($this->person($request), (string) $request->validated('title'), AdTree::pick($request->validated('category')));
        } catch (AdException $e) {
            return redirect()->route('ads.create')->withInput()->withErrors([$e->field === 'ad' ? 'title' : $e->field => $e->userMessage()]);
        }

        return redirect()->route('ads.edit', $ad);
    }

    public function edit(Request $request, string $ad): Response|RedirectResponse
    {
        $row = Ads::mine($this->person($request), $ad);

        if (! $row->isDraft()) {
            return redirect()->route('account.ads')->withErrors(['ad' => __('classifieds.errors.not_draft')]);
        }

        $category = $row->category;

        return $this->own(view('classifieds::site.edit', [
            'ad' => $row,
            'category' => $category,
            'options' => AdTree::options(),
            'suggested' => $category === null ? AdTree::suggest((string) $row->title) : [],
            'conditions' => $category === null ? [] : AdTree::conditions($category),
            'priceTypes' => $category === null ? [] : AdTree::priceTypes($category),
            'fields' => $category === null ? collect() : AdTree::fields($category),
            'brands' => $category === null ? collect() : AdTree::brands($category, $row->ad_brand_id, $row->ad_model_id),
            'minPhotos' => $category === null ? 1 : AdTree::minPhotos($category),
            'photos' => $row->photos()->get(),
            'businesses' => AdCheck::businesses($request->user()),
            'waiting' => $row->contact_mode === 'phone_chat' && ! $row->contactProved($request->user()) && $row->contact_mobile !== null && Otp::waiting('ad_contact', $row->contact_mobile),
        ]));
    }

    public function save(AdDraftRequest $request, string $ad): RedirectResponse
    {
        $row = $request->ad();
        $problems = $request->takePhotos();
        $to = fn (string $part) => redirect()->to(route('ads.edit', $row).'#'.$part);

        try {
            $row = Ads::save($row, $request->columns());

            if (($act = $request->photoAct()) !== null) {
                $act[0] === 'remove' ? AdPhotos::remove($row, $act[1]) : AdPhotos::move($row, $act[1], $act[0]);
            }
        } catch (AdException $e) {
            return redirect()->route('account.ads')->withErrors(['ad' => $e->userMessage()]);
        }

        if ($problems !== []) {
            return $to('photos')->withErrors(['photos' => $problems]);
        }

        return match (true) {
            $request->act() === 'look' => redirect()->route('ads.look', $row),
            $request->act() === 'category' => $to('details'),
            $request->photoAct() !== null || $request->act() === 'upload' => $to('photos')->with('status', __('classifieds.done.photos')),
            $request->act() === 'code' => $this->sendCode($request, $row, $to('contact')),
            $request->act() === 'code_check' => $this->checkCode($request, $row, $to('contact')),
            default => $to('top')->with('status', __('classifieds.done.saved')),
        };
    }

    /** As buyers will see it, with the rules and the button that sends it. */
    public function look(Request $request, string $ad): Response|RedirectResponse
    {
        $user = $this->person($request);
        $row = Ads::mine($user, $ad);

        if (! $row->isDraft()) {
            return redirect()->route('account.ads')->withErrors(['ad' => __('classifieds.errors.not_draft')]);
        }

        if (($problems = AdCheck::problems($row, $user)) !== []) {
            return redirect()->route('ads.edit', $row)->withErrors($problems);
        }

        $group = AdTree::group($row->category);
        // One that was sent before and is only changed keeps its place; so does one with a place that was paid for (M80.10).
        $kept = ($row->counted_group === $group && $row->counted_at !== null && $row->counted_at->gt(now()->subDays((int) AdSettings::get('limit_days'))) && AdPackages::keeps($row)) || AdBoosts::hasExtra($row);
        // M80.12: a place of the package of its business comes before a free one.
        $packed = $kept ? null : AdPackages::room($row);

        return $this->own(view('classifieds::site.look', ['ad' => $row, 'photos' => $row->photos()->get(), 'group' => $group, 'left' => $kept || $packed !== null ? null : Ads::left($user, $group, $row), 'packed' => $packed]));
    }

    public function send(Request $request, string $ad): RedirectResponse
    {
        $user = $this->person($request);
        $row = Ads::mine($user, $ad);

        if (! $request->boolean('rules')) {
            return redirect()->route('ads.look', $row)->withErrors(['rules' => __('classifieds.errors.rules')]);
        }

        try {
            $row = Ads::send($row, $user);
        } catch (AdException $e) {
            // Sent twice by a double press: it is in already, and nothing is wrong.
            if ($e->reason === 'not_draft' && in_array($row->refresh()->state, [Ad::REVIEW, Ad::LIVE], true)) {
                return redirect()->route('account.ads')->with('status', __('classifieds.done.'.($row->isLive() ? 'sent_live' : 'sent'), ['number' => $row->number]));
            }

            return redirect()->route($e->reason === 'limit' ? 'ads.look' : 'account.ads', $e->reason === 'limit' ? [$row] : [])->withErrors(['ad' => $e->userMessage()]);
        }

        // One of a known person may be live already (M80.07).
        return redirect()->route('account.ads')->with('status', __('classifieds.done.'.($row->isLive() ? 'sent_live' : 'sent'), ['number' => $row->number]));
    }

    /** One picture: the poster's own, or of a live ad (AdPhotos::show). */
    public function photo(Request $request, string $photo, string $size): FileResponse
    {
        return AdPhotos::show($photo, $size, $request->user() === null ? null : (string) $request->user()->getKey());
    }

    public function rules(): View
    {
        return view('classifieds::site.rules');
    }

    // -------------------------------------------------------------- inside

    private function sendCode(AdDraftRequest $request, Ad $ad, RedirectResponse $to): RedirectResponse
    {
        if ($ad->contact_mobile === null || $ad->contactProved($request->user())) {
            return $to;
        }

        $problem = Otp::send('ad_contact', $ad->contact_mobile, $request->ip());

        return $problem === null ? $to->with('status', __('classifieds.done.code_sent')) : $to->withErrors(['code' => $problem]);
    }

    private function checkCode(AdDraftRequest $request, Ad $ad, RedirectResponse $to): RedirectResponse
    {
        if ($ad->contact_mobile === null || $ad->contactProved($request->user())) {
            return $to;
        }

        $problem = Otp::verify('ad_contact', $ad->contact_mobile, (string) BanglaInput::number((string) $request->validated('code')));

        if ($problem !== null) {
            return $to->withErrors(['code' => $problem]);
        }

        Ads::prove($ad, $ad->contact_mobile);

        return $to->with('status', __('classifieds.done.proved'));
    }

    private function person(Request $request): User
    {
        /** @var User $user the "auth" middleware saw to it */
        $user = $request->user();

        return $user;
    }

    /** A draft is not left behind in the browser for the next one at the same phone. */
    private function own(View $view): Response
    {
        return response($view)->header('Cache-Control', 'no-store, private');
    }
}
