<?php

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrPost;
use App\Modules\Hr\Models\HrShift;
use App\Modules\Hr\Requests\EmployeeMoveRequest;
use App\Modules\Hr\Requests\EmployeeRequest;
use App\Modules\Hr\Requests\HrReasonRequest;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrException;
use App\Modules\Hr\Support\HrPhotos;
use App\Modules\Hr\Support\HrSettings;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\RequireModule;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M79.01 Employees: list, add, details, change, on leave and left, the farm's workers taken over, the whole NID for one view. Added by hand (batch 18). */
class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $counts = Employee::query()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $counts = collect(Employee::STATES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all();
        $state = in_array($request->query('state'), Employee::STATES, true) ? (string) $request->query('state') : Employee::WORKING;
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $section = $this->sectionId($request);

        return view('hr::employees.index', [
            'employees' => Employee::query()->where('employees.state', $state)->when($section, fn ($q) => $q->where('section_id', $section))->search($search)->with(['party', 'post', 'section', 'membership'])
                ->join('parties', 'parties.id', '=', 'employees.party_id')->orderBy('parties.name')->orderBy('employees.number')->select('employees.*')->paginate((int) HrSettings::get('per_page'))->withQueryString(),
            'counts' => $counts, 'state' => $state, 'search' => $search, 'section' => $section, 'sections' => $this->options('section'),
            'workers' => RequireModule::on(['M07']) ? Employees::workersToTake(CurrentBusiness::get()) : collect(),
        ]);
    }

    public function create(): View
    {
        return view('hr::employees.create', $this->form(new Employee));
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        try {
            $employee = Employees::create(CurrentBusiness::get(), $this->withNewNames($request), $request->file('photo'), (string) $request->user()->getKey(), (bool) $request->validated('same_person'));
        } catch (HrException $e) {
            return back()->withInput($request->except(['nid', 'photo']))->withErrors([$e->field => $e->userMessage()])->with('same_person', $e->reason === 'same_person');
        }

        return redirect()->route('panel.employees.show', $employee)->with('success', __('hr.done.created', ['name' => $employee->displayName()]));
    }

    public function show(Employee $employee): View
    {
        return view('hr::employees.show', $this->details($employee));
    }

    public function edit(Employee $employee): View
    {
        return view('hr::employees.edit', $this->form($employee->load('party')));
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        try {
            Employees::change($employee, $this->withNewNames($request), $request->file('photo'));
        } catch (HrException $e) {
            return back()->withInput($request->except(['nid', 'photo']))->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.employees.show', $employee)->with('success', __('hr.done.updated'));
    }

    public function move(EmployeeMoveRequest $request, Employee $employee): RedirectResponse
    {
        $action = (string) $request->validated('action');

        try {
            Employees::move($employee, $action, (string) $request->validated('day'), $request->validated('reason'), (string) $request->user()->getKey());
        } catch (HrException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.employees.show', $employee)->with('success', __('hr.done.'.$action, ['name' => $employee->displayName()]));
    }

    /** A worker of the farm's list (M07) becomes an employee with one press. */
    public function takeOver(Request $request, Worker $worker): RedirectResponse
    {
        try {
            $employee = Employees::takeOver(CurrentBusiness::get(), $worker, (string) $request->user()->getKey());
        } catch (HrException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('panel.employees.show', $employee)->with('success', __('hr.done.taken_over', ['name' => $employee->displayName()]));
    }

    public function photo(Employee $employee): Response
    {
        return HrPhotos::show($employee);
    }

    public function removePhoto(Employee $employee): RedirectResponse
    {
        Employees::removePhoto($employee);

        return redirect()->route('panel.employees.show', $employee)->with('success', __('hr.done.photo_removed'));
    }

    /** The whole NID number for this one page view, with who asked and why in the change log. */
    public function reveal(HrReasonRequest $request, Employee $employee): View
    {
        abort_if($employee->nid_last4 === null, 404);
        Audit::record('hr.employee.nid_viewed', $employee, summary: __('hr.audit.nid_viewed', ['name' => $employee->auditLabel()], 'bn'), meta: ['reason' => $request->validated('reason')]);

        return view('hr::employees.show', ['revealed' => true] + $this->details($employee));
    }

    /** @return array<string, mixed> */
    private function details(Employee $employee): array
    {
        $employee->load(['party', 'post', 'section', 'shift', 'membership.role', 'steps.user']);
        $business = CurrentBusiness::get();
        $month = substr(Employees::today(), 0, 7);

        return [
            'employee' => $employee, 'revealed' => false, 'month' => $month, 'shift' => AttendanceBook::shiftOf($employee),
            'figures' => AttendanceBook::month($business, [(string) $employee->getKey()], $month)[(string) $employee->getKey()],
            'worker' => RequireModule::on(['M07']) ? Worker::query()->where('party_id', $employee->party_id)->first() : null,
        ];
    }

    /** @return array<string, mixed> */
    private function form(Employee $employee): array
    {
        return [
            'employee' => $employee,
            'posts' => $this->options('post', $employee->post_id), 'sections' => $this->options('section', $employee->section_id),
            'shifts' => HrShift::query()->where(fn ($q) => $q->where('active', true)->when($employee->shift_id, fn ($k) => $k->orWhere('id', $employee->shift_id)))->orderBy('starts_at')->get()
                ->mapWithKeys(fn (HrShift $s) => [(string) $s->getKey() => $s->optionLabel()])->all(),
            'logins' => Employees::freeLogins(CurrentBusiness::get(), $employee->membership_id),
            'samePerson' => (bool) session('same_person'),
        ];
    }

    /** @return array<string, string> */
    private function options(string $kind, ?string $keep = null): array
    {
        return HrPost::query()->where('kind', $kind)->where(fn ($q) => $q->where('active', true)->when($keep, fn ($k) => $k->orWhere('id', $keep)))->orderBy('name')->pluck('name', 'id')->all();
    }

    /** A post or section typed on the form joins the list (or is the one that is there). @return array<string, mixed> */
    private function withNewNames(EmployeeRequest $request): array
    {
        $data = $request->details();

        foreach (['post', 'section'] as $kind) {
            $name = BanglaInput::text((string) $request->validated('new_'.$kind));

            if ($name !== '') {
                $row = HrPost::query()->where('kind', $kind)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first() ?? HrPost::query()->create(['kind' => $kind, 'name' => $name, 'active' => true]);
                $data[$kind.'_id'] = $row->getKey();
            }
        }

        return $data;
    }

    private function sectionId(Request $request): ?string
    {
        $id = $request->query('section');

        return is_string($id) && \Illuminate\Support\Str::isUuid($id) ? $id : null;
    }
}
