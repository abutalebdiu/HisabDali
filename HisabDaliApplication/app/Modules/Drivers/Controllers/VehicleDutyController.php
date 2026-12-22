<?php

namespace App\Modules\Drivers\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Requests\DutyEndRequest;
use App\Modules\Drivers\Requests\SubstituteRequest;
use App\Modules\Drivers\Requests\VehicleDutyRequest;
use App\Modules\Drivers\Support\DriverException;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vehicles\Support\VehicleSettings;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M37.03 Who drives which vehicle: the week, the list, giving, changing from a day on, ending, and substitutes. Added by hand (batch 21). */
class VehicleDutyController extends Controller
{
    /** The week of a day, Saturday to Friday. */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = Drivers::today();
        $from = $this->saturday($this->day($request->query('from')) ?? $today);
        $to = $from->addDays(6);
        $week = Duties::week((string) $business->getKey(), $from->toDateString(), $to->toDateString());
        $driving = collect($week)->flatten(1)->unique(fn (VehicleDuty $d) => $d->getKey());
        $ids = $driving->pluck('asset_id')->map(fn ($id) => (string) $id)->unique()->all();
        // Vehicles in use now, and one sold since that was driven in that week.
        $vehicles = Asset::query()->ofType(Vehicles::TYPE)->where(fn ($q) => $q->where('status', Asset::ACTIVE)->orWhereIn('id', $ids))->orderBy('name')->orderBy('code')->paginate((int) VehicleSettings::get('per_page'))->withQueryString();
        $byVehicle = [];

        foreach ($week as $day => $duties) {
            foreach ($duties as $duty) {
                $byVehicle[(string) $duty->asset_id][$day][] = $duty;
            }
        }

        // What is not right today, or on the first day of a later week.
        $day = $today >= $from->toDateString() && $today <= $to->toDateString() ? $today : $from->toDateString();
        $warnings = $to->toDateString() < $today ? [] : collect(Duties::warningsOf($business, $driving->whereIn('asset_id', $vehicles->getCollection()->modelKeys()), $day))->flatten()->unique()->values()->all();

