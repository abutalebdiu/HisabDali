<?php

namespace App\Modules\Home\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Support\AiUsage;
use App\Modules\Home\Support\Home;
use App\Modules\Home\Support\HomeAi;
use App\Modules\Privacy\Support\Consents;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M52 What is kept hidden in the book of a home, and whether AI may read it. By hand: one switch, no table. Added by hand (batch 32). */
class HomePrivacyController extends Controller
{
    public function edit(Request $request): View
    {
        $business = CurrentBusiness::get();
        abort_unless(Home::isPrivate($business), 404);

        return view('home::privacy', ['state' => HomeAi::state($business), 'moduleOn' => AiUsage::moduleOn($business), 'consent' => Consents::allowsAi($request->user()), 'family' => Home::isFamily($business), 'type' => (string) $business->type]);
    }

    public function update(Request $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        abort_unless(Home::isPrivate($business), 404);
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        HomeAi::set($business, (bool) $on, $request->user());

        return redirect()->route('panel.home_privacy.edit')->with('success', __('home.done.'.($on ? 'ai_on' : 'ai_off')));
    }
}
