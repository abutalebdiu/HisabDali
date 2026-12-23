<?php

namespace App\Modules\Rentals\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Drivers\Models\Driver;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Models\RentalCharge;
use App\Modules\Rentals\Requests\ChargesRequest;
use App\Modules\Rentals\Requests\RentalRequest;
use App\Modules\Rentals\Requests\StepRequest;
use App\Modules\Rentals\Support\Bookings;
use App\Modules\Rentals\Support\Charges;
use App\Modules\Rentals\Support\Profit;
use App\Modules\Rentals\Support\Rates;
use App\Modules\Rentals\Support\RentalBooks;
use App\Modules\Rentals\Support\RentalList;
use App\Modules\Rentals\Support\RentalMoney;
use App\Modules\Rentals\Support\RentalSettings;
use App\Modules\Rentals\Support\RentalText;
use App\Modules\Rentals\Support\RentalWords;
use App\Modules\Rentals\Support\VehicleDays;
use App\Modules\Rentals\Support\Warnings;
use App\Modules\Vat\Support\VatSettings;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M39.01 Bookings of vehicles: the list, which vehicles are free, one booking and what is done with it. Added by hand (batch 24). */
class RentalController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $id = (string) CurrentBusiness::id();
        $state = in_array($request->query('state'), RentalList::STATES, true) ? (string) $request->query('state') : null;
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 80) : '';
        $rentals = RentalList::query($id, $state, $search)->paginate((int) RentalSettings::get('per_page'))->withQueryString();
        // The first page without a filter begins with what has to be done today.
        $today = $state === null && $search === '' && $rentals->onFirstPage() ? RentalList::today($id) : [];
        $all = collect($today)->flatten(1)->merge($rentals->items())->unique(fn (Rental $r) => (string) $r->getKey());

        return view('rentals::rentals.index', ['rentals' => $rentals, 'today' => $today, 'money' => RentalMoney::ofMany($all), 'counts' => RentalList::counts($id), 'state' => $state, 'search' => $search, 'vehicles' => Vehicles::query($id)->count(), 'hasRates' => Rates::all($id) !== []]);
    }

    /** Which vehicle is taken when: seven days, or one day with its hours. */
    public function calendar(Request $request): View
    {
        $business = CurrentBusiness::get();
        $view = $request->query('view') === 'day' ? 'day' : 'week';
        $from = CarbonImmutable::parse(self::dayOf($request->query('from')), 'Asia/Dhaka');
        $days = $view === 'day' ? 1 : (int) RentalSettings::get('calendar_days');
        $to = $from->addDays($days);
        $vehicles = Vehicles::query($business)->orderBy('assets.code')->paginate(50)->withQueryString();

        return view('rentals::rentals.calendar', ['view' => $view, 'from' => $from, 'days' => collect(range(0, $days - 1))->map(fn (int $i) => $from->addDays($i)), 'vehicles' => $vehicles, 'taken' => VehicleDays::between((string) $business->getKey(), $from->utc(), $to->utc()), 'step' => $days, 'today' => RentalSettings::today()]);
    }

    /** First the time, then one of the vehicles that are free with what it costs, then the rest. */
    public function create(Request $request): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        [$from, $to, $wrong] = self::times($request);
        $settings = RentalSettings::of($business);
        $asset = $request->query('asset');
        $vehicle = $from !== null && is_string($asset) && Str::isUuid($asset) ? Vehicles::query($business)->find($asset) : null;
        $data = ['from' => $from, 'to' => $to, 'wrong' => $wrong, 'settings' => $settings, 'quick' => self::quick()];

        if ($vehicle === null) {
            $rates = Rates::all((string) $business->getKey());
            $free = $from === null ? null : VehicleDays::free($business, $from, $to);

            return view('rentals::rentals.create', $data + ['free' => $free, 'all' => Vehicles::query($business)->count(), 'wanted' => is_string($asset) && Str::isUuid($asset) ? $asset : null, 'prices' => ($free ?? collect())->mapWithKeys(fn (Asset $v) => [(string) $v->getKey() => Rates::propose(Rates::for((string) $business->getKey(), (string) $v->getKey(), $rates), $from, $to, $settings)])->all()]);
        }

        return view('rentals::rentals.create', $data + ['vehicle' => $vehicle, 'start' => Rates::propose(Rates::for((string) $business->getKey(), (string) $vehicle->getKey()), $from, $to, $settings), 'drivers' => self::drivers($business), 'warnings' => Warnings::of($business, $vehicle, $from, $to),
            'clash' => VehicleDays::clash((string) $vehicle->getKey(), $from, $to, (int) $settings['gap_minutes'])]);
    }

    public function store(RentalRequest $request): RedirectResponse
    {
        $data = $request->values();
        $back = route('panel.rentals.create', ['from_at' => $request->input('from_at'), 'to_at' => $request->input('to_at'), 'asset' => $data['asset_id']]);

        return $this->doing(function () use ($request, $data) {
            $rental = Bookings::make(CurrentBusiness::get(), $data, (string) $request->user()->getKey());

            return redirect()->route('panel.rentals.show', $rental)->with('success', __($rental->wasRecentlyCreated ? 'rentals.done.made' : 'rentals.done.before', ['code' => Display::digits($rental->code())]));
        }, $back, fn (string $f) => $f);
    }

    public function show(Rental $rental): View
    {
        $business = CurrentBusiness::get();
        $rental->load(['operation', 'asset', 'party', 'driver.party', 'charges', 'invoice', 'creator:id,name', 'papersSeer:id,name']);
        $open = in_array($rental->state, Rental::HOLDS, true);
        $canCost = Access::allows('core.ledger.expense.create') && Access::allows('transport.rental.booking.manage') && $rental->state !== Rental::CANCELLED;

        return view('rentals::rentals.show', [
            'rental' => $rental, 'money' => RentalMoney::of($rental), 'settings' => RentalSettings::of($business),
            'warnings' => $open && $rental->asset ? Warnings::of($business, $rental->asset, $rental->out_at ?? $rental->from_at, $rental->to_at, $rental->driver, (string) $rental->getKey()) : [],
            'vouchers' => RentalBooks::all($rental)->with(['lines.account', 'creator:id,name'])->orderByDesc('voucher_date')->orderByDesc('created_at')->get(),
            'accounts' => MoneyAccounts::options(), 'profit' => Profit::of($rental), 'costs' => Access::allows('core.ledger.expense.view') ? Profit::costs($rental) : null,
            'headings' => $canCost ? CategoryVouchers::categoryOptions('expense') : [], 'today' => RentalSettings::today(), 'text' => RentalText::of($business, $rental),
            'blocked' => VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? __('vouchers.owner_must_reverse') : null, 'reason' => VoucherSettings::range('reason'),
            'vat' => VatSettings::own($business)['enabled'], 'kinds' => collect(RentalCharge::KINDS)->mapWithKeys(fn (string $k) => [$k => __('rentals.kinds.'.$k)])->all(),
        ]);
    }

    public function edit(Rental $rental): View|RedirectResponse
    {
        if ($rental->state !== Rental::PLANNED) {
            return redirect()->route('panel.rentals.show', $rental)->with('error', __('rentals.errors.state', ['state' => RentalWords::state($rental->state)]));
        }

        $business = CurrentBusiness::get();
        $rental->load(['operation', 'asset', 'party', 'driver.party']);
        $vehicles = Vehicles::query($business)->orderBy('assets.code')->get()->push($rental->asset)->unique('id');

        return view('rentals::rentals.edit', ['rental' => $rental, 'vehicles' => $vehicles->mapWithKeys(fn (Asset $v) => [(string) $v->getKey() => Vehicles::label($v)])->all(), 'drivers' => self::drivers($business, $rental->driver), 'settings' => RentalSettings::of($business)]);
    }

    public function update(RentalRequest $request, Rental $rental): RedirectResponse
    {
        return $this->doing(function () use ($request, $rental) {
            Bookings::change($rental, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.rentals.show', $rental)->with('success', __('rentals.done.changed'));
        }, route('panel.rentals.edit', $rental), fn (string $f) => $f);
    }

    public function prolong(StepRequest $request, Rental $rental): RedirectResponse
    {
        return $this->step($request, $rental, function () use ($request, $rental) {
            $km = $request->validated('prolong_km');
            Bookings::prolong($rental, RentalRequest::moment($request->text('to_at')), $request->paisa('rent'), blank($km) ? null : (int) $km, (string) $request->user()->getKey());

            return 'prolonged';
        });
    }

    public function cancel(StepRequest $request, Rental $rental): RedirectResponse
    {
        // Giving money back needs its own right; without it the booking is called off and the money waits for somebody who may.
        $now = (bool) $request->validated('cancel_now');
        abort_if($now && ! Access::allows('transport.rental.deposit.return'), 403);

        return $this->step($request, $rental, function () use ($request, $rental, $now) {
            Bookings::cancel($rental, ['reason' => $request->text('reason'), 'keep' => $request->paisa('keep') ?? 0, 'now' => $now, 'account_id' => $request->text('account'), 'day' => $request->text('day'), 'key' => $request->text('key')], (string) $request->user()->getKey());

            return 'cancelled';
        });
    }

    public function charges(ChargesRequest $request, Rental $rental): RedirectResponse
    {
        return $this->doing(function () use ($request, $rental) {
            Charges::put($rental, 'hand', $request->lines(), (string) $request->user()->getKey());

            return redirect()->to(route('panel.rentals.show', $rental).'#charges')->with('success', __('rentals.done.charges'));
        }, route('panel.rentals.show', $rental).'#charges', fn (string $f) => 'charges');
    }

    // ------------------------------------------------------------------ steps

    /** @param \Closure(): string $do gives the key of rentals.done */
    private function step(StepRequest $request, Rental $rental, \Closure $do): RedirectResponse
    {
        return $this->doing(fn () => redirect()->route('panel.rentals.show', $rental)->with('success', __('rentals.done.'.$do())), route('panel.rentals.show', $rental).'#'.$request->form(),
            fn (string $f) => $request->box($f === 'account_id' ? 'account' : $f));
    }

    /** From the address: [from, to, words of what is wrong]. @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable, 2: ?string} */
    private static function times(Request $request): array
    {
        $typed = array_map(fn (string $f) => is_string($request->query($f)) ? trim((string) BanglaInput::digits($request->query($f))) : '', RentalRequest::TIMES);

        if ($typed === ['', '']) {
            return [null, null, null];
        }

        foreach ($typed as $one) {
            if (preg_match('/^20\d{2}-\d{2}-\d{2}T\d{2}:\d{2}$/', $one) !== 1 || CarbonImmutable::createFromFormat('Y-m-d\TH:i', $one)->format('Y-m-d\TH:i') !== $one) {
                return [null, null, (string) __('rentals.errors.time')];
            }
        }

        [$from, $to] = array_map(RentalRequest::moment(...), $typed);

        return match (true) {
            $to->lessThanOrEqualTo($from) => [null, null, (string) __('rentals.errors.time_order')],
            $from->diffInDays($to) > (int) RentalSettings::get('longest_days') => [null, null, (string) __('rentals.errors.too_long', ['days' => Display::number((int) RentalSettings::get('longest_days'))])],
            default => [$from, $to, null],
        };
    }

    /** Times most bookings have, one press each. @return list<array{label: string, from: string, to: string}> */
    private static function quick(): array
    {
        $day = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $out = [];

        foreach (['today' => [$day, 1], 'tomorrow' => [$day->addDay(), 1], 'two_days' => [$day->addDay(), 2]] as $key => [$first, $days]) {
            $out[] = ['label' => (string) __('rentals.quick.'.$key), 'from' => $first->setTime(8, 0)->format('Y-m-d\TH:i'), 'to' => $first->addDays($days - 1)->setTime(20, 0)->format('Y-m-d\TH:i')];
        }

        return $out;
    }

    /** Drivers who work here now. @return array<string, string> */
    private static function drivers(Business $business, ?Driver $keep = null): array
    {
        return Driver::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Driver::ACTIVE)->with('party')->get()->push($keep)->filter()->unique('id')
            ->sortBy(fn (Driver $d) => $d->displayName())->mapWithKeys(fn (Driver $d) => [(string) $d->getKey() => $d->displayName()])->all();
    }

    private static function dayOf(mixed $given): string
    {
        $day = is_string($given) ? trim((string) BanglaInput::digits($given)) : '';

        return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : RentalSettings::today();
    }
}
