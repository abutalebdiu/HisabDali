<?php

namespace App\Modules\Classifieds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdException;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M80.02 "আমার বিজ্ঞাপন" (/account/ads): the person's own drafts and ads with their state; change, close, delete a draft. Sold, renewing and figures come with M80.09. Added by hand (batch 19). */
class MyAdController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->user() === null) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('login')->with('status', __('account.notice.login_first'));
        }

        $ads = Ad::query()->where('user_id', $request->user()->getKey())->with(['category', 'photos', 'business'])
            ->orderByRaw("case when state = 'draft' then 0 when state in ('fix', 'review', 'live') then 1 else 2 end")->orderByDesc('touched_at')->orderBy('id')
            ->paginate((int) AdSettings::get('mine_per_page'));

        return response()->view('classifieds::site.mine', ['ads' => $ads])->header('Cache-Control', 'no-store, private');
    }

    /** One that was sent, as it was sent. */
    public function show(Request $request, string $ad): Response|RedirectResponse
    {
        $row = Ads::mine($request->user(), $ad);

        if ($row->isDraft()) {
            return redirect()->route('ads.edit', $row);
        }

        return response()->view('classifieds::site.sent', ['ad' => $row, 'photos' => $row->photos()->get()])->header('Cache-Control', 'no-store, private');
    }

    public function change(Request $request, string $ad): RedirectResponse
    {
        return $this->act($request, $ad, function (Ad $row) {
            Ads::change($row);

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

    private function act(Request $request, string $id, Closure $do): RedirectResponse
    {
        $row = Ads::mine($request->user(), $id);

        try {
            return $do($row);
        } catch (AdException $e) {
            return redirect()->route('account.ads')->withErrors(['ad' => $e->userMessage()]);
        }
    }
}
