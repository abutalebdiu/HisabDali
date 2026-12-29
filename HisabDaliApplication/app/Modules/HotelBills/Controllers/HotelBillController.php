<?php

namespace App\Modules\HotelBills\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\HotelAgents\Models\HotelAgent;
use App\Modules\HotelAgents\Support\Agents;
use App\Modules\HotelBills\Requests\ChargeRequest;
use App\Modules\HotelBills\Requests\StayMoneyRequest;
use App\Modules\HotelBills\Requests\StayRulesRequest;
use App\Modules\HotelBills\Support\BillSettings;
use App\Modules\HotelBills\Support\RoomGoods;
use App\Modules\HotelBills\Support\StayBoard;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelBills\Support\StayPaper;
use App\Modules\HotelBills\Support\StayReport;
use App\Modules\HotelBills\Support\StayRules;
use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Availability;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M69.04 The bill of a guest: who owes what, food and services on a room, money taken, check-out, calling off, the one paper, the rules and the figures. Written by hand (batch 41): each page is a step of a stay, none is a list with a form. */
class HotelBillController extends Controller
{
    use RefusesBill;

    /** ?tab=house|left|advance|back */
    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), StayBoard::TABS, true) ? (string) $request->query('tab') : StayBoard::TABS[0];

        return view('hotel_bills::index', ['board' => StayBoard::of(CurrentBusiness::get(), $tab), 'tab' => $tab, 'tabs' => StayBoard::TABS, 'most' => 100]);
    }

    /** "On the room", for the desk and the kitchen: first the room, then goods and services. ?room=id; ?from=stay goes back to the booking. No sum of the guest's account here. */
    public function room(Request $request): View
    {
        $business = CurrentBusiness::get();
        $in = Availability::inHouse($business);
        $rooms = Rooms::all($business)->filter(fn ($r) => isset($in[(string) $r->getKey()]))->values();
        $room = $rooms->first(fn ($r) => (string) $r->getKey() === $request->query('room'));

        if ($room === null) {
            return view('hotel_bills::rooms', ['rooms' => $rooms, 'in' => $in]);
        }

        $goods = RoomGoods::all($business);

        return view('hotel_bills::room', ['room' => $room, 'stay' => $in[(string) $room->getKey()], 'goods' => $goods->take($shown = (int) BillSettings::get('goods_shown')), 'more' => $goods->slice($shown)->values(), 'key' => $this->key(), 'from' => $request->query('from') === 'stay' ? 'stay' : null,
            'rows' => (int) BillSettings::get('goods_rows'), 'services' => (int) BillSettings::get('service_rows')]);
    }

    public function charge(ChargeRequest $request, HotelStay $hotelStay): Response
    {
        return $this->doing(function () use ($request, $hotelStay) {
            $voucher = StayMoney::charge($hotelStay, ['own_price' => Access::allows('service.hotel.bill.manage')] + $request->values(), (string) $request->user()->getKey());
            $to = $request->input('from') === 'stay' && Access::allows('service.hotel.booking.view') ? redirect()->route('panel.hotel_stays.show', $hotelStay) : redirect()->route('panel.hotel_bills.room');

            return $to->with('success', __('hotel_bills.done.charged', ['room' => Display::digits((string) $voucher->metaValue('hotel_room')), 'sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    public function uncharge(StayMoneyRequest $request, HotelStay $hotelStay, Voucher $voucher): Response
    {
        return $this->doing(function () use ($request, $hotelStay, $voucher) {
            StayMoney::uncharge($hotelStay, $voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($hotelStay, 'uncharged');
        });
    }

    public function pay(StayMoneyRequest $request, HotelStay $hotelStay): Response
    {
        return $this->doing(function () use ($request, $hotelStay) {
            $voucher = StayMoney::take($hotelStay, $request->values(), (string) $request->user()->getKey());

            return $this->to($hotelStay, 'paid', ['sum' => Money::show((int) $voucher->total_paisa)]);
        });
    }

    /** The bill of the rooms for the nights slept so far. */
    public function nights(StayMoneyRequest $request, HotelStay $hotelStay): Response
    {
        return $this->doing(function () use ($request, $hotelStay) {
            $voucher = StayMoney::billNights($hotelStay, HotelStay::today(), (string) $request->user()->getKey(), $request->validated('override_reason'));

            return $this->to($hotelStay, $voucher === null ? 'nothing_to_bill' : 'nights');
        });
    }

    /** ?day= the day he left, ?rest=1 bills the nights he did not sleep too */
    public function checkOutForm(Request $request, HotelStay $hotelStay): View|RedirectResponse
    {
        if ($hotelStay->state !== HotelStay::IN) {
            return redirect()->route('panel.hotel_stays.show', $hotelStay);
        }

        $typed = is_string($day = old('day', $request->query('day'))) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : null;
        $rest = (bool) old('rest', $request->query('rest') === '1');
        $why = null;

        try {
            $reckoned = StayMoney::reckon($hotelStay, $typed, $rest);
        } catch (HotelException $e) {
            $why = $e->userMessage();
            $reckoned = null;

            try {
                $reckoned = StayMoney::reckon($hotelStay, null, $rest = false);
            } catch (HotelException) {
                // Not even for today: the page says why.
            }
        }

        $business = CurrentBusiness::get();

        return view('hotel_bills::checkout', ['stay' => $hotelStay->load(['operation', 'party', 'nights.room.type']), 'at' => $reckoned, 'why' => $why, 'rest' => $rest, 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key(),
            'agent' => $hotelStay->agent_id !== null, 'agentPays' => Agents::of($hotelStay)?->taker === HotelAgent::AGENT]);
    }

    public function checkOut(StayMoneyRequest $request, HotelStay $hotelStay): Response
    {
        return $this->doing(function () use ($request, $hotelStay) {
            // Money that goes back has its own permission.
            StayMoney::checkOut($hotelStay, (Access::allows('service.hotel.bill.manage') ? [] : ['back' => null]) + $request->values(), (string) $request->user()->getKey());

            return $this->to($hotelStay, 'checked_out');
        });
    }

    public function undoCheckOut(StayMoneyRequest $request, HotelStay $hotelStay): Response
    {
        return $this->doing(function () use ($request, $hotelStay) {
            StayMoney::undoCheckOut($hotelStay, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($hotelStay, 'back_in');
        });
    }

    /** ?state=cancelled|no_show */
    public function cancelForm(Request $request, HotelStay $hotelStay): View|RedirectResponse
    {
        if ($hotelStay->state !== HotelStay::BOOKED) {
            return redirect()->route('panel.hotel_stays.show', $hotelStay);
        }

        $business = CurrentBusiness::get();
        [$day, $today] = [$hotelStay->arrive_on->toDateString(), HotelStay::today()];
        $state = $day <= $today && $request->query('state') === HotelStay::NO_SHOW ? HotelStay::NO_SHOW : HotelStay::CANCELLED;
        $rules = StayRules::ofStay($hotelStay, $business);
        $money = StayMoney::figures($hotelStay);

        return view('hotel_bills::cancel', ['stay' => $hotelStay->load(['operation', 'party', 'nights.room.type']), 'state' => $state, 'came' => $day <= $today, 'money' => $money, 'rules' => $rules, 'row' => $state === HotelStay::CANCELLED ? StayRules::cancelRow($rules, $day, $today) : null, 'kept' => StayRules::kept($rules, $state, $day, $today, $money['paid']),
            'daysLeft' => (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($day), false), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key()]);
    }

    public function cancel(StayMoneyRequest $request, HotelStay $hotelStay): Response
    {
        return $this->doing(function () use ($request, $hotelStay) {
            $row = StayMoney::callOff($hotelStay, $request->values(), (string) $request->user()->getKey());

            return $this->to($hotelStay, $row->state);
        });
    }

    /** Money that is over: given back, or kept. */
    public function settle(StayMoneyRequest $request, HotelStay $hotelStay): Response
    {
        return $this->doing(function () use ($request, $hotelStay) {
            $v = $request->values();
            $keep = ! empty($v['stay']);
            StayMoney::settleOver($hotelStay, $v['back_paisa'], $keep, $v['account_id'] ?? null, (string) $request->user()->getKey(), $v['form_key']);

            return $this->to($hotelStay, $keep ? 'kept' : 'back');
        });
    }

    /** The one paper for the guest. ?paper=a4|a5|thermal80 */
    public function paper(Request $request, HotelStay $hotelStay): View
    {
        $business = CurrentBusiness::get();
        $layout = PrintLayout::for($business, 'receipt', null, $paper = in_array($request->query('paper'), ['a4', 'a5', 'thermal80'], true) ? (string) $request->query('paper') : 'a5');
        $now = app()->getLocale();
        app()->setLocale($layout['language']);

        try {
            $rules = StayRules::words(StayRules::ofStay($hotelStay, $business));
            $stay = $hotelStay->load(['operation', 'party', 'nights.room.type']);
            $facts = ['rooms' => $stay->roomsLabel(), 'days' => $stay->daysLabel(), 'people' => $stay->peopleLabel(), 'state' => $stay->stateLabel()];
        } finally {
            app()->setLocale($now);
        }

        return view('hotel_bills::paper', ['layout' => $layout, 'paper' => $paper, 'title' => __('hotel_bills.paper.title', [], $layout['language']), 'docNumber' => $stay->code(), 'docDate' => PrintLayout::num($layout, CarbonImmutable::parse($stay->left_on?->toDateString() ?? HotelStay::today())->format('d-m-Y')),
            'stay' => $stay, 'facts' => $facts, 'bill' => StayPaper::of($business, $stay), 'rules' => $rules]);
    }

    public function rules(): View
    {
        return view('hotel_bills::rules', ['rules' => StayRules::of(CurrentBusiness::get()), 'rows' => (int) BillSettings::get('rules_rows')]);
    }

    public function saveRules(StayRulesRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        StayRules::save($business, $request->values());
        Audit::record('service.hotel.bill.rules', $business, summary: __('hotel_bills.audit.rules', [], 'bn'), business: $business);

        return redirect()->route('panel.hotel_bills.rules')->with('success', __('hotel_bills.rules.saved'));
    }

    /** ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $entry = ReportRegistry::find(StayReport::REPORT);
        $report = StayReport::report($business, $period);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return StayReport::respond($business, $request->user(), $entry, $period, $report, $format);
        }

        return view('hotel_bills::report', ['entry' => $entry, 'period' => $period, 'columns' => StayReport::columns(), 'rows' => array_map(StayReport::cells(...), $report['rows']), 'totals' => $report['sums'] === null ? null : StayReport::cells($report['sums']), 'off' => $report['off']]);
    }

    /** @param array<string, string> $values */
    private function to(HotelStay $stay, string $done, array $values = []): RedirectResponse
    {
        return redirect()->route(Access::allows('service.hotel.booking.view') ? 'panel.hotel_stays.show' : 'panel.hotel_bills.index', Access::allows('service.hotel.booking.view') ? $stay : [])->with('success', __('hotel_bills.done.'.$done, $values));
    }
}
