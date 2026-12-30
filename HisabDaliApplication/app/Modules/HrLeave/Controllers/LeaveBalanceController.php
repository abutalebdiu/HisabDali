<?php

namespace App\Modules\HrLeave\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrPost;
use App\Modules\Hr\Support\Employees;
use App\Modules\HrLeave\Models\HrLeave;
use App\Modules\HrLeave\Models\HrLeaveAdjust;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Modules\HrLeave\Requests\LeaveAdjustRequest;
use App\Modules\HrLeave\Support\LeaveBalances;
use App\Modules\HrLeave\Support\LeaveBook;
use App\Modules\HrLeave\Support\LeaveException;
use App\Modules\HrLeave\Support\LeaveKinds;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M79.03 What everybody may take in a year and what is left: list, print, CSV, one person, and days put right by hand. Added by hand (batch 19). */
class LeaveBalanceController extends Controller
{
    /** print=1 is the page for paper. */
    public function index(Request $request): View
    {
        return view($request->boolean('print') ? 'hr_leave::leaves.balances_print' : 'hr_leave::leaves.balances', $this->data($request));
    }

    public function csv(Request $request): StreamedResponse
    {
        $data = $this->data($request);
        Audit::record('hr.leave.exported', null, summary: __('hr_leave.audit.exported', ['year' => $data['year']], 'bn'), meta: ['year' => $data['year'], 'rows' => $data['employees']->count()]);

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, [__('hr.fields.number'), __('hr.fields.name'), __('hr.fields.post_id'), __('hr_leave.fields.kind_id'), ...array_map(fn ($k) => __('hr_leave.balance.'.$k), ['given', 'carried', 'adjusted', 'used', 'waiting', 'left'])]);

            foreach ($data['employees'] as $employee) {
                foreach ($data['kinds'] as $kind) {
                    $b = $data['balances'][(string) $employee->getKey()][(string) $kind->getKey()];
                    // A name that starts like a formula stays a name in Excel.
                    $cells = array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v, [$employee->number, $employee->displayName(), $employee->post?->name, $kind->name]);
                    \App\Support\Csv::put($out, [...$cells, ...array_map(fn ($k) => $b[$k] === null ? __('hr_leave.balance.no_limit') : LeaveBook::plain($b[$k]), ['given', 'carried', 'adjusted', 'used', 'waiting', 'left'])]);
                }
            }

            fclose($out);
        }, 'leave-'.$data['year'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function person(Request $request, Employee $employee): View
    {
        $business = CurrentBusiness::get();
        LeaveKinds::ensure($business);
        $year = $this->year($request);
        $kinds = LeaveKinds::of($business, onlyActive: false);

        return view('hr_leave::leaves.person', [
            'employee' => $employee->load(['party', 'post']), 'year' => $year, 'kinds' => $kinds, 'thisYear' => (int) substr(Employees::today(), 0, 4),
            'balances' => LeaveBalances::of($business, collect([$employee]), $kinds, $year)[(string) $employee->getKey()],
            'adjusts' => HrLeaveAdjust::query()->where('employee_id', $employee->getKey())->where('year', $year)->with(['kind', 'user'])->orderByDesc('created_at')->get(),
            'leaves' => HrLeave::query()->where('employee_id', $employee->getKey())->where('from_day', '<=', $year.'-12-31')->where('to_day', '>=', $year.'-01-01')->with('kind')->orderByDesc('from_day')->get(),
        ]);
    }

    /** Days left from before the software, or put right, with a reason; for the year that runs. */
    public function adjust(LeaveAdjustRequest $request, Employee $employee): RedirectResponse
    {
        $kind = HrLeaveKind::query()->findOrFail((string) $request->validated('kind_id'));

        try {
            LeaveBalances::adjust($employee->load('party'), $kind, (int) substr(Employees::today(), 0, 4), $request->halves(), (string) $request->validated('reason'), (string) $request->user()->getKey());
        } catch (LeaveException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.hr_leave.balances.person', $employee)->with('success', __('hr_leave.done.adjusted'));
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $business = CurrentBusiness::get();
        LeaveKinds::ensure($business);
        $year = $this->year($request);
        $section = is_string($request->query('section')) && Str::isUuid($request->query('section')) ? $request->query('section') : null;
        $kinds = LeaveKinds::of($business);
        $employees = Employee::query()->thereBetween($year.'-01-01', $year.'-12-31')->when($section, fn ($q) => $q->where('section_id', $section))->with(['party', 'post'])->get()->sortBy(fn (Employee $e) => $e->displayName())->values();

        return [
            'business' => $business, 'year' => $year, 'thisYear' => (int) substr(Employees::today(), 0, 4), 'kinds' => $kinds, 'employees' => $employees, 'balances' => LeaveBalances::of($business, $employees, $kinds, $year),
            'section' => $section, 'sections' => HrPost::query()->where('kind', 'section')->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }

    private function year(Request $request): int
    {
        $year = is_string($request->query('year')) ? (string) BanglaInput::digits($request->query('year')) : '';
        $now = (int) substr(Employees::today(), 0, 4);

        return preg_match('/^20\d{2}$/', $year) === 1 && (int) $year <= $now + 1 && (int) $year >= $now - 10 ? (int) $year : $now;
    }
}
