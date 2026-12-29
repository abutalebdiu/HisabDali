<?php

namespace App\Modules\EventBookings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Requests\EventBookingRequest;
use App\Modules\EventBookings\Requests\EventSettingsRequest;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventBookings\Support\Calendar;
use App\Modules\EventBookings\Support\EventSettings;
use App\Modules\EventHalls\Support\Halls;
use App\Modules\EventHalls\Support\Shifts;
use App\Modules\EventMoney\Support\EventDues;
use App\Modules\EventMoney\Support\EventMoney;
use App\Modules\EventMoney\Support\EventRules;
use App\Modules\EventPackages\Support\Packages;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonPackages\Support\Buyers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M68.01 The calendar of halls, the list of bookings, a new one, one booking,
 * change, hold, the two sheets and the settings. The list and the plain
 * fields started from hisab:crud event_bookings; the rest is a process and
 * written by hand (batch 40). Sums go to a view only with
 * service.events.money.view.
 */
class EventBookingController extends Controller
{
    use RefusesEvent;

    private const TABS = ['coming', 'past', 'held', 'done', 'cancelled'];

    /** ?month=2027-02&hall=…; ?day=2027-02-14&guests=300 asks whether that day is free. */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $day = $this->day($request->query('day'));
        $month = is_string($m = $request->query('month')) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) === 1 ? $m : substr($day ?? EventBooking::today(), 0, 7);
        $guests = (int) min(EventSettings::get('guests_max'), preg_replace('/\D/', '', (string) BanglaInput::digits(is_string($request->query('guests')) ? $request->query('guests') : '')) ?: 0);
        $hall = is_string($request->query('hall')) ? Halls::find($business, $request->query('hall')) : null;

        return view('event_bookings::index', ['calendar' => Calendar::month($business, $month, $hall), 'month' => $month, 'hall' => $hall, 'halls' => Halls::all($business), 'shifts' => Shifts::all($business), 'day' => $day, 'guests' => $guests, 'answer' => $day === null ? null : Calendar::free($business, $day, $guests)]);
    }

    /** ?tab=coming|past|held|done|cancelled, ?q=… */
    public function list(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = $this->words($request);
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : self::TABS[0];
        $today = EventBooking::today();
        $query = $words !== '' ? Bookings::search($business, $words)->orderByDesc('event_on') : match ($tab) {
            'coming' => Bookings::query($business)->whereIn('state', [EventBooking::HELD, EventBooking::BOOKED])->standing()->where('event_on', '>=', $today)->orderBy('event_on'),
            'past' => Bookings::query($business)->where('state', EventBooking::BOOKED)->where('event_on', '<', $today)->orderBy('event_on'),
            'held' => Bookings::query($business)->where('state', EventBooking::HELD)->standing()->orderBy('held_until')->orderBy('event_on'),
            default => Bookings::query($business)->where('state', $tab)->orderByDesc('event_on'),
        };
        $bookings = $query->orderBy('event_bookings.id')->with(['party', 'hall', 'shift', 'operation'])->paginate((int) EventSettings::get('per_page'))->withQueryString();

        return view('event_bookings::list', ['bookings' => $bookings, 'money' => Access::allows('service.events.money.view') ? EventMoney::figuresOf($business, $bookings->items()) : null, 'words' => $words, 'tab' => $tab, 'tabs' => self::TABS]);
    }

    /** ?at=… from the month, ?day=…&hall=…|outside&shift=…&guests=… from the question above it; ?party=… a customer, ?q=… to look for one */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $id = old('party_id', $request->query('party'));
        $party = Str::isUuid($id) ? Party::query()->where('status', Party::ACTIVE)->find($id) : null;
        $words = $this->words($request);
        $number = preg_match('/^\D*\d[\d\s+\-]{9,}$/', (string) BanglaInput::digits($words)) === 1;
        // A place pressed in the month says all three in few letters.
        is_string($at = $request->query('at')) && $request->query->add(Calendar::place($business, $at));
        $asked = array_filter(['day' => $this->day($request->query('day')), 'hall' => is_string($request->query('hall')) ? $request->query('hall') : null, 'shift' => is_string($request->query('shift')) ? $request->query('shift') : null, 'guests' => is_numeric($request->query('guests')) && $request->query('guests') > 0 ? (int) $request->query('guests') : null]);

        return view('event_bookings::create', $this->choices() + ['asked' => $asked, 'party' => $party, 'words' => $words, 'found' => $words === '' ? null : Buyers::search($business, $words)->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => Buyers::shown($p)])->all(),
            'key' => $this->key(), 'name' => $number ? null : $words, 'mobile' => $number ? $words : null, 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'booking' => null, 'rules' => EventRules::words(EventRules::of($business))]);
    }

    public function store(EventBookingRequest $request): Response
    {
        if ($request->boolean('more')) {
            return $this->more($request);
        }

        return $this->doing(function () use ($request) {
            $business = CurrentBusiness::get();
            $booking = Bookings::create($business, $request->details(), (string) $request->user()->getKey());
            $said = redirect()->route('panel.event_bookings.show', $booking)->with('success', __('event_bookings.done.'.($booking->state === EventBooking::HELD ? 'held' : 'created')));
            // No limit is written: other events outside that day are only pointed out.
            $others = $booking->hall_id === null && EventSettings::of($business)['outside_most'] === null ? Bookings::outside($business, $booking->shift, $booking->event_on->toDateString(), (string) $booking->getKey()) : 0;

            return $others > 0 ? $said->with('warning', __('event_bookings.done.outside', ['n' => Display::number($others)])) : $said;
        });
    }

    public function show(EventBooking $eventBooking): View
    {
        $business = CurrentBusiness::get();
        $booking = $eventBooking->load(['operation', 'party', 'hall', 'shift', 'lines', 'changes.creator:id,name', 'creator:id,name']);
        $see = Access::allows('service.events.money.view');
        $money = $see ? EventMoney::figures($booking) : null;

        return view('event_bookings::show', ['booking' => $booking, 'money' => $money, 'dues' => $see ? EventDues::of($booking, $money, $business) : [], 'papers' => $see ? EventMoney::papers($booking) : collect(), 'rules' => $see ? EventRules::words(EventRules::ofBooking($booking, $business)) : [],
            'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key(), 'control' => $this->control($booking)]);
    }

    public function edit(EventBooking $eventBooking): View|RedirectResponse
    {
        return $eventBooking->isOpen() ? view('event_bookings::edit', $this->editing($eventBooking)) : redirect()->route('panel.event_bookings.show', $eventBooking)->with('error', __('event_bookings.errors.state', ['state' => $eventBooking->stateLabel()]));
    }

    /** First what would change, then ("sure") it is saved. */
    public function update(EventBookingRequest $request, EventBooking $eventBooking): Response
    {
        // The page of what would change stands at the address of the booking, so the form is named.
        $form = route('panel.event_bookings.edit', $eventBooking);

        if ($request->boolean('more')) {
            return $this->more($request)->setTargetUrl($form);
        }

        return $this->doing(function () use ($request, $eventBooking) {
            $by = (string) $request->user()->getKey();

            if (! $request->boolean('sure')) {
                $preview = Bookings::preview($eventBooking, $request->changes(), $by);
                // The form keeps what was typed, for this page only.
                $request->session()->now('_old_input', $request->except(['_token', '_method']));

                return response()->view('event_bookings::edit', $this->editing($eventBooking->refresh()) + ['preview' => $preview]);
            }

            Bookings::change($eventBooking, $request->changes(), $by);

            return redirect()->route('panel.event_bookings.show', $eventBooking)->with('success', __('event_bookings.done.changed'));
        }, $form);
    }

    public function book(Request $request, EventBooking $eventBooking): Response
    {
        return $this->doing(function () use ($request, $eventBooking) {
            Bookings::book($eventBooking, (string) $request->user()->getKey());

            return redirect()->route('panel.event_bookings.show', $eventBooking)->with('success', __('event_bookings.done.booked'));
        });
    }

    /** A date that is only held is let go; one that is booked is called off with its money (EventMoneyController::cancel). */
    public function release(Request $request, EventBooking $eventBooking): Response
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], [], (array) __('event_bookings.fields'))['reason'];

        return $this->doing(function () use ($request, $eventBooking, $reason) {
            Bookings::release($eventBooking, $reason, (string) $request->user()->getKey());

            return redirect()->route('panel.event_bookings.show', $eventBooking)->with('success', __('event_bookings.done.released'));
        });
    }

    /** What was agreed, for the customer: with sums and the rules as they stood that day. */
    public function sheet(EventBooking $eventBooking): View
    {
        $business = CurrentBusiness::get();
        $layout = PrintLayout::for($business, 'invoice', null, 'a4');
        $now = app()->getLocale();
        app()->setLocale($layout['language']);

        try {
            $rules = EventRules::words(EventRules::ofBooking($eventBooking, $business));
        } finally {
            app()->setLocale($now);
        }

        return view('event_bookings::sheet', $this->printed($eventBooking, $layout, 'title') + ['money' => EventMoney::figures($eventBooking), 'rules' => $rules]);
    }

    /** For the kitchen and the decorator: what, when, how many; no sum and no mobile. */
    public function kitchen(EventBooking $eventBooking): View
    {
        return view('event_bookings::kitchen', $this->printed($eventBooking, PrintLayout::for(CurrentBusiness::get(), 'invoice', null, 'a4'), 'kitchen'));
    }

    public function settings(): View
    {
        $set = EventSettings::of(CurrentBusiness::get());

        return view('event_bookings::settings', ['set' => $set, 'shut' => array_filter($set['shut'], fn ($w, $d) => $d >= EventBooking::today(), ARRAY_FILTER_USE_BOTH)]);
    }

    public function saveSettings(EventSettingsRequest $request): RedirectResponse
    {
        $v = $request->validated();
        EventSettings::save(CurrentBusiness::get(), ['outside_most' => filled($v['outside_most'] ?? null) ? (int) $v['outside_most'] : null, 'remind_days' => (int) ($v['remind_days'] ?? 0)]);

        return redirect()->route('panel.event_bookings.settings')->with('success', __('event_bookings.done.settings'));
    }

    public function shut(EventSettingsRequest $request): Response
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $open = ! empty($v['open']);
            EventSettings::setShut(CurrentBusiness::get(), $v['day'], $open ? null : (filled($v['words'] ?? null) ? $v['words'] : (string) __('event_bookings.settings.usual', [], 'bn')));

            return redirect()->route('panel.event_bookings.settings')->with('success', __('event_bookings.done.'.($open ? 'opened' : 'shut')));
        });
    }

    private function more(EventBookingRequest $request): RedirectResponse
    {
        return back()->withInput(['rows' => min(9, (int) $request->input('rows') + 2)] + $request->except(['more']));
    }

    /** @return array<string, mixed> what the form offers */
    private function choices(?EventBooking $booking = null): array
    {
        $business = CurrentBusiness::get();
        // One that is not offered any more stays on a booking that has it.
        $halls = Halls::all($business)->concat(array_filter([$booking?->hall]))->unique('id');
        $shifts = Shifts::all($business)->concat(array_filter([$booking?->shift]))->unique('id');

        return ['halls' => $halls->mapWithKeys(fn ($h) => [(string) $h->getKey() => $h->name.($h->guests_fit === null ? '' : ' ('.__('event_bookings.calendar.fits', ['n' => Display::number($h->guests_fit)]).')')])->all() + ['outside' => (string) __('event_bookings.outside')], 'shifts' => $shifts->mapWithKeys(fn ($s) => [(string) $s->getKey() => $s->name])->all(),
            'packages' => Packages::options($business), 'see' => Access::allows('service.events.money.view'), 'own' => Access::allows('service.events.money.manage'), 'take' => Access::allows('service.events.money.take'), 'rows' => (is_scalar(old('rows')) ? min(9, max(0, (int) old('rows'))) : 0) + ($booking === null ? 2 : 1)];
    }

    /** @return array<string, mixed> */
    private function editing(EventBooking $booking): array
    {
        $booking->load(['lines', 'party', 'hall', 'shift', 'operation']);

        return $this->choices($booking) + ['booking' => $booking, 'asked' => []];
    }

    /** @param array<string, mixed> $layout @return array<string, mixed> */
    private function printed(EventBooking $booking, array $layout, string $title): array
    {
        return ['layout' => $layout, 'paper' => 'a4', 'title' => __('event_bookings.sheet.'.$title, [], $layout['language']), 'docNumber' => $booking->load(['operation', 'party', 'hall', 'shift', 'lines'])->code(), 'docDate' => PrintLayout::num($layout, ($booking->booked_at ?? $booking->created_at)->setTimezone('Asia/Dhaka')->format('d-m-Y')), 'booking' => $booking];
    }

    /** The line on the Guest Control Order, for a social event with more guests than it speaks of. */
    private function control(EventBooking $booking): ?string
    {
        $n = (int) EventSettings::get('control_guests');

        return $booking->isOpen() && $booking->guests > $n && in_array($booking->occasion, EventBooking::SOCIAL, true) ? (string) __('event_bookings.control', ['n' => Display::number($n)]) : null;
    }

    private function day(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    private function words(Request $request): string
    {
        return mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
    }
}
