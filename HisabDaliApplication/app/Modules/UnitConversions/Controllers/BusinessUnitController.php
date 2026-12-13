<?php

namespace App\Modules\UnitConversions\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\UnitConversions\Requests\BusinessUnitRequest;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * M04.03 Unit values for one business (page "এককের মাপ", part of PG-A61):
 * the values of মণ, বিঘা and কাঠা in force for this business and where each
 * comes from (whole country, the business's district or upazila, or the
 * business itself). The owner can set a business value; it applies from
 * the chosen day, and earlier entries keep the old value (BR-M04.03-03).
 * The units listed come from config hisabdali.units.business_units.
 */
class BusinessUnitController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();
        $units = $this->units();

        $rows = $units->map(function (Unit $unit) use ($business) {
            $inForce = UnitConversion::resolve($unit, $business);
            $own = UnitConversion::query()->where('from_unit_id', $unit->id)->where('scope', 'business')
                ->where('business_id', $business->id)->orderByDesc('valid_from')->get();
            $upcoming = $own->first(fn (UnitConversion $r) => $r->isUpcoming());

            return [
                'unit' => $unit,
                'base' => UnitConversion::baseOf($unit),
                'in_force' => $inForce?->load(['fromUnit', 'toUnit', 'item']),
                'upcoming' => $upcoming,
                'own_count' => $own->count(),
            ];
        });

        return view('unit_conversions::unit_values.index', [
            'business' => $business,
            'rows' => $rows,
        ]);
    }

    public function edit(Unit $unit): View
    {
        abort_unless($this->units()->contains('id', $unit->id), 404);

        $business = CurrentBusiness::get();
        $inForce = UnitConversion::resolve($unit, $business);
        $history = UnitConversion::query()->with('creator')->where('from_unit_id', $unit->id)->where('scope', 'business')
            ->where('business_id', $business->id)->orderByDesc('valid_from')->get();

        return view('unit_conversions::unit_values.edit', [
            'unit' => $unit,
            'base' => UnitConversion::baseOf($unit),
            'inForce' => $inForce?->load(['toUnit']),
            'history' => $history,
            'range' => UnitConversion::range($unit->key),
            'today' => Carbon::now('Asia/Dhaka')->toDateString(),
        ]);
    }

    public function store(BusinessUnitRequest $request, Unit $unit): RedirectResponse
    {
        abort_unless($this->units()->contains('id', $unit->id), 404);

        $row = UnitConversion::create($request->validated() + [
            'from_unit_id' => $unit->id,
            'to_unit_id' => UnitConversion::baseOf($unit)?->id,
            'scope' => 'business',
            'business_id' => CurrentBusiness::id(),
            'created_by' => $request->user()?->id,
        ]);

        $row->load(['fromUnit', 'toUnit']);

        return redirect()
            ->route('panel.unit_values.index')
            ->with('success', __('unit_conversions.saved', ['date' => Display::date($row->valid_from), 'sentence' => $row->sentence()]));
    }

    /** The units an owner can set, in the config order. */
    private function units()
    {
        $keys = (array) config('hisabdali.units.business_units');

        return Unit::whereIn('key', $keys)->get()->sortBy(fn (Unit $u) => array_search($u->key, $keys, true))->values();
    }
}
