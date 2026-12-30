<?php

namespace App\Modules\ServiceOffices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Requests\OfficeDecideRequest;
use App\Modules\ServiceOffices\Requests\OfficeWhyRequest;
use App\Modules\ServiceOffices\Support\OfficeException;
use App\Modules\ServiceOffices\Support\OfficePapers;
use App\Modules\ServiceOffices\Support\OfficeRules;
use App\Modules\ServiceOffices\Support\Offices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M81.16 /admin/service_offices: papers of offices and institutions that wait, and pausing one. How much an office spends is not shown here. Added by hand (batch 48). */
class AdminOfficeController extends Controller
{
    private const TABS = ['waiting', 'passed', 'none', 'refused', 'paused', 'closed'];

    public function index(Request $request): View
    {
        $counts = ServiceOffice::query()->where('state', ServiceOffice::ACTIVE)->toBase()->selectRaw('paper_state, count(*) as n')->groupBy('paper_state')->pluck('n', 'paper_state')->all()
            + ServiceOffice::query()->toBase()->selectRaw('state, count(*) as n')->where('state', '!=', ServiceOffice::ACTIVE)->groupBy('state')->pluck('n', 'state')->all();
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : 'waiting';
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);

        return view('service_offices::admin.index', [
            'offices' => ServiceOffice::query()->when(in_array($tab, ['paused', 'closed'], true), fn ($q) => $q->where('state', $tab), fn ($q) => $q->where('state', ServiceOffice::ACTIVE)->where('paper_state', $tab))
                ->when($search !== '', fn ($q) => $q->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))->withCount(['places' => fn ($q) => $q->where('is_active', true), 'people' => fn ($q) => $q->where('state', OfficePerson::ACTIVE)])
                ->orderByRaw($tab === 'waiting' ? 'paper_sent_at asc' : 'created_at desc')->orderBy('id')->paginate((int) OfficeRules::get('per_page'))->withQueryString(),
            'tab' => $tab, 'tabs' => collect(self::TABS)->mapWithKeys(fn ($t) => [$t => __('service_offices.admin.tabs.'.$t)])->all(), 'counts' => array_map(intval(...), $counts) + array_fill_keys(self::TABS, 0), 'search' => $search,
        ]);
    }

    public function show(Request $request, string $office): View
    {
        $row = ServiceOffice::query()->with(['contact', 'places'])->findOrFail($office);

        return view('service_offices::admin.show', ['office' => $row, 'own' => OfficePapers::isOwn($row, (string) $request->user('admin')->getKey()), 'people' => $row->people()->where('state', OfficePerson::ACTIVE)->count(), 'bookings' => ServiceBooking::query()->where('service_office_id', $office)->count()]);
    }

    public function paper(string $office): Response
    {
        $row = ServiceOffice::query()->findOrFail($office);
        $row->paper_path !== null && Offices::audit($row, 'paper_viewed', prefix: 'admin.service_office.');

        return OfficePapers::show($row);
    }

    public function decide(OfficeDecideRequest $request, string $office): RedirectResponse
    {
        $row = ServiceOffice::query()->findOrFail($office);
        $pass = $request->validated('decision') === 'pass';

        return $this->act($office, fn () => OfficePapers::decide($row, (string) $request->user('admin')->getKey(), $pass ? null : (string) $request->validated('reason'), $request->validated('note'), $request->validated('seen')), __('service_offices.done.'.($pass ? 'paper_passed' : 'paper_refused')));
    }

    public function pause(OfficeWhyRequest $request, string $office): RedirectResponse
    {
        return $this->act($office, fn () => Offices::pause(ServiceOffice::query()->findOrFail($office), (string) $request->validated('why')), __('service_offices.done.paused'));
    }

    public function resume(string $office): RedirectResponse
    {
        return $this->act($office, fn () => Offices::pause(ServiceOffice::query()->findOrFail($office), null), __('service_offices.done.resumed'));
    }

    private function act(string $office, callable $do, string $done): RedirectResponse
    {
        try {
            $do();
        } catch (OfficeException $e) {
            return redirect()->route('admin.service_offices.show', $office)->with('error', $e->userMessage());
        }

        return redirect()->route('admin.service_offices.show', $office)->with('success', $done);
    }
}
