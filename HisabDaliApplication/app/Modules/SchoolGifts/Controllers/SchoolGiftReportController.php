<?php

namespace App\Modules\SchoolGifts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SchoolGifts\Support\GiftList;
use App\Modules\SchoolGifts\Support\GiftReport;
use App\Modules\SchoolGifts\Support\Gifts;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M73.05 What was given, by month, kind, fund, account or giver, and the paper of one giver for a year. Added by hand (batch 43). */
class SchoolGiftReportController extends Controller
{
    use GiftPages;

    public function index(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $by = in_array($request->query('by'), GiftReport::BY, true) ? (string) $request->query('by') : GiftReport::BY[0];
        $sheet = GiftReport::sheet(GiftReport::table(self::business(), $period->from->toDateString(), $period->to->toDateString(), $by), $by);

        return GiftReport::export($request, $sheet, $period, GiftReport::REPORT) ?? view('school_gifts::reports.index', ['entry' => ReportRegistry::find(GiftReport::REPORT), 'period' => $period, 'by' => $by] + $sheet);
    }

    public function donors(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $donors = GiftReport::donors(self::business(), $period->from->toDateString(), $period->to->toDateString());
        $sheet = GiftReport::donorSheet($donors);

        return GiftReport::export($request, $sheet, $period, GiftReport::DONORS) ?? view('school_gifts::reports.donors', ['entry' => ReportRegistry::find(GiftReport::DONORS), 'period' => $period, 'donors' => $donors] + $sheet);
    }

    /** Everything one person gave in a calendar year, for that person. */
    public function statement(Request $request, Party $party): View
    {
        $business = self::business();
        // Not for a person who never gave: the page would say that somebody is not on the list.
        abort_unless(Gifts::rows($business)->whereHas('voucher', fn ($q) => $q->where('party_id', $party->getKey()))->exists(), 404);
        $years = GiftReport::years();
        $year = isset($years[(int) $request->query('year')]) ? (int) $request->query('year') : (int) array_key_first($years);
        $layout = PrintLayout::for($business, 'invoice', paper: 'a4');
        $lang = $layout['language'];

        return view('school_gifts::reports.statement', ['layout' => $layout, 'lang' => $lang, 'title' => __('school_gifts.statement.title', ['year' => PrintLayout::num($layout, (string) $year)], $lang), 'docNumber' => '', 'docDate' => now('Asia/Dhaka')->format('d/m/Y'),
            'party' => $party, 'rows' => GiftReport::statement($business, $party, $year.'-01-01', min($year.'-12-31', GiftList::today()), $lang), 'year' => $year, 'years' => $years]);
    }
}
