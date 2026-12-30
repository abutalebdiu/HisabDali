<?php

namespace App\Modules\ServiceOffices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\OfficeRequest;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Requests\OfficeFormRequest;
use App\Modules\ServiceOffices\Requests\OfficePaperRequest;
use App\Modules\ServiceOffices\Support\OfficePapers;
use App\Modules\ServiceOffices\Support\OfficePeople;
use App\Modules\ServiceOffices\Support\Offices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M81.16 Offices and institutions of a person (/account/service_offices): the list with invites, one office, its form, its paper, closing it. Added by hand (batch 48). */
class OfficeController extends Controller
{
    use Office;

    public function index(Request $request): Response
    {
        $id = (string) $request->user()->getKey();

        return $this->page('index', [
            'mine' => OfficePerson::query()->with('office')->where('user_id', $id)->where('state', OfficePerson::ACTIVE)->get()->sortBy(fn (OfficePerson $p) => [$p->office->state === ServiceOffice::CLOSED ? 1 : 0, $p->office->name])->values(),
            'invites' => OfficePerson::query()->openInvite()->with(['office', 'inviter'])->where('user_id', $id)->whereHas('office', fn ($q) => $q->where('state', '!=', ServiceOffice::CLOSED))->orderBy('invited_at')->get(),
        ]);
    }

    public function create(): Response
    {
        return $this->page('form', ['office' => new ServiceOffice(), 'people' => collect(), 'businesses' => []]);
    }

    public function store(OfficeFormRequest $request): RedirectResponse
    {
        return $this->act(fn () => Offices::create($request->user(), $request->office()), __('service_offices.done.created'), fn (ServiceOffice $o) => redirect()->route('account.service_offices.show', $o), route('account.service_offices.create'));
    }

    public function show(Request $request, string $office): Response
    {
        [$row, $me] = $this->office($request, $office);
        $mine = fn ($q) => $me->seesAll() ? $q : $q->where('user_id', $me->user_id);

        return $this->page('show', [
            'waiting' => OfficeRequest::query()->with(['item', 'place', 'asker'])->where('service_office_id', $office)->where('state', OfficeRequest::WAITING)->when(! $me->may('approve'), fn ($q) => $q->where('asked_by', $me->user_id))->orderBy('starts_at')->limit(50)->get(),
            'bookings' => $mine(ServiceBooking::query()->with('officePlace')->where('service_office_id', $office))->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get(),
            'placesCount' => $row->places()->where('is_active', true)->count(), 'peopleCount' => $row->people()->where('state', OfficePerson::ACTIVE)->count(),
            'owed' => $me->may('pay') || $me->may('manage') ? (int) ServiceBill::query()->whereIn('state', ServiceBill::OPEN)->whereHas('booking', fn ($q) => $q->where('service_office_id', $office))->get()->sum(fn (ServiceBill $b) => $b->left()) : null,
        ]);
    }

    public function edit(Request $request, string $office): Response
    {
        [$row] = $this->office($request, $office, 'manage');
        $businesses = Offices::businesses($request->user());

        // Tied by somebody else: it stands there by its name.
        if ($row->business_id !== null && ! isset($businesses[(string) $row->business_id])) {
            $businesses[(string) $row->business_id] = (string) $row->business?->name;
        }

        return $this->page('form', ['people' => $row->people()->with('user')->where('state', OfficePerson::ACTIVE)->get()->pluck('user.name', 'user_id'), 'businesses' => $businesses]);
    }

    public function update(OfficeFormRequest $request, string $office): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'manage');

        return $this->act(function () use ($request, $row) {
            Offices::update($request->user(), $row, $request->office() + ['contact_user_id' => $request->validated('contact_user_id') ?: null]);
            Offices::tie($request->user(), $row, $request->validated('business_id') ?: null);
        }, __('service_offices.done.saved'), route('account.service_offices.show', $office), route('account.service_offices.edit', $office));
    }

    public function sendPaper(OfficePaperRequest $request, string $office): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'manage');

        return $this->act(fn () => OfficePapers::send($request->user(), $row, $request->file('paper'), $request->validated('registration_no') ?: null), __('service_offices.done.paper'), route('account.service_offices.edit', $office).'#paper');
    }

    public function paper(Request $request, string $office): Response
    {
        return OfficePapers::show($this->office($request, $office, 'manage')[0]);
    }

    public function close(Request $request, string $office): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'manage');

        return $this->act(fn () => Offices::close($request->user(), $row), __('service_offices.done.closed'), route('account.service_offices.show', $office), route('account.service_offices.edit', $office));
    }

    public function leave(Request $request, string $office): RedirectResponse
    {
        [$row] = $this->office($request, $office);

        return $this->act(fn () => OfficePeople::leave($request->user(), $row), __('service_offices.done.left', ['office' => $row->name]), route('account.service_offices.index'), route('account.service_offices.show', $office));
    }
}
