<?php

namespace App\Modules\VehicleIncidents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentPhoto;
use App\Modules\VehicleIncidents\Requests\IncidentPhotoRequest;
use App\Modules\VehicleIncidents\Support\IncidentPhotos;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** M37.06 The private pictures of an incident; those of papers only for who may write incidents. Added by hand (batch 24). */
class IncidentPhotoController extends Controller
{
    use RefusesIncident;

    public function store(IncidentPhotoRequest $request, VehicleIncident $incident): RedirectResponse
    {
        return $this->doing(function () use ($request, $incident) {
            $done = IncidentPhotos::add($incident, array_values((array) $request->file('photos')), (string) $request->validated('photo_kind'), (string) $request->user()->getKey());
            $to = redirect()->to(route('panel.vehicle_incidents.show', $incident).'#photos')->with('photo_problems', $done['problems']);

            return $done['kept'] === 0 ? $to : $to->with('success', __('vehicle_incidents.done.photos', ['count' => Display::number($done['kept'])]));
        }, 'photos', '#photos');
    }

    public function show(VehicleIncident $incident, VehicleIncidentPhoto $photo): Response
    {
        abort_unless((string) $photo->vehicle_incident_id === (string) $incident->getKey(), 404);
        abort_unless($photo->kind === VehicleIncidentPhoto::SCENE || Access::allows(IncidentController::MANAGE), 403);

        return IncidentPhotos::show($photo);
    }

    public function destroy(VehicleIncident $incident, VehicleIncidentPhoto $photo): RedirectResponse
    {
        abort_unless((string) $photo->vehicle_incident_id === (string) $incident->getKey(), 404);

        return $this->doing(function () use ($incident, $photo) {
            IncidentPhotos::remove($incident, $photo);

            return redirect()->to(route('panel.vehicle_incidents.show', $incident).'#photos')->with('success', __('vehicle_incidents.done.photo_removed'));
        }, 'photos', '#photos');
    }
}
