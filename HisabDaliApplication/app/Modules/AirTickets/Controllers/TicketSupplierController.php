<?php

namespace App\Modules\AirTickets\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\AirTickets\Support\TicketBook;
use App\Modules\AirTickets\Support\TicketReport;
use App\Modules\AirTickets\Support\Tickets;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M44.04 Whom the agency buys tickets from: what is owed, the tickets beside the sheet of the airline or BSP, and what tickets earned. All of it shows the buying price. Added by hand (batch 27). */
class TicketSupplierController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();

        return view('air_tickets::suppliers', ['rows' => TicketBook::suppliers($business), 'owed' => Suppliers::owedAll($business)]);
    }

    public function show(Request $request, Party $party): View|Response
    {
        $business = CurrentBusiness::get();
        abort_unless(AirTicketSale::query()->where('supplier_id', $party->getKey())->exists(), 404);
        $period = ReportPeriod::fromRequest($request);
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $open = $request->query('open') === '1';
        $tickets = TicketBook::ofSupplier($business, (string) $party->getKey(), $from, $to, $open);
        $account = TicketBook::account($business, (string) $party->getKey(), $from, $to);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return TicketReport::sheet($business, $request->user(), $party, $period, $tickets, $account, $format);
        }

        return view('air_tickets::supplier', ['party' => $party, 'period' => $period, 'entry' => ReportRegistry::find(TicketReport::SUPPLIER), 'tickets' => $tickets, 'account' => $account, 'open' => $open, 'owed' => Suppliers::owed($business, (string) $party->getKey())]);
    }

    public function match(Request $request, Party $party): RedirectResponse
    {
        $list = fn (string $key) => array_values(array_filter((array) $request->input($key), 'is_string'));
        $n = Tickets::match(CurrentBusiness::get(), (string) $party->getKey(), $list('matched'), $list('shown'), (string) $request->user()->getKey());

        return back()->with('success', __('air_tickets.done.matched', ['n' => Display::number($n)]));
    }

    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $by = in_array($request->query('by'), TicketReport::BY, true) ? (string) $request->query('by') : TicketReport::BY[0];
        $entry = ReportRegistry::find(TicketReport::PROFIT);
        $report = TicketReport::profit($business, $period->from->toDateString(), $period->to->toDateString(), $by);
        $rows = array_map(TicketReport::cells(...), $report['rows']);
        $totals = $rows === [] ? null : TicketReport::cells($report['sums']);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, TicketReport::columns($by), $rows, $totals, $format, true);
        }

        return view('air_tickets::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => TicketReport::columns($by), 'rows' => $rows, 'totals' => $totals]);
    }
}
