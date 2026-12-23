<?php

namespace App\Modules\FuelLogs\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\Budgets\Support\Months;
use App\Modules\Drivers\Models\Driver;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Requests\FuelSettingsRequest;
use App\Modules\FuelLogs\Requests\TankRequest;
use App\Modules\FuelLogs\Support\FuelReport;
use App\Modules\FuelLogs\Support\FuelSettings;
use App\Modules\FuelLogs\Support\FuelSheets;
use App\Modules\FuelLogs\Support\FuelTrips;
use App\Modules\FuelLogs\Support\FuelWatch;
use App\Modules\FuelLogs\Support\Rounds;
use App\Modules\FuelLogs\Support\Tanks;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M40.02 The fuel book: the list, one vehicle, a month, drivers, pumps, and when to warn. Added by hand (batch 25). */
class FuelSheetController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $filters = $this->filters($request) + ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()];
        $show = in_array($request->query('show'), ['unusual', 'open'], true) ? (string) $request->query('show') : null;
        $watch = FuelWatch::open($business);
        $about = collect($watch)->mapWithKeys(fn (array $w) => [$w['fill']->id => $w['about']])->all();
        $query = FuelSheets::query($business, $show === null ? $filters : array_diff_key($filters, ['from' => 1, 'to' => 1]));

        if ($show === 'unusual') {
            $query->whereIn('fuel_fills.id', array_keys($about));
        } elseif ($show === 'open') {
            $query->unwritten();
        }

        $listed = (clone $query)->with(['asset', 'driver.party', 'party', 'voucher'])->orderByDesc('fuel_fills.filled_at')->orderByDesc('fuel_fills.created_at');
        $vehicles = Asset::query()->ofType(Vehicles::TYPE)->orderBy('name')->orderBy('code')->get()->mapWithKeys(fn (Asset $v) => [(string) $v->getKey() => Vehicles::label($v)])->all();
        $drivers = Driver::query()->with('party')->get()->mapWithKeys(fn (Driver $d) => [(string) $d->getKey() => $d->displayName()])->sort()->all();
        $sums = FuelSheets::sums($query);

        if (filled($format = $request->query('export')) && is_string($format)) {
            $words = array_filter([__('fuel_logs.fields.asset_id') => $vehicles[$filters['vehicle'] ?? ''] ?? null, __('fuel_logs.fields.driver_id') => $drivers[$filters['driver'] ?? ''] ?? null, __('fuel_logs.fields.kind') => $filters['kind'] === null ? null : __('fuel_logs.kinds.'.$filters['kind']),
                __('fuel_logs.fields.paid_by') => $filters['paid'] === null ? null : __('fuel_logs.paid.'.$filters['paid'])]);

            return FuelReport::fills($business, $request->user(), $period, $listed->limit((int) FuelSettings::get('export_max') + 1)->get(), $sums, $words, $format);
        }

        $fills = $listed->paginate((int) FuelSettings::get('per_page'))->withQueryString();

        return view('fuel_logs::sheets.index', [
            'fills' => $fills, 'sums' => $sums, 'period' => $period, 'filters' => $filters, 'show' => $show, 'about' => $about, 'unwritten' => FuelFill::query()->unwritten()->toBase()->selectRaw('count(*) as n, coalesce(sum(amount_paisa), 0) as paisa')->first(),
            'vehicles' => $vehicles, 'drivers' => $drivers, 'for' => FuelTrips::names($fills->pluck('operation_id')->filter()->unique()->values()->all()), 'query' => array_filter($period->query() + array_intersect_key($filters, array_flip(['vehicle', 'driver', 'kind', 'paid', 'pump'])) + ['show' => $show]),
            'formats' => $fills->isEmpty() ? [] : $this->formats($request, FuelReport::FILLS),
        ]);
    }

    public function vehicle(Request $request, Asset $vehicle): View|Response
    {
        abort_unless($vehicle->asset_type === Vehicles::TYPE, 404);
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $id = (string) $vehicle->getKey();
        $fills = Rounds::fills([$id], $from, $to);
        $all = Rounds::of($fills);
        $rounds = array_values(array_filter($all, fn (array $r) => $r['to'] >= $from));

        if (filled($format = $request->query('export')) && is_string($format)) {
            return FuelReport::rounds($business, $request->user(), $vehicle, $period, array_reverse($rounds), $format);
        }

        $tanks = [];
        $set = Tanks::of([$id])[$id] ?? [];

        foreach (Tanks::used($vehicle) as $tank) {
            $of = array_values(array_filter($rounds, fn (array $r) => $r['tank'] === $tank));
            $clean = array_values(array_filter($of, fn (array $r) => ! $r['mixed']));
            $tanks[$tank] = ['set' => $set[$tank] ?? null, 'rounds' => array_slice(array_reverse($of), 0, (int) FuelSettings::get('rounds_shown')), 'average' => Rounds::average($of), 'kind' => FuelSheets::ofKind($business, $vehicle, $tank, $from),
                'usual' => $clean === [] ? null : end($clean)['base'], 'points' => array_slice($clean, -(int) FuelSettings::get('chart_points'))];
        }

        $query = FuelSheets::query($business, ['vehicle' => $id, 'from' => $from, 'to' => $to]);

        return view('fuel_logs::sheets.vehicle', [
            'vehicle' => $vehicle, 'period' => $period, 'tanks' => $tanks, 'about' => FuelWatch::of($business, $fills, $all), 'sums' => FuelSheets::sums($query), 'perKm' => Rounds::perKm($fills, $from, $to),
            'latest' => $query->with(['asset', 'driver.party', 'party', 'voucher'])->orderByDesc('filled_at')->limit(10)->get(), 'drivers' => Driver::query()->with('party')->whereIn('id', array_filter(array_unique(array_column($rounds, 'driver_id'))))->get()->mapWithKeys(fn (Driver $d) => [(string) $d->getKey() => $d->displayName()])->all(),
            'open' => FuelWatch::open($business, $id), 'formats' => $rounds === [] ? [] : $this->formats($request, FuelReport::ROUNDS),
        ]);
    }

    public function saveTanks(TankRequest $request, Asset $vehicle): RedirectResponse
    {
        abort_unless($vehicle->asset_type === Vehicles::TYPE, 404);
        Tanks::save($vehicle, $request->rows(), (string) $request->user()->getKey());

        return redirect()->route('panel.fuel_logs.vehicle', $vehicle)->with('success', __('fuel_logs.done.tank'));
    }

    public function month(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $month = Months::parse($request->query('month')) ?? Months::now();
        $month = $month <= Months::now() && $month >= Months::add(Months::now(), -60) ? $month : Months::now();
        ['rows' => $rows, 'sums' => $sums] = FuelSheets::month($business, Months::first($month), Months::last($month));

        if (filled($format = $request->query('export')) && is_string($format)) {
            return FuelReport::month($business, $request->user(), $month, $rows, $sums, $format);
        }

        return view('fuel_logs::sheets.month', ['month' => $month, 'rows' => $rows, 'sums' => $sums, 'formats' => $rows === [] ? [] : $this->formats($request, FuelReport::MONTH)]);
    }

    public function rounds(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request, 'this_year');

        return view('fuel_logs::sheets.rounds', ['period' => $period, 'rows' => FuelSheets::rounds(CurrentBusiness::get(), $period->from->toDateString(), $period->to->toDateString())]);
    }

    public function drivers(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $rows = FuelSheets::drivers($business, $period->from->toDateString(), $period->to->toDateString());

        if (filled($format = $request->query('export')) && is_string($format)) {
            return FuelReport::drivers($business, $request->user(), $period, $rows, $format);
        }

        return view('fuel_logs::sheets.drivers', ['period' => $period, 'rows' => $rows, 'formats' => $rows === [] ? [] : $this->formats($request, FuelReport::DRIVERS)]);
    }

    public function pumps(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $rows = FuelSheets::pumps($business, $period->from->toDateString(), $period->to->toDateString());

        if (filled($format = $request->query('export')) && is_string($format)) {
            return FuelReport::pumps($business, $request->user(), $period, $rows, $format);
        }

        return view('fuel_logs::sheets.pumps', ['period' => $period, 'rows' => $rows, 'formats' => $rows === [] ? [] : $this->formats($request, FuelReport::PUMPS)]);
    }

    public function settings(): View
    {
        return view('fuel_logs::sheets.settings', ['settings' => FuelSettings::of(CurrentBusiness::get()), 'vehicles' => Vehicles::query(CurrentBusiness::get())->orderBy('name')->orderBy('code')->get()]);
    }

    public function saveSettings(FuelSettingsRequest $request): RedirectResponse
    {
        FuelSettings::save(CurrentBusiness::get(), $request->validated());

        return redirect()->route('panel.fuel_logs.settings')->with('success', __('fuel_logs.done.settings'));
    }

    /** @return array{vehicle: ?string, driver: ?string, kind: ?string, paid: ?string, pump: ?string} */
    private function filters(Request $request): array
    {
        $id = fn (string $key) => is_string($request->query($key)) && Str::isUuid($request->query($key)) ? (string) $request->query($key) : null;
        $one = fn (string $key, array $of) => in_array($request->query($key), $of, true) ? (string) $request->query($key) : null;
        $pump = is_string($request->query('pump')) ? mb_substr((string) $request->query('pump'), 0, 100) : '';

        return ['vehicle' => $id('vehicle'), 'driver' => $id('driver'), 'kind' => $one('kind', array_keys(FuelSettings::KINDS)), 'paid' => $one('paid', FuelFill::PAID), 'pump' => $pump === '' || (str_starts_with($pump, 'p-') && ! Str::isUuid(substr($pump, 2))) ? null : $pump];
    }

    /** @return list<string> */
    private function formats(Request $request, string $key): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find($key));
    }
}
