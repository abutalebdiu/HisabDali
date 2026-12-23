<?php

namespace App\Modules\DailyDeposits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DailyDeposits\Support\ArrearsList;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M38.03 What each driver owes and what goes on to the next day; print=1 is the page for paper. Added by hand (batch 22). */
class DailyArrearsController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $day = DailyDepositController::day($request->query('day'));
        // The due of the day is there even when the job of the morning did not run.
        $failed = DayBook::open($business, $day);
        $show = in_array($request->query('show'), ['owes', 'nothing'], true) ? (string) $request->query('show') : null;
        $words = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';
        $all = ArrearsList::of($business, $day);
        $rows = ArrearsList::only($all['rows'], $show, $words);

        return view($request->boolean('print') ? 'daily_deposits::arrears.print' : 'daily_deposits::arrears.index', [
            'business' => $business, 'day' => $day, 'today' => DailySettings::today(), 'show' => $show, 'words' => $words, 'rows' => $rows, 'sums' => $all['sums'], 'shown' => count($rows) === count($all['rows']) ? $all['sums'] : ArrearsList::sums($rows), 'failed' => $failed,
        ]);
    }
}
