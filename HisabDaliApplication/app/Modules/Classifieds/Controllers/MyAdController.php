<?php

namespace App\Modules\Classifieds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdBoosts\Requests\AdSoldRequest;
use App\Modules\AdBoosts\Support\AdBoostException;
use App\Modules\AdBoosts\Support\AdBoosts;
use App\Modules\AdBoosts\Support\AdIncome;
use App\Modules\AdBoosts\Support\AdLife;
use App\Modules\AdRatings\Support\AdRatingAsks;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdException;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdStats;
use App\Modules\Ledger\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * M80.02, M80.09 "আমার বিজ্ঞাপন" (/account/ads): the person's own drafts and
 * ads by their state, with their figures and days left; change, close, delete
 * a draft (Ads), sold, renew, give again (AdLife), and the money of a sale in
 * the person's own book (AdIncome). Added by hand (batch 19, 20).
 */
class MyAdController extends Controller
{
    public const TABS = ['all' => Ad::STATES, 'draft' => [Ad::DRAFT], 'checking' => [Ad::REVIEW, Ad::FIX], 'live' => [Ad::LIVE], 'over' => [Ad::SOLD, Ad::CLOSED, Ad::EXPIRED], 'rejected' => [Ad::REJECTED]];

    /** Days shown one by one on the page of an ad. */
    private const DAYS = 30;

    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->user() === null) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('login')->with('status', __('account.notice.login_first'));
        }

        $tab = is_string($request->query('show')) && isset(self::TABS[$request->query('show')]) ? $request->query('show') : 'all';
        $mine = fn (): Builder => Ad::query()->where('user_id', $request->user()->getKey());
        $states = $mine()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $ads = $mine()->whereIn('state', self::TABS[$tab])->with(['category', 'photos', 'business'])
            ->orderByRaw("case when state = 'draft' then 0 when state in ('fix', 'review', 'live') then 1 else 2 end")->orderByDesc('touched_at')->orderBy('id')
            ->paginate((int) AdSettings::get('mine_per_page'))->withQueryString();

        return $this->own('classifieds::site.mine', [
            'ads' => $ads, 'tab' => $tab, 'counts' => array_map(fn (array $of) => (int) collect($of)->sum(fn (string $s) => $states[$s] ?? 0), self::TABS),
            'figures' => AdStats::sums($ads->getCollection()->map(fn (Ad $ad) => (string) $ad->getKey())->all()),
        ]);
    }

    /** One that was sent, as it was sent, with its figures day by day and what can be done with it. */
    public function show(Request $request, string $ad): Response|RedirectResponse
    {
        $row = Ads::mine($request->user(), $ad);

        if ($row->isDraft()) {
            return redirect()->route('ads.edit', $row);
        }

        return $this->own('classifieds::site.sent', [
            'ad' => $row, 'photos' => $row->photos()->get(), 'sums' => AdStats::sums([(string) $row->getKey()])[(string) $row->getKey()], 'days' => AdStats::days($row, self::DAYS), 'span' => self::DAYS,
            'marks' => AdBoosts::marks($row), 'voucher' => AdIncome::voucher($row), 'books' => AdIncome::choices($request->user(), $row),
        ]);
    }

    public function change(Request $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, function (Ad $row) {
            $row->state === Ad::SOLD ? AdLife::take($row) : Ads::change($row);

            return redirect()->route('ads.edit', $row)->with('status', __('classifieds.done.changing'));
        });
    }

    public function close(Request $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, function (Ad $row) {
            Ads::close($row);

            return redirect()->route('account.ads')->with('status', __('classifieds.done.closed'));
        });
    }

    public function destroy(Request $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, function (Ad $row) {
            Ads::delete($row);

            return redirect()->route('account.ads')->with('status', __('classifieds.done.deleted'));
        });
    }

    public function sold(AdSoldRequest $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, function (Ad $row) use ($request) {
            // M80.15 (batch 24): to whom, out of the talks about this ad; that person is asked how it was.
            $buyer = AdRatingAsks::pick($row, $request->validated('buyer_chat'));
            $row = AdLife::sold($row, $request->paisa());
            $buyer === null || AdRatingAsks::ask($row, $buyer);

            return redirect()->route('account.ads.show', $row)->with('status', __('ad_boosts.done.sold'));
        });
    }

    public function renew(Request $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, function (Ad $row) {
            AdLife::renew($row);

            return redirect()->route('account.ads.show', $row)->with('status', __('ad_boosts.done.renewed'));
        });
    }

    /** One press: sent again as it is; what is missing by now leaves it as a draft, with a word about it. */
    public function again(Request $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, function (Ad $row) use ($request) {
            $why = AdLife::again($row, $request->user());

            return $why === null ? redirect()->route('account.ads')->with('status', __('ad_boosts.done.again'))
                : redirect()->route('ads.look', $row)->withErrors(['ad' => __('ad_boosts.done.again_draft', ['why' => $why])]);
        });
    }

    public function income(Request $request, string $ad): RedirectResponse
    {
        $row = Ads::mine($request->user(), $ad);
        $to = redirect()->route('account.ads.show', $row);

        try {
            $voucher = AdIncome::write($request->user(), $row, is_string($request->input('income')) ? $request->input('income') : '');
        } catch (AdBoostException $e) {
            return $to->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('status', __('ad_boosts.done.income', ['amount' => Money::show((int) $voucher->total_paisa), 'number' => $voucher->number]));
    }

    private function act(Request $request, string $id, Closure $do): RedirectResponse
    {
        $row = Ads::mine($request->user(), $id);

        try {
            return $do($row);
        } catch (AdException|AdBoostException $e) {
            return redirect()->route('account.ads')->withErrors(['ad' => $e->userMessage()]);
        }
    }

    /** @param array<string, mixed> $data */
    private function own(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
