<?php

namespace App\Modules\ServiceOffices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Requests\OfficePersonRequest;
use App\Modules\ServiceOffices\Support\OfficePeople;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M81.16 People of an office: invited by mobile number, what each may do, taken off; and the answer of the one who was invited. Added by hand (batch 48). */
class OfficePersonController extends Controller
{
    use Office;

    public function index(Request $request, string $office): Response
    {
        [$row] = $this->office($request, $office, 'manage');

        return $this->page('people', [
            'people' => $row->people()->with('user')->where('state', OfficePerson::ACTIVE)->orderBy('joined_at')->orderBy('id')->get(),
            'invited' => $row->people()->openInvite()->with('user')->orderBy('invited_at')->get(),
        ]);
    }

    public function store(OfficePersonRequest $request, string $office): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'manage');

        return $this->act(fn () => OfficePeople::invite($request->user(), $row, $request->validated('mobile'), (array) $request->validated('rights')), __('service_offices.done.invited'), route('account.service_offices.people.index', $office));
    }

    public function update(OfficePersonRequest $request, string $office, string $person): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'manage');
        $mine = $row->people()->whereKey($person)->value('user_id') === $request->user()->getKey() && ! in_array('manage', (array) $request->validated('rights'), true);

        // Somebody who gives the managing away does not see this page any more.
        return $this->act(fn () => OfficePeople::setRights($request->user(), $row, $person, (array) $request->validated('rights')), __('service_offices.done.rights'),
            $mine ? route('account.service_offices.show', $office) : route('account.service_offices.people.index', $office), route('account.service_offices.people.index', $office));
    }

    public function destroy(Request $request, string $office, string $person): RedirectResponse
    {
        [$row] = $this->office($request, $office, 'manage');

        if ($row->people()->whereKey($person)->where('state', OfficePerson::ACTIVE)->value('user_id') === $request->user()->getKey()) {
            return $this->act(fn () => OfficePeople::leave($request->user(), $row), __('service_offices.done.left', ['office' => $row->name]), route('account.service_offices.index'), route('account.service_offices.people.index', $office));
        }

        return $this->act(fn () => OfficePeople::remove($request->user(), $row, $person), __('service_offices.done.removed'), route('account.service_offices.people.index', $office));
    }

    public function accept(Request $request, string $person): RedirectResponse
    {
        return $this->act(fn () => OfficePeople::answer($request->user(), $person, true), __('service_offices.done.joined'), fn (OfficePerson $p) => redirect()->route('account.service_offices.show', $p->service_office_id), route('account.service_offices.index'));
    }

    public function decline(Request $request, string $person): RedirectResponse
    {
        return $this->act(fn () => OfficePeople::answer($request->user(), $person, false), __('service_offices.done.declined'), route('account.service_offices.index'));
    }
}
