<?php

namespace App\Modules\TravelBookings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Requests\BookingRequest;
use App\Modules\TravelBookings\Requests\ChangeRequest;
use App\Modules\TravelBookings\Requests\PlanRequest;
use App\Modules\TravelBookings\Requests\StepRequest;
use App\Modules\TravelBookings\Requests\WhoRequest;
use App\Modules\TravelBookings\Support\BookingList;
use App\Modules\TravelBookings\Support\Bookings;
use App\Modules\TravelBookings\Support\BookingSettings;
use App\Modules\TravelBookings\Support\BookingText;
use App\Modules\TravelBookings\Support\Dues;
use App\Modules\TravelBookings\Support\Payments;
use App\Modules\Travellers\Models\Traveller;
use App\Modules\Travellers\Support\Travellers;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Modules\Vat\Support\VatSettings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M44.03 Bookings of a travel agency: the list, a new one, one booking and what is done with it. Added by hand (batch 27). */
class BookingController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $business = self::business();
        $state = in_array($request->query('state'), TravelBooking::STATES, true) ? (string) $request->query('state') : null;
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 80) : '';
        $group = self::groupOf($business, $request->query('group'));
        $bookings = BookingList::query($business, $group, $state, $search)->paginate((int) BookingSettings::get('per_page'))->withQueryString();

        return view('travel_bookings::index', [
            'bookings' => $bookings, 'money' => Payments::ofMany($bookings->items()), 'state' => $state, 'search' => $search, 'group' => $group, 'counts' => BookingList::counts($business, $group), 'groups' => BookingList::groups($business),
            'seats' => $group === null ? null : Groups::counts([$group])[(string) $group->getKey()], 'next' => $group?->state === TravelGroup::ACTIVE ? Bookings::nextInLine($group) : null, 'notIncome' => $group === null ? 0 : Payments::notIncome($group), 'open' => Groups::open($business)->count(),
        ]);
    }

    /** First the group with its free seats, then customer, people and money on one page. */
    public function create(Request $request): View
    {
        $business = self::business();
        $groups = Groups::open($business);
        $group = $groups->first(fn (TravelGroup $g) => (string) $g->getKey() === $request->query('group')) ?? ($groups->count() === 1 ? $groups->first() : null);
        $party = $request->query('party');

        return view('travel_bookings::create', [
            'groups' => $groups, 'group' => $group, 'seats' => Groups::counts($groups), 'accounts' => MoneyAccounts::options(), 'today' => BookingSettings::today(), 'limit' => DiscountLimits::limitFor($business, (string) $request->user()->getKey()),
            'party' => is_string($party) && Str::isUuid($party) ? Party::query()->where('status', Party::ACTIVE)->find($party) : null,
        ]);
    }

    public function store(BookingRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $booking = Bookings::make(self::business(), $request->values(), (string) $request->user()->getKey());
            // M44.06 (batch 28): the tick "agrees to SMS"; without it nothing is written.
            $request->boolean('sms_ok') && \App\Modules\TravelReminders\Support\Consents::set(self::business(), (string) $booking->party_id, true, (string) $request->user()->getKey());

            return redirect()->route('panel.travel_bookings.show', $booking)->with('success', __('travel_bookings.done.'.($booking->state === TravelBooking::WAITING ? 'waits' : 'made'), ['code' => Display::digits($booking->number())]));
        }, route('panel.travel_bookings.create', ['group' => $request->validated('group_id')]));
    }

    public function show(TravelBooking $booking): View
    {
        $business = self::business();
        $booking->load(['operation', 'group.package', 'group.operation', 'party', 'dues', 'lines.traveller', 'creator:id,name']);
        $money = Payments::of($booking);
        $names = Access::allows('service.travel.traveller.view');
        $settings = TravelSettings::of($business);

        return view('travel_bookings::show', [
            'booking' => $booking, 'money' => $money, 'out' => $booking->allLines()->where('state', 'out')->with('traveller')->get(), 'accounts' => MoneyAccounts::options(), 'today' => BookingSettings::today(),
            'vouchers' => Payments::all($booking)->with(['lines.account', 'creator:id,name'])->orderByDesc('voucher_date')->orderByDesc('created_at')->get(),
            'names' => $names, 'travellers' => $names ? self::travellers($booking) : [], 'papers' => $names ? $booking->lines->filter(fn ($l) => $l->traveller !== null)->mapWithKeys(fn ($l) => [(string) $l->getKey() => Travellers::lacking($l->traveller, $booking->group, $settings)])->all() : [],
            'seats' => Groups::counts([$booking->group])[(string) $booking->group_id], 'next' => $booking->state === TravelBooking::WAITING ? Bookings::nextInLine($booking->group) : null, 'tooLate' => Dues::tooLate($money['rows'], $booking->group->departs_on->toDateString()),
            'blocked' => VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? __('vouchers.owner_must_reverse') : null, 'reason' => VoucherSettings::range('reason'), 'vat' => VatSettings::own($business)['enabled'],
            'text' => BookingText::state($business, $booking, $money), 'mobile' => Access::allows('service.travel.booking.manage') || Access::allows('service.travel.money.receive') ? $booking->party?->mobile : null,
        ]);
    }

    /** People, prices, discount or the group; ?group= shows the prices of another one. */
    public function edit(Request $request, TravelBooking $booking): View|RedirectResponse
    {
        if (! $booking->isOpen()) {
            return redirect()->route('panel.travel_bookings.show', $booking)->with('error', __('travel_bookings.errors.state', ['state' => $booking->stateLabel()]));
        }

        $business = self::business();
        $booking->load(['operation', 'group.prices', 'party', 'lines.traveller']);
        $groups = Groups::open($business)->push($booking->group)->unique('id');

        return view('travel_bookings::edit', ['booking' => $booking, 'groups' => $groups, 'group' => $groups->first(fn (TravelGroup $g) => (string) $g->getKey() === $request->query('group')) ?? $booking->group, 'seats' => Groups::counts($groups), 'names' => Access::allows('service.travel.traveller.view'), 'limit' => DiscountLimits::limitFor($business, (string) $request->user()->getKey())]);
    }

    /** What the change would make: the sum, what is paid, and the instalments before and after. */
    public function review(ChangeRequest $request, TravelBooking $booking): View|RedirectResponse
    {
        return $this->doing(function () use ($request, $booking) {
            $draft = Bookings::draft($booking->load(['operation', 'group', 'party']), $request->values());

            if (! $draft['changed']) {
                return redirect()->route('panel.travel_bookings.show', $booking)->with('success', __('travel_bookings.done.same'));
            }

            return view('travel_bookings::review', ['booking' => $booking, 'draft' => $draft, 'sent' => $request->safe()->except('seen'), 'names' => Access::allows('service.travel.traveller.view')]);
        }, route('panel.travel_bookings.edit', [$booking, 'group' => $request->validated('group_id')]));
    }

    public function update(ChangeRequest $request, TravelBooking $booking): RedirectResponse
    {
        return $this->doing(function () use ($request, $booking) {
            Bookings::change($booking, $request->values(), (string) $request->validated('seen'), (string) $request->user()->getKey());

            return redirect()->route('panel.travel_bookings.show', $booking)->with('success', __('travel_bookings.done.changed'));
        }, route('panel.travel_bookings.edit', [$booking, 'group' => $request->validated('group_id')]));
    }

    public function who(WhoRequest $request, TravelBooking $booking): RedirectResponse
    {
        abort_unless(Access::allows('service.travel.traveller.view'), 403);

        return $this->doing(function () use ($request, $booking) {
            Bookings::name($booking, (array) $request->validated('who'), (string) $request->user()->getKey());

            return redirect()->to(route('panel.travel_bookings.show', $booking).'#who')->with('success', __('travel_bookings.done.named'));
        }, route('panel.travel_bookings.show', $booking).'#who');
    }

    public function seat(StepRequest $request, TravelBooking $booking): RedirectResponse
    {
        return $this->doing(function () use ($request, $booking) {
            Bookings::seat($booking, (bool) $request->validated('seat_over'), (string) $request->user()->getKey());

            return redirect()->route('panel.travel_bookings.show', $booking)->with('success', __('travel_bookings.done.seated'));
        }, route('panel.travel_bookings.show', $booking).'#seat', fn (string $f) => 'seat_over');
    }

    public function cancel(StepRequest $request, TravelBooking $booking): RedirectResponse
    {
        return $this->doing(function () use ($request, $booking) {
            Bookings::cancel($booking, $request->text('why'), (string) $request->user()->getKey());
            $held = Payments::of($booking->refresh())['held'];

            return redirect()->route('panel.travel_bookings.show', $booking)->with('success', __($held > 0 ? 'travel_bookings.done.cancelled_held' : 'travel_bookings.done.cancelled', ['amount' => Money::show($held)]));
        }, route('panel.travel_bookings.show', $booking).'#cancel', fn (string $f) => 'cancel_why');
    }

    public function dues(TravelBooking $booking): View|RedirectResponse
    {
        if ($booking->state === TravelBooking::CANCELLED) {
            return redirect()->route('panel.travel_bookings.show', $booking)->with('error', __('travel_bookings.errors.state', ['state' => $booking->stateLabel()]));
        }

        $booking->load(['operation', 'group', 'party', 'dues']);

        return view('travel_bookings::dues', ['booking' => $booking, 'money' => Payments::of($booking), 'today' => BookingSettings::today()]);
    }

    public function saveDues(PlanRequest $request, TravelBooking $booking): RedirectResponse
    {
        return $this->doing(function () use ($request, $booking) {
            Dues::change($booking, $request->plan(), (string) $request->user()->getKey());

            return redirect()->to(route('panel.travel_bookings.show', $booking).'#dues')->with('success', __('travel_bookings.done.dues'));
        }, route('panel.travel_bookings.dues', $booking), fn (string $f) => preg_replace('/^(rows\.\d+)\.paisa$/', '$1.amount', $f) ?? $f);
    }

    /** The booking form on paper: who, prices, instalments, the terms of the package and places to sign. */
    public function paper(Request $request, TravelBooking $booking): View
    {
        $business = self::business();
        $papers = (array) BookingSettings::get('papers');
        $paper = in_array($request->query('paper'), $papers, true) ? (string) $request->query('paper') : (string) BookingSettings::get('paper');
        $booking->load(['operation', 'group.package', 'party', 'dues', 'lines.traveller']);

        return view('travel_bookings::print.form', [
            'layout' => PrintLayout::for($business, 'receipt', null, $paper), 'title' => __('travel_bookings.paper.title', [], PrintLayout::for($business, 'receipt', null, $paper)['language']), 'docNumber' => $booking->number(), 'docDate' => $booking->created_at->setTimezone('Asia/Dhaka')->format('d/m/Y'),
            'booking' => $booking, 'money' => Payments::of($booking), 'paper' => $paper, 'papers' => $papers, 'names' => Access::allows('service.travel.traveller.view'), 'vat' => VatSettings::own($business)['enabled'],
            'licences' => array_values(array_filter(array_map(fn (string $k) => TravelSettings::licenceText($business, $k), TravelSettings::neededFor((string) $booking->group->package?->kind)))),
            'paidRows' => Payments::live($booking)->where('voucher_type', 'travel_receipt')->orderBy('voucher_date')->orderBy('created_at')->get(),
        ]);
    }

    // ------------------------------------------------------------------ steps

    /** Travellers to choose from: those this customer books for first, then those of nobody. @return array<string, string> */
    private static function travellers(TravelBooking $booking): array
    {
        $chosen = $booking->lines->pluck('traveller_id')->filter()->all();

        return Traveller::query()->where(fn ($q) => $q->where(fn ($a) => $a->active()->where(fn ($p) => $p->where('party_id', $booking->party_id)->orWhereNull('party_id')))->orWhereIn('id', $chosen))
            ->orderByRaw('party_id is null')->orderBy('name')->limit(300)->get()->mapWithKeys(fn (Traveller $t) => [(string) $t->getKey() => $t->label()])->all();
    }

    private static function groupOf(Business $business, mixed $id): ?TravelGroup
    {
        return is_string($id) && Str::isUuid($id) ? TravelGroup::query()->where('business_id', $business->getKey())->with('operation')->find($id) : null;
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }
}
