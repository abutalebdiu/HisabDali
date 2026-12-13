<?php

namespace App\Modules\Profile\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Profile\Support\MyBusinesses;
use App\Modules\Profile\Support\ProfileSettings;
use App\Modules\Profile\Support\SummaryPeriod;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M01.04 "আমার ব্যবসা" (PG-A14 in the app; PG-W02 on the web) and
 * "সব ব্যবসা মিলিয়ে" (combined summary). Added by hand.
 *  - index: every business with an active membership, its type and the
 *    person's role there, 25 a page, an "open" button (panel.switch), open
 *    invites and "নতুন ব্যবসা" (M02.01); with none, only those two (§9);
 *  - summary: read only (FR-M01.04-04), no add, edit or reverse; figures
 *    only where allowed and the owner total over own businesses
 *    (FR-M01.04-05, BR-M01.04-02); MSG-M01.04-02 at the top.
 * Reading writes no audit event (§11).
 */
class MyBusinessesController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $page = MyBusinesses::page($user, (int) $request->query('page', 1))->withQueryString();

        return view('profile::my_businesses.index', [
            'memberships' => $page,
            'rows' => collect($page->items())->map(fn ($m) => MyBusinesses::row($m, $user, false))->all(),
            'invites' => MyBusinesses::invites($user)->get(),
        ]);
    }

    public function summary(Request $request): View
    {
        $user = $request->user();
        $period = SummaryPeriod::resolve($request->query('period'), $request->query('from'), $request->query('to'));
        $data = $period['error'] === null
            ? MyBusinesses::summary($user, $period, (int) $request->query('page', 1))
            : ['rows' => [], 'owner_total' => null, 'inter_business' => null, 'total' => 0, 'page' => 1, 'has_more' => false];

        return view('profile::my_businesses.summary', [
            'period' => $period,
            'presets' => (array) ProfileSettings::get('summary_presets'),
            'asOf' => now('Asia/Dhaka'),
            ...$data,
        ]);
    }
}
