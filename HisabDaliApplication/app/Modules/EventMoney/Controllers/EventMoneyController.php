<?php

namespace App\Modules\EventMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EventBookings\Controllers\RefusesEvent;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\EventSettings;
use App\Modules\EventMoney\Requests\EventMoneyRequest;
use App\Modules\EventMoney\Requests\EventRulesRequest;
use App\Modules\EventMoney\Support\EventDues;
use App\Modules\EventMoney\Support\EventMoney;
use App\Modules\EventMoney\Support\EventReport;
use App\Modules\EventMoney\Support\EventRules;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M68.03 The money of events: who owes what, money taken, the bill, calling off, the rules and the figures. Written by hand (batch 40): each page is a step of a booking, none is a list with a form. */
class EventMoneyController extends Controller
{
    use RefusesEvent;

    /** ?tab=all|advance|week|late|back */
    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), EventDues::TABS, true) ? (string) $request->query('tab') : EventDues::TABS[0];

        return view('event_money::index', ['board' => EventDues::board(CurrentBusiness::get(), $tab), 'tab' => $tab, 'tabs' => EventDues::TABS, 'most' => 100]);
    }

    public function pay(EventMoneyRequest $request, EventBooking $eventBooking): Response
    {
        return $this->doing(function () use ($request, $eventBooking) {
            $voucher = EventMoney::take($eventBooking, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.event_bookings.show', $eventBooking)->with('success', __('event_money.done.paid', ['sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    public function billForm(EventBooking $eventBooking): View|RedirectResponse
    {
        if ($eventBooking->state !== EventBooking::BOOKED) {
            return redirect()->route('panel.event_bookings.show', $eventBooking);
        }

        return view('event_money::bill', $this->page($eventBooking) + ['early' => $eventBooking->event_on->toDateString() > EventBooking::today()]);
    }

    public function bill(EventMoneyRequest $request, EventBooking $eventBooking): Response
    {
        return $this->doing(function () use ($request, $eventBooking) {
            // Money taken with it needs its own permission.
            EventMoney::bill($eventBooking, (Access::allows('service.events.money.take') ? [] : ['amount' => null]) + $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.event_bookings.show', $eventBooking)->with('success', __('event_money.done.billed'));
        });
    }

    public function unbill(EventMoneyRequest $request, EventBooking $eventBooking): Response
    {
        return $this->doing(function () use ($request, $eventBooking) {
            EventMoney::undoBill($eventBooking, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.event_bookings.show', $eventBooking)->with('success', __('event_money.done.unbilled'));
        });
    }

    public function cancelForm(EventBooking $eventBooking): View|RedirectResponse
    {
        if (! $eventBooking->isOpen()) {
            return redirect()->route('panel.event_bookings.show', $eventBooking);
        }

        $page = $this->page($eventBooking);
        $rules = EventRules::ofBooking($eventBooking, CurrentBusiness::get());
        [$day, $today] = [$eventBooking->event_on->toDateString(), EventBooking::today()];

        return view('event_money::cancel', $page + ['rule' => EventRules::cancelRow($rules, $day, $today), 'kept' => EventRules::kept($rules, $day, $today, $page['money']['paid']), 'daysLeft' => (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($day), false)]);
    }

    public function cancel(EventMoneyRequest $request, EventBooking $eventBooking): Response
    {
        return $this->doing(function () use ($request, $eventBooking) {
            EventMoney::callOff($eventBooking, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.event_bookings.show', $eventBooking)->with('success', __('event_money.done.cancelled'));
        });
    }

    /** Money that is over: given back, or kept. */
    public function settle(EventMoneyRequest $request, EventBooking $eventBooking): Response
    {
        return $this->doing(function () use ($request, $eventBooking) {
            $v = $request->values();
            $keep = ! empty($v['stay']);
            EventMoney::settleOver($eventBooking, $v['back_paisa'], $keep, $v['account_id'] ?? null, (string) $request->user()->getKey(), $v['form_key']);

            return redirect()->route('panel.event_bookings.show', $eventBooking)->with('success', __('event_money.done.'.($keep ? 'kept' : 'back')));
        });
    }

    public function rules(): View
    {
        return view('event_money::rules', ['rules' => EventRules::of(CurrentBusiness::get()), 'rows' => (int) EventSettings::get('rules_rows')]);
    }

    public function saveRules(EventRulesRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        EventRules::save($business, $request->values());
        Audit::record('service.events.rules.updated', $business, summary: __('event_money.audit.rules', [], 'bn'), business: $business);

        return redirect()->route('panel.event_money.rules')->with('success', __('event_money.rules.saved'));
    }

    /** ?by=month|occasion|hall, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), EventReport::BY, true) ? (string) $request->query('by') : EventReport::BY[0];
        $entry = ReportRegistry::find(EventReport::REPORT);
        $report = EventReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return EventReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('event_money::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => EventReport::columns($by), 'rows' => array_map(EventReport::cells(...), $report['rows']), 'totals' => $report['sums'] === null ? null : EventReport::cells($report['sums']), 'cancelled' => $report['cancelled']]);
    }

    /** @return array<string, mixed> */
    private function page(EventBooking $booking): array
    {
        $business = CurrentBusiness::get();

        return ['booking' => $booking->load(['operation', 'party', 'hall', 'shift', 'lines']), 'money' => EventMoney::figures($booking), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key()];
    }
}
