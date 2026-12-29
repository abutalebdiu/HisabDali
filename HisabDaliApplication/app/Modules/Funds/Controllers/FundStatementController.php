<?php

namespace App\Modules\Funds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Funds\Support\FundStatement;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M51.04 The statement of one fund for a period (/panel/funds/{fund}/statement): page, print, Excel. Added by hand (batch 32). */
class FundStatementController extends Controller
{
    use SaysNo;

    public function __invoke(Request $request, Fund $fund): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $givers = Funds::seesGivers($business);
        $all = FundStatement::of($business, $fund, $period->from->toDateString(), $period->to->toDateString(), $givers);
        // The entry of the accounts by fund with a name of its own: the same rights and formats.
        $area = Funds::area($business);
        $entry = ['key' => $area.'.fund_statement', 'label_bn' => Funds::say('statement.of', ['fund' => $fund->name], 'bn'), 'label_en' => Funds::say('statement.of', ['fund' => $fund->name], 'en'), 'description_bn' => Funds::say('statement.intro', [], 'bn'), 'description_en' => Funds::say('statement.intro', [], 'en')] + ReportRegistry::find($area.FundReportController::KEY);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            $sheet = FundStatement::sheet($all);
            $about = array_filter([(string) Funds::say('fields.what_for') => (string) $fund->what_for, (string) Funds::say('given_by') => $givers ? (string) $fund->donor?->name : '']);

            return ReportExport::respond($business, $request->user(), $entry, $period, $sheet['columns'], $sheet['rows'], $sheet['totals'], $format, true, $givers ? $about : array_slice($about, 0, 1));
        }

        return view('funds::statement', ['entry' => $entry, 'period' => $period, 'fund' => $fund, 's' => $all, 'givers' => $givers]);
    }
}
