<?php

namespace App\Modules\ServiceOffices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\OfficePlace;
use App\Modules\ServiceOffices\Requests\OfficePlaceRequest;
use App\Modules\ServiceOffices\Support\Offices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M81.16 Places of an office (/account/service_offices/{office}/places). In the shape of "php artisan hisab:crud service_office_places" (crud/service_office_places.php), which knows only the panel and the admin area. Added by hand (batch 48). */
class OfficePlaceController extends Controller
{
    use Office;

    public function index(Request $request, string $office): Response
    {
        [$row] = $this->office($request, $office);

        return $this->page('places.index', ['places' => $row->places()->with('contact')->where('is_active', true)->get()]);
    }

    public function create(Request $request, string $office): Response
    {
        $this->office($request, $office, 'manage');

        return $this->form($office, new OfficePlace);
    }

    public function store(OfficePlaceRequest $request, string $office): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'manage');

        return $this->act(fn () => Offices::savePlace($request->user(), $row, $request->place()), __('service_offices.done.place'), route('account.service_offices.places.index', $office), route('account.service_offices.places.create', $office));
    }

    public function edit(Request $request, string $office, string $place): Response
    {
        [$row] = $this->office($request, $office, 'manage');

        return $this->form($office, Offices::place($row, $place));
    }

    public function update(OfficePlaceRequest $request, string $office, string $place): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'manage');

        return $this->act(fn () => Offices::savePlace($request->user(), $row, $request->place(), Offices::place($row, $place)), __('service_offices.done.place'), route('account.service_offices.places.index', $office), route('account.service_offices.places.edit', [$office, $place]));
    }

    public function destroy(Request $request, string $office, string $place): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'manage');

        return $this->act(fn () => Offices::dropPlace($request->user(), $row, Offices::place($row, $place)), __('service_offices.done.place_gone'), route('account.service_offices.places.index', $office));
    }

    private function form(string $office, OfficePlace $place): Response
    {
        return $this->page('places.form', ['place' => $place, 'people' => OfficePerson::query()->with('user')->where('service_office_id', $office)->where('state', OfficePerson::ACTIVE)->get()->pluck('user.name', 'user_id')]);
    }
}
