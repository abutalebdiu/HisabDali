<?php

namespace App\Modules\EventProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventCosts\Support\EventSums;
use App\Modules\EventProfit\Support\ProfitBook;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M68.06 Profit and loss of events: a list with sums, and the page of one. Reads only, so there is no table and nothing from the generator. Added by hand (batch 41). */
class EventProfitController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $by = in_array($request->query('by'), ProfitBook::BY, true) ? (string) $request->query('by') : ProfitBook::BY[0];
        $entry = ReportRegistry::find(ProfitBook::REPORT);
        $report = ProfitBook::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ProfitBook::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('event_profit::index', ['entry' => $entry, 'period' => $period, 'by' => $by, 'report' => $report, 'columns' => ProfitBook::columns($by), 'rows' => array_map(fn (array $r) => ProfitBook::cells($r, $by), $report['rows']), 'links' => array_filter(array_column($report['rows'], 'url')),
            'totals' => $report['sums'] === null ? null : ProfitBook::cells(['name' => (string) __('reports.total')] + $report['sums'], $by)]);
    }

    public function show(string $event): View
    {
        $business = self::business();
        $booking = Bookings::find($business, $event);
        $id = (string) $booking->operation_id;
        $open = $booking->isOpen();

        return view('event_profit::show', ['booking' => $booking, 'open' => $open, 'of' => ProfitBook::sums((string) $business->getKey(), [$id])[$id], 'headings' => ProfitBook::headings($booking), 'costs' => EventSums::sums((string) $business->getKey(), [$id])[$id],
            'agreed' => $open ? ProfitBook::agreed($business, [$booking])[(string) $booking->getKey()] : 0, 'teams' => EventSums::agreed([$id])[$id] ?? 0, 'mayCosts' => Access::allows('service.events.cost.view'), 'mayBooking' => Access::allows('service.events.booking.view'), 'off' => $booking->state === EventBooking::CANCELLED]);
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }
}
