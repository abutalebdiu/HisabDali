<?php

namespace App\Modules\Vehicles\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\Vehicles\Requests\VehicleSettingsRequest;
use App\Modules\Vehicles\Support\VehiclePapers;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vehicles\Support\VehicleSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M37.04 Papers of all vehicles on one page, on paper, and which papers a kind needs. Added by hand (batch 21). */
class VehiclePaperController extends Controller
{
    public function index(Request $request): View
    {
        return view('vehicles::papers.index', $this->data($request));
    }

    public function print(Request $request): View
    {
        return view('vehicles::papers.print', $this->data($request));
    }

    public function settings(): View
    {
        return view('vehicles::papers.settings', ['settings' => VehicleSettings::of(CurrentBusiness::get())]);
    }

    public function saveSettings(VehicleSettingsRequest $request): RedirectResponse
    {
        VehicleSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.vehicle_papers.settings')->with('success', __('vehicles.done.settings'));
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $business = CurrentBusiness::get();
        $state = in_array($request->query('state'), array_diff(VehiclePapers::STATES, ['none']), true) ? (string) $request->query('state') : null;
        $vehicles = Vehicles::query($business)->orderBy('name')->orderBy('code')->get();
        $states = VehiclePapers::states($business, $vehicles);
        $counts = VehiclePapers::counts($states);

        if ($state !== null) {
            $vehicles = $vehicles->filter(fn (Asset $a) => in_array($state, array_column($states[(string) $a->getKey()], 'state'), true))->values();
        }

        // What needs doing comes first.
        $rank = array_flip(VehiclePapers::STATES);
        $vehicles = $vehicles->sortBy(fn (Asset $a) => $rank[VehiclePapers::worst($states[(string) $a->getKey()])])->values();

        return ['business' => $business, 'vehicles' => $vehicles, 'states' => $states, 'counts' => $counts, 'state' => $state];
    }
}