        return view('drivers::duties.week', ['vehicles' => $vehicles, 'byVehicle' => $byVehicle, 'days' => array_keys($week), 'from' => $from, 'to' => $to, 'today' => $today, 'warnings' => $warnings]);
    }

    public function list(Request $request): View
    {
        $today = Drivers::today();
        $past = $request->boolean('past');
        $duties = VehicleDuty::query()->when(! $past, fn ($q) => $q->where(fn ($k) => $k->whereNull('to_on')->orWhere('to_on', '>=', $today)))
            ->with(['vehicle', 'driver.party', 'replaces.driver.party'])->join('assets', 'assets.id', '=', 'vehicle_duties.asset_id')->orderBy('assets.name')->orderByDesc('vehicle_duties.from_on')->orderBy('vehicle_duties.id')->select('vehicle_duties.*')
            ->paginate((int) VehicleSettings::get('per_page'))->withQueryString();

        return view('drivers::duties.list', ['duties' => $duties, 'past' => $past, 'warnings' => Duties::warningsOf(CurrentBusiness::get(), $duties->getCollection()->filter(fn (VehicleDuty $d) => $d->to_on === null || $d->to_on->toDateString() >= $today), $today)]);
    }

    public function show(VehicleDuty $duty): View
    {
        $duty->load(['vehicle', 'driver.party', 'replaces.driver.party', 'replaces.vehicle', 'substitutes.driver.party', 'substitutes.vehicle', 'creator']);
        $today = Drivers::today();

        return view('drivers::duties.show', ['duty' => $duty, 'today' => $today, 'over' => $duty->to_on !== null && $duty->to_on->toDateString() < $today, 'warnings' => Duties::warnings($duty->vehicle, $duty->driver, max($today, $duty->from_on->toDateString()))] + $this->choices($duty));
    }

    public function create(Request $request): View
    {
        $given = fn (string $key) => is_string($request->query($key)) && \Illuminate\Support\Str::isUuid($request->query($key)) ? $request->query($key) : null;
        $duty = (new VehicleDuty)->forceFill(['asset_id' => $given('asset_id'), 'driver_id' => $given('driver_id'), 'from_on' => $this->day($request->query('from_on')) ?? Drivers::today()]);

        return view('drivers::duties.create', ['duty' => $duty] + $this->choices($duty));
    }

    public function store(VehicleDutyRequest $request): RedirectResponse
    {
        try {
            $duty = Duties::give(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());
        } catch (DriverException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $this->done('given', $duty);
    }

    public function change(VehicleDutyRequest $request, VehicleDuty $duty): RedirectResponse
    {
        try {
            $new = Duties::change($duty, $request->details(), (string) $request->user()->getKey());
        } catch (DriverException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $this->done('changed', $new);
    }

    public function end(DutyEndRequest $request, VehicleDuty $duty): RedirectResponse
    {
        $day = (string) $request->validated('day');
        $gone = $day < $duty->from_on->toDateString();

        try {
            Duties::end($duty, $day);
        } catch (DriverException $e) {
            // The page of a duty has one box for the day; a clash is about the driver of the regular duty.
            return back()->withInput()->withErrors(['day' => $e->userMessage()]);
        }

        return $gone ? redirect()->route('panel.vehicle_duties.index')->with('success', __('vehicle_duties.done.removed')) : redirect()->route('panel.vehicle_duties.show', $duty)->with('success', __('vehicle_duties.done.ended'));
    }

    public function substitute(SubstituteRequest $request, VehicleDuty $duty): RedirectResponse
    {
        try {
            $new = Duties::substitute($duty, (string) $request->validated('sub_driver_id'), (string) $request->validated('sub_from_on'), (string) $request->validated('sub_to_on'), $request->validated('sub_note') ?: null, (string) $request->user()->getKey());
        } catch (DriverException $e) {
            return back()->withInput()->withErrors(['sub_'.$e->field => $e->userMessage()]);
        }

        return $this->done('substitute', $new, $duty);
    }

    private function done(string $what, VehicleDuty $duty, ?VehicleDuty $page = null): RedirectResponse
    {
        $warnings = Duties::warnings($duty->vehicle, $duty->driver, max(Drivers::today(), $duty->from_on->toDateString()));

        return redirect()->route('panel.vehicle_duties.show', $page ?? $duty)
            ->with('success', trim(__('vehicle_duties.done.'.$what, ['driver' => $duty->driver->displayName(), 'vehicle' => Vehicles::label($duty->vehicle)]).' '.implode(' ', $warnings)));
    }

    /** Vehicles in use and drivers who still drive, with those of this duty. @return array<string, mixed> */
    private function choices(VehicleDuty $duty): array
    {
        $vehicles = Vehicles::query(CurrentBusiness::get())->orderBy('name')->get();
        $drivers = Driver::query()->active()->with('party')->get()->sortBy(fn (Driver $d) => $d->displayName());

        return [
            'vehicles' => $vehicles->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => Vehicles::label($a)])->all(),
            'drivers' => $drivers->mapWithKeys(fn (Driver $d) => [(string) $d->getKey() => $d->displayName().($d->party?->mobileLast4() ? ' · '.\App\Support\Display::digits($d->party->mobileLast4()) : '')])->all(),
            'settings' => VehicleSettings::of(CurrentBusiness::get()),
        ];
    }

    private function saturday(string $day): CarbonImmutable
    {
        $day = CarbonImmutable::parse($day);

        return $day->subDays(($day->dayOfWeek + 1) % 7);
    }

    /** A real day between 2000 and 2100, or null. */
    private function day(mixed $given): ?string
    {
        $given = is_string($given) ? (string) \App\Support\BanglaInput::digits($given) : '';

        return preg_match('/^20\d{2}-(\d{2})-(\d{2})$/', $given, $m) === 1 && checkdate((int) $m[1], (int) $m[2], (int) substr($given, 0, 4)) ? $given : null;
    }
}
