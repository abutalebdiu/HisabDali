<?php

namespace App\Modules\FamilySummary\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Controllers\FamilyPages;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\FamilySummary\Support\MonthSummary;
use App\Modules\FamilySummary\Support\MonthWords;
use App\Modules\FamilySummary\Support\SummaryNews;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M53.05 The month of the family on one page (/panel/family_summary), each reader his own part; a word of the head to all. By hand: nothing of it has a table with a form of its own. Added by hand (batch 33). */
class FamilySummaryController extends Controller
{
    use FamilyPages;

    public function index(Request $request): View
    {
        $rights = self::rights();

        return view('family_summary::index', ['s' => MonthSummary::of(self::business(), $rights, self::month($request)), 'head' => Access::allows('home.family.member.manage'), 'news' => Family::setting(self::business(), SummaryNews::SETTING, true)]);
    }

    public function paper(Request $request): Response
    {
        return MonthSummary::file(self::business(), $request->user(), self::rights(), self::month($request), 'pdf');
    }

    public function export(Request $request): Response
    {
        return MonthSummary::file(self::business(), $request->user(), self::rights(), self::month($request), 'xlsx');
    }

    /** The word of the head (route: only who arranges the family). */
    public function word(Request $request): RedirectResponse
    {
        $request->merge(['words' => BanglaInput::text($request->input('words'))]);
        $data = $request->validate(['words' => ['nullable', ...FieldRules::longText(500)]], attributes: ['words' => (string) __('family_summary.word')]);
        MonthWords::save(self::business(), $month = self::month($request), $data['words'] ?? null, (string) $request->user()->getKey());

        return redirect()->route('panel.family_summary.index', ['month' => $month])->with('success', __('family_summary.done.word'));
    }

    public function setting(Request $request): RedirectResponse
    {
        Family::saveSetting(self::business(), SummaryNews::SETTING, $request->boolean('summary_news'));

        return redirect()->route('panel.family_summary.index')->with('success', __('family_summary.done.setting'));
    }

    /** The month of the address (or of the form), never after this one. */
    private static function month(Request $request): string
    {
        $said = is_string($request->input('month')) ? $request->input('month') : '';
        $now = substr(Family::today(), 0, 7);

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $said) === 1 && $said <= $now ? $said : $now;
    }

    private static function rights(): FamilyRights
    {
        $rights = FamilyRights::mine();
        abort_if($rights->sees === FamilyRights::NONE, 403);

        return $rights;
    }
}
