<?php

namespace App\Modules\Ledger\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\LedgerReport;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M13.01 Trial balance (রেওয়ামিল): every account's debit or credit
 * balance on a date and whether the two totals agree (FR-M13.01-06,
 * MSG-M13.01-06 / 07). Read only.
 */
class TrialBalanceController extends Controller
{
    public function index(Request $request): View
    {
        $asOf = LedgerReport::pickDate($request->query('as_of'), LedgerReport::today());

        return view('ledger::trial_balance.index', [
            'asOf' => $asOf,
            'trial' => LedgerReport::trialBalance(CurrentBusiness::get(), $asOf),
        ]);
    }
}
