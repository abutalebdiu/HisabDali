<?php

namespace App\Modules\RestKitchen\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestKitchen\Support\Slips;
use App\Modules\RestOrders\Controllers\RefusesOrders;
use App\Modules\RestOrders\Support\OrderSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M82.02 The page of the kitchen and its slips on paper. A process, not a list with a form: written by hand (batch 46). */
class RestKitchenController extends Controller
{
    use RefusesOrders;

    public function index(): View
    {
        $business = CurrentBusiness::get();

        return view('rest_kitchen::index', ['slips' => Slips::waiting($business), 'pace' => Slips::pace($business, OrderSettings::today()), 'seconds' => (int) OrderSettings::get('kitchen_seconds')]);
    }

    /** to = waiting, cooking, ready, served */
    public function to(Request $request, RestSlip $restSlip): Response
    {
        $to = (string) $request->validate(['to' => ['required', 'string', 'in:'.implode(',', RestSlip::STATES)]])['to'];

        return $this->doing(function () use ($restSlip, $to) {
            Slips::to($restSlip, $to);

            return back();
        });
    }

    /** For a thermal printer: ?paper=58|80, ?auto=1 asks the printer by itself. */
    public function print(Request $request, RestSlip $restSlip): View
    {
        $business = CurrentBusiness::get();
        $paper = in_array($request->query('paper'), OrderSettings::PAPERS, true) ? (string) $request->query('paper') : OrderSettings::of($business)['slip_paper'];

        return view('rest_kitchen::print', ['slip' => $restSlip->load(['lines', 'order.restTable', 'order.waiter']), 'business' => $business, 'paper' => $paper, 'auto' => $request->query('auto') === '1']);
    }
}
