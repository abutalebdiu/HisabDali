<?php

namespace App\Modules\Help\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Help\Models\AppHelpArticle;
use App\Modules\Help\Models\Feedback;
use App\Modules\Help\Support\FeedbackError;
use App\Modules\Help\Support\Feedbacks;
use App\Modules\Help\Support\HelpCatalog;
use App\Modules\Help\Support\HelpSettings;
use App\Modules\Help\Support\Screens;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M01.07 Help in the web panel: the web twin of PG-A67 "সাহায্য ও মতামত"
 * and of the "?" article list (PG-W pages). Added by hand.
 *
 *  - index: search box, "এই পাতার সাহায্য" when opened from a page's "?"
 *    (?screen=PG-W13), every article grouped by module, the welcome tour
 *    steps as a list (the coach marks themselves run on the phone only,
 *    FR-M01.07-07), the helpline card (BR-M01.07-07), "মতামত পাঠান" and
 *    "আমার মতামত";
 *  - show: one article with its video button and "এই লেখা কি কাজে লেগেছে?";
 *  - vote: one vote per person and article, a later one replaces it (FR-12).
 *
 * Articles whose module is off for the open business are hidden (FR-05).
 * Every signed-in member may use these pages (no business permission, §7).
 */
class HelpController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = trim((string) $request->query('q', ''));
        $screen = is_string($request->query('screen')) && Screens::valid(strtoupper($request->query('screen'))) ? strtoupper($request->query('screen')) : null;

        $articles = HelpCatalog::articles($business, $search);

        return view('help::help.index', [
            'search' => $search,
            'screen' => $screen,
            'forScreen' => $screen ? HelpCatalog::forScreen($business, $screen) : collect(),
            'groups' => $articles->groupBy(fn (AppHelpArticle $a) => $a->module_key ?? '')->sortKeys(),
            'tour' => $search === '' ? HelpCatalog::tour($business, (string) HelpSettings::get('help.first_tour')) : collect(),
            'helpline' => HelpSettings::helpline(),
            'myOpen' => Feedback::query()->messages()->where('user_id', $request->user()->getKey())->count(),
        ]);
    }

    public function show(Request $request, AppHelpArticle $appHelpArticle): View
    {
        abort_unless($appHelpArticle->isPublished() && ! $appHelpArticle->isTourStep(), 404);
        abort_unless(HelpCatalog::moduleOn(CurrentBusiness::get(), $appHelpArticle->module_key), 404);

        $myVote = Feedback::query()->votes()->where('user_id', $request->user()->getKey())->where('help_article_id', $appHelpArticle->getKey())->first();

        return view('help::help.show', [
            'article' => $appHelpArticle,
            'myVote' => $myVote,
            'related' => HelpCatalog::forScreen(CurrentBusiness::get(), (string) $appHelpArticle->screen_key)->reject(fn ($a) => $a->is($appHelpArticle))->take(5),
            'screen' => is_string($request->query('screen')) && Screens::valid($request->query('screen')) ? $request->query('screen') : null,
        ]);
    }

    public function vote(Request $request, AppHelpArticle $appHelpArticle): RedirectResponse
    {
        $request->validate(['helpful' => ['required', 'boolean']]);

        try {
            Feedbacks::vote($request->user(), ['help_article_id' => $appHelpArticle->getKey(), 'helpful' => $request->boolean('helpful')]);
        } catch (FeedbackError $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('help.vote_thanks'));
    }
}
