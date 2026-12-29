<?php

namespace App\Modules\HotelStays\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HotelRooms\Controllers\RefusesHotel;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Support\HotelSettings;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Requests\HotelStayRequest;
use App\Modules\HotelStays\Requests\MoveRoomRequest;
use App\Modules\HotelStays\Support\Availability;
use App\Modules\HotelStays\Support\DayBoard;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\SalonPackages\Support\Buyers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M69.02 The calendar of rooms, the list of bookings, a new one, one booking,
 * change, another room, the paper. The list and the plain fields started from
 * hisab:crud hotel_stays; the rest is a process and written by hand (batch
 * 41). What was agreed goes to a view only with service.hotel.bill.view, the
 * prices of the list with service.hotel.room.view.
 */
class HotelStayController extends Controller
{
    use RefusesHotel;

    private const TABS = ['coming', 'in', 'late', 'left', 'off'];

    /** ?from=2027-01-24: fourteen days from there. &nights=2&people=3 asks which rooms are free. */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $asked = $this->asked($request);
        $from = $this->day($request->query('from')) ?? HotelStay::today();

        return view('hotel_stays::index', ['calendar' => Availability::calendar($business, $from, (int) HotelSettings::get('calendar_days')), 'from' => $from, 'asked' => $asked, 'counts' => DayBoard::counts($business, HotelStay::today()),
            'answer' => $asked['nights'] === null ? null : Availability::byType($business, $asked['from'], $asked['leave'], $asked['people'] ?? 0), 'prices' => Access::allows('service.hotel.room.view')]);
    }

    /** ?tab=coming|in|late|left|off, ?q=… */
    public function list(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = $this->words($request);
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : self::TABS[0];
        $today = HotelStay::today();
        $all = Stays::query($business);
        $query = $words !== '' ? Stays::search($business, $words)->orderByDesc('arrive_on') : match ($tab) {
            'coming' => $all->where('state', HotelStay::BOOKED)->where('arrive_on', '>=', $today)->orderBy('arrive_on'),
            'in' => $all->where('state', HotelStay::IN)->orderBy('leave_on'),
            'late' => $all->where('state', HotelStay::BOOKED)->where('arrive_on', '<', $today)->orderBy('arrive_on'),
            'left' => $all->where('state', HotelStay::OUT)->orderByDesc('left_on'),
            default => $all->whereIn('state', [HotelStay::CANCELLED, HotelStay::NO_SHOW])->orderByDesc('arrive_on'),
        };

        return view('hotel_stays::list', ['stays' => $query->orderBy('hotel_stays.id')->with(['party', 'operation', 'allNights.room.type', 'nights.room.type'])->paginate((int) HotelSettings::get('per_page'))->withQueryString(), 'words' => $words, 'tab' => $tab, 'tabs' => self::TABS]);
    }

    /** ?from=…&nights=…&people=…&room=… from the calendar; ?desk=1 somebody stands at the door; ?party=… a customer, ?q=… to look for one */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $id = old('party_id', $request->query('party'));
        $party = Str::isUuid($id) ? Party::query()->where('status', Party::ACTIVE)->find($id) : null;
        $words = $this->words($request);
        $number = preg_match('/^\D*\d[\d\s+\-]{9,}$/', (string) BanglaInput::digits($words)) === 1;
        $asked = $this->asked($request);
        $nights = $asked['nights'] ?? 1;
        $leave = CarbonImmutable::parse($asked['from'])->addDays($nights)->toDateString();
        $keep = array_filter(['from' => $asked['from'], 'nights' => $nights, 'people' => $asked['people'], 'room' => $asked['room'], 'desk' => $asked['desk'] ? 1 : null]);

        return view('hotel_stays::create', ['asked' => ['nights' => $nights, 'leave' => $leave] + $asked, 'keep' => $keep, 'types' => Availability::byType($business, $asked['from'], $leave, $asked['people'] ?? 1), 'party' => $party, 'words' => $words,
            'found' => $words === '' ? null : Buyers::search($business, $words)->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => Buyers::shown($p)])->all(), 'key' => $this->key(), 'name' => $number ? null : $words, 'mobile' => $number ? $words : null, 'stay' => null] + $this->may());
    }

    public function store(HotelStayRequest $request): Response
    {
        // The page of a refused form shows the free rooms of the days that were typed.
        $v = $request->validated();
        $form = route('panel.hotel_stays.create', array_filter(['from' => $v['arrive_on'], 'nights' => $v['nights'], 'people' => (int) $v['adults'] + (int) ($v['children'] ?? 0), 'party' => $v['party_id'] ?? null, 'desk' => empty($v['desk']) ? null : 1]));

        return $this->doing(function () use ($request, $v) {
            $stay = Stays::create(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());
            // Somebody who stands at the door: the check-in comes next.
            $in = ! empty($v['desk']) && $stay->arrive_on->toDateString() <= HotelStay::today() && Route::has('panel.hotel_desk.form') && Access::allows('service.hotel.guest.manage');

            return redirect()->route($in ? 'panel.hotel_desk.form' : 'panel.hotel_stays.show', $stay)->with('success', __('hotel_stays.done.created'));
        }, $form);
    }

    public function show(HotelStay $hotelStay): View
    {
        $stay = $hotelStay->load(['operation', 'party', 'nights.room.type', 'changes.creator:id,name', 'creator:id,name']);
        $may = $this->may();
        $free = collect();

        if ($stay->isOpen() && Access::allows('service.hotel.booking.manage')) {
            $from = $stay->state === HotelStay::IN ? max($stay->arrive_on->toDateString(), HotelStay::today()) : $stay->arrive_on->toDateString();
            $free = Availability::rooms(CurrentBusiness::get(), $from, max($stay->leave_on->toDateString(), CarbonImmutable::parse($from)->addDay()->toDateString()), (string) $stay->getKey());
        }

        return view('hotel_stays::show', ['stay' => $stay, 'lines' => Stays::lines($stay), 'now' => Stays::roomsAhead($stay), 'free' => $free, 'today' => HotelStay::today()] + $may);
    }

    public function edit(HotelStay $hotelStay): View|RedirectResponse
    {
        if (! $hotelStay->isOpen()) {
            return redirect()->route('panel.hotel_stays.show', $hotelStay)->with('error', __('hotel_stays.errors.state', ['state' => $hotelStay->stateLabel()]));
        }

        $stay = $hotelStay->load(['operation', 'party', 'nights.room.type']);
        $has = Stays::roomsAhead($stay);
        [$from, $leave] = [$this->day(old('arrive_on')) ?? $stay->arrive_on->toDateString(), $this->day(old('leave_on')) ?? $stay->leave_on->toDateString()];
        $stay->state === HotelStay::IN && $from = max($from, HotelStay::today());

        return view('hotel_stays::edit', ['stay' => $stay, 'has' => $has, 'types' => Availability::byType(CurrentBusiness::get(), $from, max($leave, CarbonImmutable::parse($from)->addDay()->toDateString()), 0, (string) $stay->getKey())
            ->map(fn (array $row) => ['rooms' => $row['rooms']->reject(fn (HotelRoom $r) => $has->contains('id', $r->getKey()))->values()] + $row)->filter(fn (array $row) => $row['rooms']->isNotEmpty())->values()] + $this->may());
    }

    public function update(HotelStayRequest $request, HotelStay $hotelStay): Response
    {
        return $this->doing(function () use ($request, $hotelStay) {
            Stays::change($hotelStay, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.hotel_stays.show', $hotelStay)->with('success', __('hotel_stays.done.changed'));
        }, route('panel.hotel_stays.edit', $hotelStay));
    }

    /** One field: he stays longer, or leaves earlier. */
    public function leave(Request $request, HotelStay $hotelStay): Response
    {
        $day = $request->validate(['new_leave' => ['required', 'date_format:Y-m-d']], [], (array) __('hotel_stays.fields'))['new_leave'];

        return $this->doing(function () use ($request, $hotelStay, $day) {
            $by = (string) $request->user()->getKey();
            $day === $hotelStay->leave_on->toDateString() || ($day > $hotelStay->leave_on->toDateString() ? Stays::extend($hotelStay, $day, $by, null, HotelStayRequest::rights()) : Stays::shorten($hotelStay, $day, $by));

            return redirect()->route('panel.hotel_stays.show', $hotelStay)->with('success', __('hotel_stays.done.changed'));
        });
    }

    public function move(MoveRoomRequest $request, HotelStay $hotelStay): Response
    {
        return $this->doing(function () use ($request, $hotelStay) {
            $v = $request->validated();
            Stays::moveRoom($hotelStay, $v['from_room'], $v['to_room'], $v['from_night'], $v['move_reason'], (string) $request->user()->getKey(), $request->more());

            return redirect()->route('panel.hotel_stays.show', $hotelStay)->with('success', __('hotel_stays.done.moved'));
        });
    }

    /** The paper of the booking: days, rooms, what was agreed and the rules as they stood; sums only for who sees them, no mobile. */
    public function sheet(HotelStay $hotelStay): View
    {
        $business = CurrentBusiness::get();
        $layout = PrintLayout::for($business, 'invoice', null, 'a4');
        $stay = $hotelStay->load(['operation', 'party', 'nights.room.type']);
        $class = 'App\Modules\HotelBills\Support\StayRules';
        $now = app()->getLocale();
        app()->setLocale($layout['language']);

        try {
            $see = Access::allows('service.hotel.bill.view');
            $rules = class_exists($class) && method_exists($class, 'words') ? $class::words($class::ofStay($stay, $business)) : [];

            return view('hotel_stays::sheet', ['layout' => $layout, 'paper' => 'a4', 'title' => __('hotel_stays.sheet.title'), 'docNumber' => $stay->code(), 'docDate' => PrintLayout::num($layout, $stay->created_at->setTimezone('Asia/Dhaka')->format('d-m-Y')), 'stay' => $stay, 'lines' => Stays::lines($stay), 'see' => $see, 'rules' => $rules]);
        } finally {
            app()->setLocale($now);
        }
    }

    /** @return array{see: bool, own: bool, prices: bool} */
    private function may(): array
    {
        $rights = HotelStayRequest::rights();

        return ['see' => $rights['sees'], 'own' => $rights['own_price'], 'prices' => Access::allows('service.hotel.room.view')];
    }

    /** @return array{from: string, nights: ?int, leave: ?string, people: ?int, room: ?string, desk: bool} */
    private function asked(Request $request): array
    {
        $number = fn (string $key, int $most) => is_string($v = $request->query($key)) && ($n = (int) preg_replace('/\D/', '', (string) BanglaInput::digits($v))) > 0 ? min($n, $most) : null;
        $from = $this->day($request->query('from')) ?? HotelStay::today();
        $nights = $number('nights', (int) HotelSettings::get('nights_max'));

        return ['from' => $from, 'nights' => $nights, 'leave' => $nights === null ? null : CarbonImmutable::parse($from)->addDays($nights)->toDateString(), 'people' => $number('people', (int) HotelSettings::get('people_max')), 'room' => is_string($r = $request->query('room')) && Str::isUuid($r) ? $r : null, 'desk' => $request->query('desk') === '1'];
    }

    private function words(Request $request): string
    {
        return mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
    }
}
