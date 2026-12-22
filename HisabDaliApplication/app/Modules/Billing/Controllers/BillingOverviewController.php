<?php

namespace App\Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Support\BillingOverview;
use Illuminate\View\View;

/**
 * M24.11 The first page of the admin's fee screens (/admin/billing): how
 * many businesses are in each state, what came in, what is overdue and who
 * owes it. Added by hand.
 */
class BillingOverviewController extends Controller
{
    public function __invoke(): View
    {
        return view('billing::overview.index', BillingOverview::data());
    }
}
