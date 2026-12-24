<?php

namespace App\Modules\MosqueDonations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MosqueDonations\Support\DonationReport;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosqueDonations\Support\DonationSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M48.02 What was given, by month, kind, fund, account or giver, and the paper of one giver for a year. Added by hand (batch 30). */
class DonationReportController extends Controller
{
    use ForDonations;

    public function index(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $by = in_array($request->query('by'), DonationReport::BY, true) ? (string) $request->query('by') : DonationReport::BY[0];
        $sheet = DonationReport::sheet(DonationReport::table(self::business(), $period->from->toDateString(), $period->to->toDateString(), $by), $by);

        return DonationReport::export($request, $sheet, $period, DonationReport::REPORT) ?? view('mosque_donations::reports.index', ['entry' => ReportRegistry::find(DonationReport::REPORT), 'period' => $period, 'by' => $by] + $sheet);
    }

    public function donors(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $donors = DonationReport::donors(self::business(), $period->from->toDateString(), $period->to->toDateString());
        $sheet = DonationReport::donorSheet($donors);

        return DonationReport::export($request, $sheet, $period, DonationReport::DONORS) ?? view('mosque_donations::reports.donors', ['entry' => ReportRegistry::find(DonationReport::DONORS), 'period' => $period, 'donors' => $donors] + $sheet);
    }

    /** Everything one person gave in a calendar year, for that person. */
    public function statement(Request $request, Party $party): View
    {
        $business = self::business();
        $years = DonationReport::years();
        $year = (int) $request->query('year');
        $year = isset($years[$year]) ? $year : (int) array_key_first($years);
        $layout = PrintLayout::for($business, 'invoice', paper: 'a4');
        $rows = DonationReport::statement($business, $party, $year.'-01-01', min($year.'-12-31', DonationSettings::today()), $layout['language']);
        // Not for a person who never gave: the page would say that somebody is not on the list.
        abort_if($rows === [] && ! Donations::rows($business)->whereHas('voucher', fn ($q) => $q->where('party_id', $party->getKey()))->exists(), 404);

        return view('mosque_donations::reports.statement', ['layout' => $layout, 'lang' => $layout['language'], 'title' => __('mosque_donations.statement.title', ['year' => PrintLayout::num($layout, (string) $year)], $layout['language']), 'docNumber' => '', 'docDate' => now('Asia/Dhaka')->format('d/m/Y'),
            'party' => $party, 'rows' => $rows, 'year' => $year, 'years' => $years]);
    }
}
