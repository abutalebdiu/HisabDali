<?php

namespace App\Modules\ClubGifts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ClubGifts\Support\GiftReport;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubPeople\Controllers\ClubPages;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M51.02 What was given, by month, kind, project, account or giver, and the paper of one giver for a year. Added by hand (batch 31). */
class ClubGiftReportController extends Controller
{
    use ClubPages;

    public function index(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $by = in_array($request->query('by'), GiftReport::BY, true) ? (string) $request->query('by') : GiftReport::BY[0];
        $sheet = GiftReport::sheet(GiftReport::table(self::business(), $period->from->toDateString(), $period->to->toDateString(), $by), $by);

        return GiftReport::export($request, $sheet, $period, GiftReport::REPORT) ?? view('club_gifts::reports.index', ['entry' => ReportRegistry::find(GiftReport::REPORT), 'period' => $period, 'by' => $by] + $sheet);
    }

    public function donors(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $donors = GiftReport::donors(self::business(), $period->from->toDateString(), $period->to->toDateString());
        $sheet = GiftReport::donorSheet($donors);

        return GiftReport::export($request, $sheet, $period, GiftReport::DONORS) ?? view('club_gifts::reports.donors', ['entry' => ReportRegistry::find(GiftReport::DONORS), 'period' => $period, 'donors' => $donors] + $sheet);
    }

    /** Money and goods from abroad, for the yearly accounts to the NGO Affairs Bureau. */
    public function foreign(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $sheet = GiftReport::foreignSheet(self::business(), $period->from->toDateString(), $period->to->toDateString());

        return GiftReport::export($request, $sheet, $period, GiftReport::FOREIGN) ?? view('club_gifts::reports.foreign', ['entry' => ReportRegistry::find(GiftReport::FOREIGN), 'period' => $period] + $sheet);
    }

    /** Everything one person gave in a calendar year, for that person. */
    public function statement(Request $request, Party $party): View
    {
        $business = self::business();
        $years = GiftReport::years();
        $year = (int) $request->query('year');
        $year = isset($years[$year]) ? $year : (int) array_key_first($years);
        $layout = PrintLayout::for($business, 'invoice', paper: 'a4');
        $rows = GiftReport::statement($business, $party, $year.'-01-01', min($year.'-12-31', ClubSettings::today()), $layout['language']);
        // Not for a person who never gave: the page would say that somebody is not on the list.
        abort_if($rows === [] && ! Gifts::rows($business)->whereHas('voucher', fn ($q) => $q->where('party_id', $party->getKey()))->exists(), 404);

        return view('club_gifts::reports.statement', ['layout' => $layout, 'lang' => $layout['language'], 'title' => __('club_gifts.statement.title', ['year' => PrintLayout::num($layout, (string) $year)], $layout['language']), 'docNumber' => '', 'docDate' => now('Asia/Dhaka')->format('d/m/Y'),
            'party' => $party, 'rows' => $rows, 'year' => $year, 'years' => $years]);
    }
}
