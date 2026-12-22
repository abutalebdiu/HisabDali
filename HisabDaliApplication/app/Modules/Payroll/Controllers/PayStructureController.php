<?php

namespace App\Modules\Payroll\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayStructure;
use App\Modules\Payroll\Requests\PayCopyRequest;
use App\Modules\Payroll\Requests\PayReasonRequest;
use App\Modules\Payroll\Requests\PayStructureRequest;
use App\Modules\Payroll\Support\PayMath;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\Payroll\Support\PayrollException;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Modules\Payroll\Support\Payslips;
use App\Modules\Payroll\Support\Structures;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** M79.04 Who is paid how: everybody, one person's pay with its history, new pay from a day on, the same for others. Added by hand (batch 19). */
class PayStructureController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $left = $request->query('show') === 'left';
        $employees = Employee::query()->where('employees.state', $left ? '=' : '<>', Employee::LEFT)->search($search)->with(['party', 'post'])
            ->join('parties', 'parties.id', '=', 'employees.party_id')->orderBy('parties.name')->orderBy('employees.number')->select('employees.*')->paginate((int) PayrollSettings::get('per_page'))->withQueryString();
        $ids = $employees->map(fn (Employee $e) => (string) $e->getKey())->all();
        $rules = PayrollSettings::of($business);
        $now = Structures::onDay($business, $ids, Employees::today());
        Payslips::looked($business, $business, __('payroll.audit.looked_all', [], 'bn'));

        return view('payroll::salaries.index', [
            'employees' => $employees, 'now' => $now, 'whole' => $now->map(fn (PayStructure $s) => PayMath::wholeMonth($s->terms(), $rules))->all(), 'search' => $search, 'left' => $left,
            'missing' => Employee::query()->where('state', '<>', Employee::LEFT)->whereNotIn('id', PayStructure::query()->standing()->select('employee_id'))->count(),
        ]);
    }

    public function show(Employee $employee): View
    {
        $business = CurrentBusiness::get();
        $employee->load(['party', 'post', 'membership']);
        SalaryLook::at($employee);
        $now = Structures::on($employee, Employees::today());

        return view('payroll::salaries.show', [
            'employee' => $employee, 'now' => $now, 'today' => Employees::today(), 'rules' => PayrollSettings::of($business),
            'history' => PayStructure::query()->where('employee_id', $employee->getKey())->with('writer')->orderByDesc('starts_on')->orderByDesc('created_at')->get(), 'lines' => PayRuns::lines($business, (string) $employee->getKey()),
        ]);
    }

    public function create(Employee $employee): View
    {
        $employee->load('party');
        $last = PayStructure::query()->standing()->where('employee_id', $employee->getKey())->orderByDesc('starts_on')->first();
        $rules = PayrollSettings::of(CurrentBusiness::get());
        $kept = $last === null ? [] : [...array_column($last->allowances, 'key'), ...array_column($last->pieces, 'id')];
        $items = PayItem::query()->where(fn ($q) => $q->where('active', true)->orWhereIn('id', array_filter($kept, \Illuminate\Support\Str::isUuid(...))))->orderBy('name')->get();

        return view('payroll::salaries.create', [
            'employee' => $employee, 'last' => $last, 'terms' => $last?->terms() ?? ['over_way' => $rules['over_times'] > 0 ? 'times' : 'none', 'over_times' => $rules['over_times']] + (new PayStructure)->forceFill(['kind' => $employee->pay_kind])->terms(),
            'allowances' => ['house' => __('payroll.items.allowance_house'), 'medical' => __('payroll.items.allowance_medical')] + $items->where('kind', 'allowance')->mapWithKeys(fn ($i) => [(string) $i->id => (string) $i->name])->all(),
            'pieces' => $items->where('kind', 'piece'), 'rules' => $rules, 'startsOn' => $last === null ? $employee->joined_on->toDateString() : Carbon::parse(Employees::today())->startOfMonth()->toDateString(),
        ]);
    }

    public function store(PayStructureRequest $request, Employee $employee): RedirectResponse
    {
        try {
            Structures::add($employee->load(['party', 'business']), (string) $request->validated('starts_on'), $request->terms(), $request->validated('note'), (string) $request->user()->getKey());
        } catch (PayrollException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.salaries.show', $employee)->with('success', __('payroll.done.structure', ['name' => $employee->displayName(), 'day' => Display::date(Carbon::parse($request->validated('starts_on')))]));
    }

    public function takeBack(PayReasonRequest $request, PayStructure $structure): RedirectResponse
    {
        try {
            Structures::takeBack($structure, (string) $request->validated('reason'), (string) $request->user()->getKey());
        } catch (PayrollException $e) {
            return redirect()->route('panel.salaries.show', $structure->employee_id)->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.salaries.show', $structure->employee_id)->with('success', __('payroll.done.taken_back'));
    }

    public function copyForm(PayStructure $structure): View
    {
        abort_if($structure->taken_back_at !== null, 404);
        $people = Employee::query()->where('state', '<>', Employee::LEFT)->whereKeyNot($structure->employee_id)->with(['party', 'post'])->get()->sortBy(fn (Employee $e) => $e->displayName())->values();

        return view('payroll::salaries.copy', [
            'structure' => $structure->load('employee.party'), 'people' => $people, 'now' => Structures::onDay(CurrentBusiness::get(), array_map('strval', $people->modelKeys()), Employees::today()),
            'startsOn' => Carbon::parse(Employees::today())->startOfMonth()->toDateString(),
        ]);
    }

    public function copy(PayCopyRequest $request, PayStructure $structure): RedirectResponse
    {
        abort_if($structure->taken_back_at !== null, 404);
        $out = Structures::copy($structure, (array) $request->validated('employees'), (string) $request->validated('starts_on'), (string) $request->user()->getKey());
        $to = redirect()->route('panel.salaries.index');

        if ($out['left_out'] !== []) {
            $to->with('error', __('payroll.done.copy_left_out', ['names' => implode(', ', array_slice($out['left_out'], 0, 10)), 'count' => Display::number(count($out['left_out']))]));
        }

        return $out['done'] === 0 ? $to : $to->with('success', __('payroll.done.copied', ['count' => Display::number($out['done'])]));
    }
}
