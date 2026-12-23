<?php

namespace App\Modules\ChargingGarage\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budgets\Support\Months;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\ChargingGarage\Requests\PowerRequest;
use App\Modules\ChargingGarage\Requests\RateRequest;
use App\Modules\ChargingGarage\Requests\SettingsRequest;
use App\Modules\ChargingGarage\Support\ChargingReport;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\ChargingGarage\Support\Power;
use App\Modules\ChargingGarage\Support\Rates;
use App\Modules\Meters\Models\Meter;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M40.04 Prices of the garage, its electricity, and its rules. Added by hand (batch 26). */
class ChargingSetupController extends Controller
{
    use Refuses;

    public function rates(): View
    {
        $business = CurrentBusiness::get();
        $today = ChargingSettings::today();

        return view('charging_garage::setup.rates', [
            'now' => Rates::on($business, $today)->whereNotNull('price_paisa')->sortBy(fn (ChargingRate $r) => [array_search($r->what, ChargingRate::WHAT, true), $r->charging_vehicle_id !== null, $r->kind !== null])->groupBy('what'), 'later' => Rates::later($business, $today), 'today' => $today,
            'vehicles' => ChargingVehicle::query()->active()->whereNotNull('party_id')->with('party')->orderBy('name')->get()->mapWithKeys(fn (ChargingVehicle $v) => [(string) $v->getKey() => $v->optionLabel()])->all(),
        ]);
    }

    public function saveRate(RateRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            Rates::set(CurrentBusiness::get(), (string) $request->validated('what'), $request->validated('kind') ?: null, $request->validated('charging_vehicle_id') ?: null, (string) $request->validated('from_on'), $request->paisa(), (string) $request->user()->getKey());

            return redirect()->route('panel.charging.rates')->with('success', __('charging.done.rate'));
        });
    }

    public function power(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $month = ChargingSheetController::pastMonth($request->query('month'));
        $rows = Power::months($business, Months::add($month, 1 - (int) ChargingSettings::get('months')), $month);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return ChargingReport::power($business, $request->user(), $rows, $format);
        }

        return view('charging_garage::setup.power', ['month' => $month, 'now' => $rows[0], 'rows' => $rows, 'meter' => ChargingSettings::meter($business), 'typed' => Power::typed($business, $month), 'formats' => $this->formats($request, ChargingReport::POWER)]);
    }

    public function savePower(PowerRequest $request): RedirectResponse
    {
        Power::type(CurrentBusiness::get(), (string) $request->validated('month'), $request->paisa(), $request->units(), (string) $request->user()->getKey());

        return redirect()->route('panel.charging.power', ['month' => $request->validated('month')])->with('success', __('charging.done.power'));
    }

    public function settings(): View
    {
        $business = CurrentBusiness::get();
        $meter = ChargingSettings::meter($business);

        return view('charging_garage::setup.settings', ['settings' => ChargingSettings::of($business), 'meters' => Meter::options('electricity') + ($meter === null ? [] : [(string) $meter->getKey() => $meter->optionLabel()])]);
    }

    public function saveSettings(SettingsRequest $request): RedirectResponse
    {
        ChargingSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.charging.settings')->with('success', __('charging.done.settings'));
    }
}
