<?php

namespace App\Modules\HrLeave\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrException;
use App\Modules\HrLeave\Models\HrLeave;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Modules\HrLeave\Requests\LeaveDecisionRequest;
use App\Modules\HrLeave\Requests\LeaveRequest;
use App\Modules\HrLeave\Support\LeaveBalances;
use App\Modules\HrLeave\Support\LeaveBook;
use App\Modules\HrLeave\Support\LeaveException;
use App\Modules\HrLeave\Support\LeaveKinds;
use App\Modules\HrLeave\Support\LeavePapers;
use App\Modules\HrLeave\Support\Leaves;
use App\Modules\HrLeave\Support\LeaveSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M79.03 Leave for the office: requests, writing one for an employee, deciding, taking back, who is away when. Added by hand (batch 19). */
class LeaveController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        LeaveKinds::ensure($business);
        $counts = HrLeave::query()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $state = in_array($request->query('state'), HrLeave::STATES, true) ? (string) $request->query('state') : HrLeave::ASKED;
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $today = Employees::today();

        return view('hr_leave::leaves.index', [
            'leaves' => HrLeave::query()->where('state', $state)->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereHas('employee', fn ($e) => $e->search($search))->orWhere('number', 'ilike', '%'.addcslashes((string) BanglaInput::digits($search), '%_\\').'%')))
                ->with(['employee.party', 'employee.post', 'kind'])->orderBy('from_day', $state === HrLeave::ASKED ? 'asc' : 'desc')->orderBy('number')->paginate((int) LeaveSettings::get('per_page'))->withQueryString(),
            'counts' => collect(HrLeave::STATES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(), 'state' => $state, 'search' => $search,
            'away' => HrLeave::query()->where('state', HrLeave::APPROVED)->whereHas('days', fn ($d) => $d->where('live', true)->where('day', $today))->with(['employee.party', 'kind'])->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        LeaveKinds::ensure($business);

        return view('hr_leave::leaves.create', [
            'kinds' => LeaveKinds::of($business), 'employees' => Employee::query()->where('state', '!=', Employee::LEFT)->with('party')->get()->sortBy(fn (Employee $e) => $e->displayName())->mapWithKeys(fn (Employee $e) => [(string) $e->getKey() => $e->displayName().' ('.Display::digits($e->number).')'])->all(),
            'chosen' => is_string($request->query('employee')) ? $request->query('employee') : null, 'day' => is_string($request->query('day')) ? $request->query('day') : null,
        ]);
    }

    public function store(LeaveRequest $request): RedirectResponse
    {
        $employee = Employee::query()->with('business')->findOrFail((string) $request->validated('employee_id'));
        $kind = HrLeaveKind::query()->findOrFail((string) $request->validated('kind_id'));
        $approve = $request->boolean('approve_now') ? ['note' => $request->validated('note'), 'paper_seen' => $request->boolean('paper_seen')] : null;

        return $this->doing(function () use ($request, $employee, $kind, $approve) {
            $leave = Leaves::ask($employee, $kind, $request->details(), $request->file('paper'), (string) $request->user()->getKey(), false, $approve);

            return redirect()->route('panel.hr_leave.show', $leave)->with('success', __('hr_leave.done.'.($approve === null ? 'written' : 'approved'), ['name' => $employee->displayName()]));
        });
    }

    public function show(Request $request, HrLeave $leave): View
    {
        $leave->load(['employee.party', 'employee.post', 'employee.business', 'employee.membership.role', 'kind', 'days', 'asker', 'decider', 'canceller']);
        [$from, $to] = [$leave->from_day->toDateString(), $leave->to_day->toDateString()];
        $plan = $leave->isAsked() ? LeaveBook::plan($leave->employee, $leave->kind, $from, $to, $leave->half_part !== null) : [];
        $year = $leave->from_day->year;

        return view('hr_leave::leaves.show', [
            'leave' => $leave, 'own' => Leaves::isOwn($leave, (string) $request->user()->getKey()), 'plan' => $plan, 'year' => $year,
            'warnings' => $leave->isAsked() ? Leaves::warnings($leave->employee, $leave->kind, $plan, $leave) : [],
            'needsPaper' => $leave->isAsked() && $leave->paper_path === null && Leaves::needsPaper($leave->kind, $plan),
            'balance' => LeaveBalances::of(CurrentBusiness::get(), collect([$leave->employee]), collect([$leave->kind]), $year)[(string) $leave->employee_id][(string) $leave->hr_leave_kind_id],
            'others' => HrLeave::query()->where('state', HrLeave::APPROVED)->whereKeyNot($leave->getKey())->where('employee_id', '!=', $leave->employee_id)->where('from_day', '<=', $to)->where('to_day', '>=', $from)->with(['employee.party', 'kind'])->orderBy('from_day')->limit(20)->get(),
        ]);
    }

    public function approve(LeaveDecisionRequest $request, HrLeave $leave): RedirectResponse
    {
        return $this->doing(function () use ($request, $leave) {
            Leaves::approve($leave, $request->validated('note'), $request->boolean('paper_seen'), (string) $request->user()->getKey());

            return redirect()->route('panel.hr_leave.show', $leave)->with('success', __('hr_leave.done.approved', ['name' => $leave->employee->displayName()]));
        });
    }

    public function refuse(LeaveDecisionRequest $request, HrLeave $leave): RedirectResponse
    {
        return $this->doing(function () use ($request, $leave) {
            Leaves::refuse($leave, (string) $request->validated('note'), (string) $request->user()->getKey());

            return redirect()->route('panel.hr_leave.show', $leave)->with('success', __('hr_leave.done.refused'));
        });
    }

    public function cancel(LeaveDecisionRequest $request, HrLeave $leave): RedirectResponse
    {
        return $this->doing(function () use ($request, $leave) {
            Leaves::cancel($leave, (string) $request->validated('note'), (string) $request->user()->getKey());

            return redirect()->route('panel.hr_leave.show', $leave)->with('success', __('hr_leave.done.cancelled'));
        });
    }

    public function paper(HrLeave $leave): Response
    {
        return LeavePapers::show($leave);
    }

    /** Who is away on which day of a month, months to come too. */
    public function calendar(Request $request): View
    {
        $business = CurrentBusiness::get();
        $month = is_string($request->query('month')) ? (string) BanglaInput::digits($request->query('month')) : '';
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : substr(Employees::today(), 0, 7);
        [$from, $to] = AttendanceBook::span($month);
        $days = LeaveBook::between($business, null, $from, $to);
        $waiting = HrLeave::query()->where('state', HrLeave::ASKED)->where('from_day', '<=', $to)->where('to_day', '>=', $from)->with('kind')->get();
        $people = Employee::query()->whereKey($days->pluck('employee_id')->merge($waiting->pluck('employee_id'))->unique()->all())->with(['party', 'business'])->get()->sortBy(fn (Employee $e) => $e->displayName())->values();
        $grid = [];

        foreach ($waiting as $leave) {
            $employee = $people->firstWhere('id', $leave->employee_id);

            foreach (LeaveBook::plan($employee, $leave->kind, max($from, $leave->from_day->toDateString()), min($to, $leave->to_day->toDateString()), $leave->half_part !== null) as $day => $halves) {
                $grid[(string) $leave->employee_id][$day] = ['halves' => $halves, 'kind' => $leave->kind->name, 'leave' => (string) $leave->getKey(), 'waiting' => true];
            }
        }

        foreach ($days as $day) {
            $grid[(string) $day->employee_id][$day->day->toDateString()] = ['halves' => $day->halves, 'kind' => $day->kind->name, 'leave' => (string) $day->hr_leave_id, 'waiting' => false];
        }

        return view('hr_leave::leaves.calendar', [
            'month' => $month, 'people' => $people, 'grid' => $grid, 'off' => AttendanceBook::daysOff($business, $from, $to), 'today' => Employees::today(),
            'dates' => array_map(fn ($d) => $d->toDateString(), \Carbon\CarbonPeriod::create($from, $to)->toArray()),
        ]);
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (LeaveException|HrException $e) {
            return back()->withInput(request()->except('paper'))->withErrors([$e->field => $e->userMessage()]);
        }
    }
}
