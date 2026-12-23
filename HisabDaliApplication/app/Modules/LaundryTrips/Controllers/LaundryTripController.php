<?php

namespace App\Modules\LaundryTrips\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryPrices\Support\LaundryWords;
use App\Modules\LaundryTrips\Models\LaundryArea;
use App\Modules\LaundryTrips\Models\LaundryTrip;
use App\Modules\LaundryTrips\Requests\TripRequest;
use App\Modules\LaundryTrips\Requests\TripStepRequest;
use App\Modules\LaundryTrips\Support\TripMoney;
use App\Modules\LaundryTrips\Support\Trips;
use App\Modules\LaundryWork\Controllers\Refuses;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonPackages\Support\Buyers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M43.04 Fetching and bringing: the day, the sheet of one person, a new trip, its steps. Added by hand (batch 27). */
class LaundryTripController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $day = self::day($request->query('day'));
        $today = LaundryWords::today();
        $full = fn ($q) => $q->with(['order.operation', 'area'])->orderBy('sort')->orderBy('no')->limit(400)->get();
        $trips = $full(Trips::query($business)->where('day', $day));

        return view('laundry_trips::trips.index', [
            'day' => $day, 'today' => $today, 'people' => self::byPerson($trips), 'earlier' => $day === $today ? $full(Trips::query($business)->whereIn('state', LaundryTrip::OPEN)->where('day', '<', $today)) : collect(),
            'may' => Access::allows('service.laundry.trip.manage'), 'due' => self::due($business, $trips), 'money' => Access::allows('service.laundry.bill.view') ? TripMoney::open($business)->count() : 0,
        ]);
    }

    /** The stops of one person on one day, to go by on the phone; ?print=1 on paper. */
    public function sheet(Request $request): View
    {
        $business = CurrentBusiness::get();
        $day = self::day($request->query('day'));
        $all = Trips::query($business)->where('day', $day)->where('state', '!=', LaundryTrip::CANCELLED)->with(['order.operation', 'order.pieces', 'area'])->orderBy('sort')->orderBy('no')->limit(400)->get();
        // Without a name: my own stops, else those of the first person.
        $mine = 'm:'.CurrentBusiness::membership()?->getKey();
        $who = is_string($request->query('who')) ? $request->query('who') : ($all->contains(fn (LaundryTrip $t) => $t->who() === $mine) ? $mine : (string) $all->map(fn (LaundryTrip $t) => $t->who())->filter()->first());
        $trips = $all->filter(fn (LaundryTrip $t) => $t->who() === $who)->values();

        return view($request->boolean('print') ? 'laundry_trips::trips.print' : 'laundry_trips::trips.sheet', [
            'business' => $business, 'day' => $day, 'today' => LaundryWords::today(), 'who' => $who, 'trips' => $trips, 'name' => $trips->last()?->worker_name, 'people' => self::byPerson($all),
            'may' => Access::allows('service.laundry.trip.manage'), 'due' => self::due($business, $trips), 'hand' => $who === '' ? 0 : TripMoney::hand($business, $who), 'sees' => self::sees($day),
        ]);
    }

    public function sort(Request $request): RedirectResponse
    {
        $places = array_map(fn ($n) => (int) BanglaInput::digits($n), array_filter((array) $request->input('place'), is_string(...)));
        Trips::sort(CurrentBusiness::get(), $places);

        return redirect()->route('panel.laundry_trips.sheet', ['day' => self::day($request->input('day')), 'who' => is_string($request->input('who')) ? $request->input('who') : ''])->with('success', __('laundry_trips.done.sorted'));
    }

    /** ?kind=fetch|bring, ?order=, ?party=, ?q= looks for a customer. */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $id = fn (string $key) => Str::isUuid(old($key.'_id', $request->query($key))) ? (string) old($key.'_id', $request->query($key)) : null;
        $order = $id('order') === null ? null : LaundryOrder::query()->with('party')->find($id('order'));
        $kind = $order !== null || old('kind', $request->query('kind')) === LaundryTrip::BRING ? LaundryTrip::BRING : LaundryTrip::FETCH;
        $party = $id('party') === null ? null : Party::query()->where('status', Party::ACTIVE)->find($id('party'));
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        // The address clothes were fetched from is the first guess for the way back.
        $address = $order === null ? $party?->address : (Trips::query($business)->where('order_id', $order->getKey())->whereNotNull('address')->latest('created_at')->value('address') ?? $order->party?->address);

        return view('laundry_trips::trips.create', $this->choices($business, null) + [
            'trip' => null, 'kind' => $kind, 'order' => $order, 'party' => $party, 'q' => $words, 'found' => $words === '' ? null : Buyers::search($business, $words)->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => Buyers::shown($p)])->all(),
            'orders' => $kind === LaundryTrip::BRING ? $this->orders($business, $order) : [], 'address' => $address, 'key' => (string) old('key', Str::uuid()), 'day' => LaundryWords::today(),
        ]);
    }

    public function store(TripRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $trip = Trips::ask(CurrentBusiness::get(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.laundry_trips.show', $trip)->with('success', __('laundry_trips.done.asked', ['number' => $trip->number(), 'day' => LaundryWords::day($trip->day)]));
        });
    }

    public function show(LaundryTrip $trip): View
    {
        $business = CurrentBusiness::get();
        $trip->load(['order.operation', 'order.pieces.garment', 'order.pieces.line.garment', 'order.pieces.line.work', 'area', 'party', 'receipts.voucher', 'receipts.receiver:id,name', 'creator:id,name']);

        return view('laundry_trips::trips.show', [
            'trip' => $trip, 'may' => Access::allows('service.laundry.trip.manage'), 'sees' => self::sees($trip->dayText()), 'today' => LaundryWords::today(),
            'due' => self::due($business, collect([$trip])), 'pieces' => $trip->isFetch() ? collect() : Trips::toHand($trip),
        ]);
    }

    public function edit(LaundryTrip $trip): View|RedirectResponse
    {
        if (! $trip->isOpen()) {
            return redirect()->route('panel.laundry_trips.show', $trip)->with('error', __('laundry_trips.errors.state', ['number' => $trip->number(), 'state' => __('laundry_trips.states.'.$trip->state)]));
        }

        return view('laundry_trips::trips.edit', $this->choices(CurrentBusiness::get(), $trip) + ['trip' => $trip->load(['order', 'party']), 'kind' => $trip->kind, 'order' => $trip->order, 'party' => $trip->party, 'address' => $trip->address, 'day' => $trip->dayText()]);
    }

    public function update(TripRequest $request, LaundryTrip $trip): RedirectResponse
    {
        return $this->doing(function () use ($request, $trip) {
            Trips::change($trip, $request->values());

            return redirect()->route('panel.laundry_trips.show', $trip)->with('success', __('laundry_trips.done.changed'));
        });
    }

    public function step(TripStepRequest $request, LaundryTrip $trip, string $step): RedirectResponse
    {
        $by = (string) $request->user()->getKey();

        return $this->doing(function () use ($request, $trip, $step, $by) {
            $row = match ($step) {
                'start' => Trips::start($trip), 'not_home' => Trips::notHome($trip), 'again' => Trips::again($trip, (string) $request->validated('day')), 'fetched' => Trips::fetched($trip, $by),
                'brought' => Trips::brought($trip, array_values((array) $request->validated('pieces')), $request->validated('person'), $request->taken(), $by),
                'cancel' => Trips::cancel($trip, $request->validated('reason')), 'back' => Trips::back($trip, $by),
            };
            $words = __('laundry_trips.done.'.$step, ['number' => $row->number(), 'name' => $row->name(), 'day' => LaundryWords::day($row->day)]);

            // Fetched: on to the order, for whoever may write one.
            if ($step === 'fetched' && Access::allows('service.laundry.order.create')) {
                return redirect()->route('panel.laundry_orders.create', array_filter(['trip' => $row->getKey(), 'party' => $row->party_id]))->with('success', $words);
            }

            $to = match ($request->validated('to')) {
                'sheet' => route('panel.laundry_trips.sheet', ['day' => $row->dayText(), 'who' => $row->who()]).'#t-'.$row->getKey(), 'day' => route('panel.laundry_trips.index', ['day' => $row->dayText()]).'#t-'.$row->getKey(), default => route('panel.laundry_trips.show', $row),
            };

            return redirect()->to($to)->with('success', $words);
        });
    }

    // ------------------------------------------------------------------- insides

    /** Where somebody lives is for the day of the trip; whoever plans the trips sees it before and after. */
    public static function sees(string $day): bool
    {
        return $day === LaundryWords::today() || Access::allows('service.laundry.trip.manage');
    }

    private static function day(mixed $given): string
    {
        $day = is_string($given) ? trim((string) BanglaInput::digits($given)) : '';

        return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : LaundryWords::today();
    }

    /** @return array<string, Collection<int, LaundryTrip>> "p:…" / "m:…" / "" => trips; nobody yet first */
    private static function byPerson($trips): array
    {
        return $trips->groupBy(fn (LaundryTrip $t) => $t->who())->sortKeys()->all();
    }

    /** What the customer still has to pay, by order: for the person at the door. @return array<string, int> */
    private static function due(Business $business, $trips): array
    {
        $orders = $trips->filter(fn (LaundryTrip $t) => ! $t->isFetch() && $t->isOpen())->pluck('order')->filter()->unique('id');

        return array_map(fn (array $f) => $f['due'], Bills::figuresOf($business, $orders));
    }

    /** @return array{areas: array<string, string>, people: array<string, string>, allArea: bool} */
    private function choices(Business $business, ?LaundryTrip $trip): array
    {
        $areas = LaundryArea::query()->where(fn ($q) => $q->where('active', true)->when($trip?->area_id, fn ($w, $id) => $w->orWhere('id', $id)))->orderBy('sort')->orderBy('name')->get();
        $people = Trips::people($business);
        $trip !== null && $trip->who() !== '' && $people += [$trip->who() => (string) $trip->worker_name];

        return ['people' => $people, 'areas' => $areas->mapWithKeys(fn (LaundryArea $a) => [(string) $a->getKey() => $a->name.' · ৳'.Display::money($a->fee).($a->free_from === null ? '' : ' ('.__('laundry_trips.free_from', ['sum' => '৳'.Display::money($a->free_from)]).')')])->all(), 'allArea' => $areas->isNotEmpty()];
    }

    /** Orders that can be brought: ready first, without a trip that is still open. @return array<string, string> */
    private function orders(Business $business, ?LaundryOrder $keep): array
    {
        return LaundryOrder::query()->whereIn('state', LaundryOrder::OPEN)
            ->whereNotIn('id', Trips::query($business)->where('kind', LaundryTrip::BRING)->whereIn('state', LaundryTrip::OPEN)->whereNotNull('order_id')->select('order_id'))
            ->orderByRaw("state = 'ready' DESC")->orderBy('due_on')->orderBy('serial')->limit(200)->get()->when($keep !== null && $keep->isOpen(), fn ($c) => $c->push($keep)->unique('id'))
            ->mapWithKeys(fn (LaundryOrder $o) => [(string) $o->getKey() => $o->number().' · '.$o->name().' · '.($o->state === LaundryOrder::READY ? __('laundry_work.states.ready') : $o->dueText())])->all();
    }
}
