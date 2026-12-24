<?php

namespace App\Modules\Funds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundReport;
use App\Modules\Funds\Support\Funds;
use App\Modules\Funds\Support\ReserveFund;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/** M50.04 The reserve fund for the committee (/panel/funds/reserve; ?paper=1 for the board). Added by hand (batch 31). */
class ReserveFundController extends Controller
{
    use SaysNo;

    public function __invoke(Request $request): View
    {
        $business = self::business();
        $funds = Fund::query()->where('kind', Fund::RESERVE)->orderByDesc('active')->orderBy('sort')->orderBy('name')->get();
        $fund = $funds->firstWhere('id', $request->query('fund')) ?? $funds->first();

        if ($fund === null) {
            return view('funds::reserve', ['fund' => null, 'may' => Funds::allows('fund.manage')]);
        }

        $id = (string) $fund->getKey();
        $data = ['fund' => $fund, 'funds' => $funds, 'may' => Funds::allows('fund.manage'), 'has' => Funds::money((string) $business->getKey(), $id), 'got' => $fund->target_paisa === null ? 0 : max(0, FundReport::collected((string) $business->getKey())[$id] ?? 0),
            'years' => ReserveFund::years($fund), 'works' => ReserveFund::works($fund), 'open' => Access::allows('community.building.cost.view') && Route::has('panel.building_works.show')];

        if (! $request->boolean('paper')) {
            return view('funds::reserve', $data);
        }

        $layout = ['show_signature' => true, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4');

        return view('funds::print.reserve', $data + ['layout' => $layout, 'title' => $fund->name, 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka'))]);
    }
}
