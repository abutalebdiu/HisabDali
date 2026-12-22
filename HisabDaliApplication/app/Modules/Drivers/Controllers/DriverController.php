<?php

namespace App\Modules\Drivers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Support\DocumentSettings;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\DriverPaper;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Requests\DriverKycRequest;
use App\Modules\Drivers\Requests\DriverLeaveRequest;
use App\Modules\Drivers\Requests\DriverRequest;
use App\Modules\Drivers\Support\DriverException;
use App\Modules\Drivers\Support\DriverPapers;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Drivers\Support\Duties;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M37.02 Drivers: list, add, one driver, change, leaving, and the private numbers and pictures with every look written down. Added by hand (batch 21). */
class DriverController extends Controller
{
    private const LICENCE_FILTERS = ['over', 'soon', 'none'];

    public function index(Request $request): View
    {
        $status = $request->query('status') === Driver::LEFT ? Driver::LEFT : Driver::ACTIVE;
        $licence = in_array($request->query('licence'), self::LICENCE_FILTERS, true) ? (string) $request->query('licence') : null;
        $search = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $today = Drivers::today();
        $soon = CarbonImmutable::parse($today)->addDays((int) DocumentSettings::get('soon_days'))->toDateString();
        $counts = Driver::query()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('drivers::drivers.index', [
            'drivers' => Driver::query()->where('drivers.status', $status)->search($search)->with(['party', 'papers' => fn ($q) => $q->where('kind', DriverPaper::PHOTO)])
                ->when($licence === 'over', fn ($q) => $q->where('licence_ends_on', '<', $today))
                ->when($licence === 'soon', fn ($q) => $q->whereBetween('licence_ends_on', [$today, $soon]))
                ->when($licence === 'none', fn ($q) => $q->whereNull('licence_ends_on')->whereNull('licence_last4'))
                ->join('parties', 'parties.id', '=', 'drivers.party_id')->orderBy('parties.name')->orderBy('drivers.id')->select('drivers.*')->paginate((int) Drivers::setting('per_page'))->withQueryString(),
            'counts' => collect(Driver::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(), 'status' => $status, 'licence' => $licence, 'licenceFilters' => self::LICENCE_FILTERS, 'search' => $search,
            'duties' => Access::allows('transport.vehicle.duty.view') && $status === Driver::ACTIVE ? Duties::on((string) CurrentBusiness::id(), $today)->groupBy(fn (VehicleDuty $d) => (string) $d->driver_id) : null,
        ]);
    }

    public function create(): View
    {
        return view('drivers::drivers.create', $this->form(new Driver));
    }

    public function store(DriverRequest $request): RedirectResponse
    {
        try {
            $driver = Drivers::create(CurrentBusiness::get(), $request->details(), $request->pictures(), (string) $request->user()->getKey(), (bool) $request->validated('same_person'));
        } catch (DriverException $e) {
            return back()->withInput($request->safeInput())->withErrors([$e->field => $e->userMessage()])->with('same_person', $e->reason === 'same_person');
        }

        return redirect()->route('panel.drivers.show', $driver)->with('success', __('drivers.done.created', ['name' => $driver->displayName()]));
    }

    public function show(Driver $driver): View
    {
        return view('drivers::drivers.show', $this->details($driver));
    }

    public function edit(Driver $driver): View
    {
        return view('drivers::drivers.edit', $this->form($driver->load(['party', 'papers', 'guarantors.party', 'guarantors.paper'])));
    }

    public function update(DriverRequest $request, Driver $driver): RedirectResponse
    {
        try {
            Drivers::change($driver, $request->details(), $request->pictures(), (string) $request->user()->getKey());
        } catch (DriverException $e) {
            return back()->withInput($request->safeInput())->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.drivers.show', $driver)->with('success', __('drivers.done.updated'));
    }

    public function leave(DriverLeaveRequest $request, Driver $driver): RedirectResponse
    {
        try {
            $ended = Drivers::leave($driver, (string) $request->validated('day'), (string) $request->validated('reason'));
        } catch (DriverException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.drivers.show', $driver)->with('success', __('drivers.done.left', ['name' => $driver->displayName(), 'count' => Display::number($ended)]));
    }

    public function back(Driver $driver): RedirectResponse
    {
        try {
            Drivers::back($driver);
        } catch (DriverException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('panel.drivers.show', $driver)->with('success', __('drivers.done.back', ['name' => $driver->displayName()]));
    }

    /** The whole NID and licence numbers for this one page view, with who asked and why in the change log. */
    public function kyc(DriverKycRequest $request, Driver $driver): View
    {
        Audit::record('transport.driver.kyc_viewed', $driver, summary: __('drivers.audit.kyc_viewed', ['name' => $driver->displayName()], 'bn'), meta: ['reason' => $request->validated('kyc_reason')]);

        return view('drivers::drivers.show', ['revealed' => true] + $this->details($driver));
    }

    public function paper(Driver $driver, DriverPaper $paper): Response
    {
        abort_unless((string) $paper->driver_id === (string) $driver->getKey(), 404);

        if ($paper->kind !== DriverPaper::PHOTO) {
            abort_unless(Access::allows('transport.vehicle.driver.kyc'), 403);
            Audit::record('transport.driver.paper_viewed', $driver, summary: __('drivers.audit.paper_viewed', ['name' => $driver->displayName()], 'bn'), meta: ['picture' => $paper->kind]);
        }

        return DriverPapers::show($paper);
    }

    public function removePaper(Driver $driver, DriverPaper $paper): RedirectResponse
    {
        abort_unless((string) $paper->driver_id === (string) $driver->getKey(), 404);
        Drivers::dropPaper($driver, $paper);

        return redirect()->route('panel.drivers.show', $driver)->with('success', __('drivers.done.paper_removed'));
    }

    /** @return array<string, mixed> */
    private function details(Driver $driver): array
    {
        $driver->load(['party', 'papers', 'guarantors.party', 'guarantors.paper', 'agreedBy']);
        $today = Drivers::today();
        $sees = Access::allows('transport.vehicle.duty.view');
        $duties = $sees ? $driver->duties()->where(fn ($q) => $q->whereNull('to_on')->orWhere('to_on', '>=', $today))->with(['vehicle', 'driver.party', 'replaces.driver.party'])->orderBy('from_on')->get() : collect();

        return [
            'driver' => $driver, 'revealed' => false, 'seesDuties' => $sees, 'duties' => $duties, 'warnings' => Duties::warningsOf(CurrentBusiness::get(), $duties, $today),
            'owes' => Access::allowsAny(['transport.collection.deposit.view', 'core.party.party.view']) ? Drivers::owes($driver) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function form(Driver $driver): array
    {
        return ['driver' => $driver, 'samePerson' => (bool) session('same_person'), 'rows' => (int) Drivers::setting('guarantors')];
    }
}
