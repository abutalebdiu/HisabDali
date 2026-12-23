<?php

namespace App\Modules\VehicleIncidents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use App\Modules\VehicleIncidents\Requests\IncidentCostRequest;
use App\Modules\VehicleIncidents\Requests\IncidentReasonRequest;
use App\Modules\VehicleIncidents\Requests\IncidentRecoveryRequest;
use App\Modules\VehicleIncidents\Requests\IncidentShareRequest;
use App\Modules\VehicleIncidents\Support\IncidentMoney;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;

/** M37.06 Costs, the driver's part, money that came back, and taking any of them back. Added by hand (batch 24). */
class IncidentMoneyController extends Controller
{
    use RefusesIncident;

    public function cost(IncidentCostRequest $request, VehicleIncident $incident): RedirectResponse
    {
        $data = $request->details();

        return $this->doing(fn () => $this->saved($incident, IncidentMoney::cost($incident, $data, (string) $request->user()->getKey(), (bool) ($data['over'] ?? false))), 'cost_amount', '#cost');
    }

    public function share(IncidentShareRequest $request, VehicleIncident $incident): RedirectResponse
    {
        return $this->doing(fn () => $this->saved($incident, IncidentMoney::share($incident, $request->details(), (string) $request->user()->getKey())), 'share_amount', '#share');
    }

    public function recovery(IncidentRecoveryRequest $request, VehicleIncident $incident): RedirectResponse
    {
        return $this->doing(fn () => $this->saved($incident, IncidentMoney::recover($incident, $request->details(), (string) $request->user()->getKey())), 'back_amount', '#back');
    }

    public function reverse(IncidentReasonRequest $request, VehicleIncident $incident, VehicleIncidentMoney $money): RedirectResponse
    {
        abort_unless((string) $money->vehicle_incident_id === (string) $incident->getKey(), 404);
        abort_unless(Access::allows($money->kind === VehicleIncidentMoney::SHARE ? IncidentController::CHARGE : IncidentController::MANAGE), 403);

        if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner()) {
            return back()->with('error', __('vouchers.owner_must_reverse'));
        }

        return $this->doing(function () use ($request, $incident, $money) {
            IncidentMoney::reverse($money, $request->reason(), (string) $request->user()->getKey());

            return redirect()->route('panel.vehicle_incidents.show', $incident)->with('success', __('vehicle_incidents.done.reversed'));
        }, 'reason', '#money');
    }

    private function saved(VehicleIncident $incident, VehicleIncidentMoney $money): RedirectResponse
    {
        return redirect()->to(route('panel.vehicle_incidents.show', $incident).'#money')
            ->with('success', $money->wasRecentlyCreated ? __('vehicle_incidents.done.'.$money->kind, ['amount' => Money::show($money->amount_paisa)]) : __('vehicle_incidents.done.money_before'));
    }
}
