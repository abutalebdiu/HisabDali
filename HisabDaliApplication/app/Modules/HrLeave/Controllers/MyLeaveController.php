<?php

namespace App\Modules\HrLeave\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrException;
use App\Modules\HrLeave\Models\HrLeave;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Modules\HrLeave\Requests\LeaveRequest;
use App\Modules\HrLeave\Support\LeaveBalances;
use App\Modules\HrLeave\Support\LeaveException;
use App\Modules\HrLeave\Support\LeaveKinds;
use App\Modules\HrLeave\Support\LeavePapers;
use App\Modules\HrLeave\Support\Leaves;
use App\Modules\HrLeave\Support\LeaveSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M79.03 An employee's own leave with his own login. No permission is asked:
 * the pages show only the employee behind the login. Added by hand (batch 19).
 */
class MyLeaveController extends Controller
{
    public function index(): View
    {
        $me = $this->me();
        $business = CurrentBusiness::get();
        LeaveKinds::ensure($business);
        $kinds = LeaveKinds::of($business);
        $year = (int) substr(Employees::today(), 0, 4);

        return view('hr_leave::mine.index', [
            'me' => $me, 'kinds' => $kinds, 'year' => $year, 'balances' => LeaveBalances::of($business, collect([$me]), $kinds, $year)[(string) $me->getKey()], 'settings' => LeaveSettings::of($business),
            'leaves' => HrLeave::query()->where('employee_id', $me->getKey())->with('kind')->orderByDesc('from_day')->orderByDesc('number')->paginate((int) LeaveSettings::get('per_page')),
        ]);
    }

    public function store(LeaveRequest $request): RedirectResponse
    {
        $me = $this->me();
        $kind = HrLeaveKind::query()->where('active', true)->findOrFail((string) $request->validated('kind_id'));

        try {
            Leaves::ask($me, $kind, $request->details(), $request->file('paper'), (string) $request->user()->getKey(), true);
        } catch (LeaveException|HrException $e) {
            return redirect()->route('panel.my_leave.index')->withInput($request->except('paper'))->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.my_leave.index')->with('success', __('hr_leave.done.asked'));
    }

    public function withdraw(Request $request, HrLeave $leave): RedirectResponse
    {
        $this->mine($leave);

        try {
            Leaves::withdraw($leave, (string) $request->user()->getKey());
        } catch (LeaveException $e) {
            return redirect()->route('panel.my_leave.index')->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.my_leave.index')->with('success', __('hr_leave.done.withdrawn'));
    }

    public function paper(HrLeave $leave): Response
    {
        $this->mine($leave);

        return LeavePapers::show($leave);
    }

    private function me(): Employee
    {
        return Employees::behind(CurrentBusiness::membership())?->load(['party', 'post', 'business']) ?? abort(404);
    }

    private function mine(HrLeave $leave): void
    {
        abort_unless((string) $leave->employee_id === (string) $this->me()->getKey(), 404);
    }
}
