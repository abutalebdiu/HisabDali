<?php

namespace App\Modules\VehicleCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\Budgets\Support\Months;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use App\Modules\VehicleCosts\Models\VehicleJob;
use App\Modules\VehicleCosts\Support\CostLines;
use App\Modules\VehicleCosts\Support\Parts;
use App\Modules\VehicleCosts\Support\PerKm;
use App\Modules\VehicleCosts\Support\VehicleCostReport;
use App\Modules\VehicleCosts\Support\VehicleCostSettings;
use App\Modules\VehicleCosts\Support\VehicleMoney;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M37.05 What every vehicle cost and brought in, a month at a time; one vehicle with all its costs; the parts used. Added by hand (batch 24). */
class VehicleCostController extends Controller
{
    /** What a vehicle brings in and what is left is only for those who may see the profit of the business. */
    public const INCOME_KEY = 'core.ledger.profit.view';

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $month = $this->month($request);
        [$from, $to] = [Months::first($month), Months::last($month)];
        $sees = Access::allows(self::INCOME_KEY);
        // Vehicles sold or put away stand in the months they still had money in.
        $vehicles = Asset::query()->ofType(Vehicles::TYPE)->where(fn ($q) => $q->where('status', Asset::ACTIVE)->orWhereIn('id', VehicleMoney::active($business, $from, $to)))->orderBy('name')->orderBy('code')->get();
        $money = VehicleMoney::of($business, $vehicles->modelKeys(), $from, $to);
        $rows = $vehicles->map(fn (Asset $v) => ['vehicle' => $v, 'money' => $m = $money[(string) $v->getKey()], 'kinds' => VehicleMoney::kinds($m)])->values()->all();
        $sums = ['cost' => array_sum(array_column(array_column($rows, 'money'), 'cost')), 'income' => array_sum(array_column(array_column($rows, 'money'), 'income'))];

        foreach ([...VehicleCostSettings::COSTS, VehicleCostSettings::WEAR] as $kind) {
            $sums[$kind] = array_sum(array_column(array_column($rows, 'kinds'), $kind));
        }

        $sums['left'] = $sums['income'] - $sums['cost'];

        if (filled($format = $request->query('export')) && is_string($format)) {
            return VehicleCostReport::costs($business, $request->user(), $month, $rows, $sums, $sees, $format);
        }

        return view('vehicle_costs::costs.index', [
            'month' => $month, 'rows' => $rows, 'sums' => $sums, 'sees' => $sees, 'repeats' => Parts::repeats($business, $vehicles->where('status', Asset::ACTIVE)->map(fn (Asset $v) => (string) $v->getKey())->values()->all()),
            'loose' => $sees ? VehicleMoney::looseLetOffs($business, $from, $to) : 0, 'formats' => $rows === [] ? [] : $this->formats($request, VehicleCostReport::COSTS),
        ]);
    }

    public function vehicle(Request $request, Asset $vehicle): View|Response
    {
        abort_unless($vehicle->asset_type === Vehicles::TYPE, 404);
        $business = CurrentBusiness::get();
        $month = $this->month($request);
        $spans = array_map(intval(...), (array) VehicleCostSettings::get('spans'));
        $span = in_array((int) $request->query('span'), $spans, true) ? (int) $request->query('span') : $spans[0];
        $period = VehicleCostReport::period($month, $span);
        [$from, $to] = [Months::first(Months::add($month, 1 - $span)), Months::last($month)];
        $id = (string) $vehicle->getKey();
        $money = VehicleMoney::of($business, [$id], $from, $to)[$id];

        if (filled($format = $request->query('export')) && is_string($format)) {
            $lines = CostLines::all($business, $vehicle, $from, $to, (int) ReportSettings::get('report.export_max_rows') + 1);

            return VehicleCostReport::vehicle($business, $request->user(), $vehicle, $period, $lines, $money['cost'], $format);
        }

        return view('vehicle_costs::costs.vehicle', [
            'vehicle' => $vehicle, 'month' => $month, 'span' => $span, 'spans' => $spans, 'from' => $from, 'to' => $to, 'money' => $money, 'kinds' => VehicleMoney::kinds($money), 'sees' => Access::allows(self::INCOME_KEY),
            'perKm' => PerKm::of($business, $vehicle, $from, min($to, VehicleCostSettings::today())), 'repeats' => Parts::repeats($business, [$id])[$id] ?? [],
            'lines' => CostLines::page($business, $vehicle, $from, $to, (int) VehicleCostSettings::get('per_page')),
            'jobs' => VehicleJob::query()->where('asset_id', $id)->whereBetween('done_on', [$from, $to])->with(['lines', 'party'])->orderByDesc('done_on')->orderByDesc('created_at')->limit((int) VehicleCostSettings::get('per_page'))->get(),
            'formats' => $this->formats($request, VehicleCostReport::COSTS),
        ]);
    }

    public function parts(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $vehicle = Str::isUuid($request->query('vehicle')) ? Asset::query()->ofType(Vehicles::TYPE)->findOrFail($request->query('vehicle')) : null;
        $words = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';
        $parts = Parts::used($business, $from, $to, $vehicle?->getKey(), $words);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return VehicleCostReport::parts($business, $request->user(), $period, $parts, array_filter([__('vehicle_costs.columns.vehicle') => $vehicle === null ? null : Vehicles::label($vehicle), __('vehicle_costs.search') => $words]), $format);
        }

        $key = is_string($request->query('part')) ? Parts::key(mb_substr($request->query('part'), 0, 160)) : '';
        $times = $key === '' ? null : Parts::times($business, $key, $from, $to, $vehicle?->getKey())->paginate((int) VehicleCostSettings::get('per_page'))->withQueryString();
        $vehicles = Asset::query()->ofType(Vehicles::TYPE)->orderBy('name')->orderBy('code')->get();

        return view('vehicle_costs::costs.parts', [
            'parts' => $parts, 'period' => $period, 'vehicle' => $vehicle, 'words' => $words, 'part' => $key === '' ? null : $parts->firstWhere('name_key', $key), 'times' => $times,
            'vehicles' => $vehicles->mapWithKeys(fn (Asset $v) => [(string) $v->getKey() => Vehicles::label($v)])->all(),
            'query' => array_filter($period->query() + ['vehicle' => $vehicle?->getKey(), 'q' => $words]), 'formats' => $parts->isEmpty() ? [] : $this->formats($request, VehicleCostReport::PARTS),
        ]);
    }

    /** A month of the past or this one. */
    private function month(Request $request): string
    {
        $month = Months::parse($request->query('month')) ?? Months::now();

        return $month <= Months::now() && $month >= Months::add(Months::now(), -(int) VehicleCostSettings::get('back_months')) ? $month : Months::now();
    }

    /** @return list<string> */
    private function formats(Request $request, string $key): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find($key));
    }
}
