<?php

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Models\HrMonth;
use App\Modules\Hr\Models\HrPost;
use App\Modules\Hr\Requests\AttendanceDayRequest;
use App\Modules\Hr\Requests\AttendanceSheetRequest;
use App\Modules\Hr\Requests\HrReasonRequest;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\AttendanceWriter;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrException;
use App\Modules\Hr\Support\HrSettings;
use App\Modules\Hr\Support\MonthClose;
use App\Modules\Hr\Support\ShopCode;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M79.02 Attendance: the day's sheet, one day of one person, the month for all and for one, print and CSV, closing, and the code at the shop. Added by hand (batch 18). */
class HrAttendanceController extends Controller
{
    /** The sheet of one day. */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $day = $this->day($request->query('day'));
        $section = $this->section($request);
        $employees = Employee::query()->thereBetween($day, $day)->when($section, fn ($q) => $q->where('section_id', $section))->with(['party', 'post', 'section', 'shift'])->limit((int) HrSettings::get('sheet_max'))->get()
            ->filter(fn (Employee $e) => $e->wasThereOn($day))->sortBy(fn (Employee $e) => $e->displayName())->values();
        $off = AttendanceBook::daysOff($business, $day, $day);
        $month = substr($day, 0, 7);

        return view('hr::attendance.index', [
            'day' => $day, 'section' => $section, 'sections' => $this->sections(), 'employees' => $employees,
            'rows' => HrAttendance::query()->whereIn('employee_id', $employees->modelKeys())->where('day', $day)->get()->keyBy('employee_id'),
            'farm' => AttendanceBook::labourOn($business, $employees, $day),
            'dayOff' => array_key_exists($day, $off), 'holiday' => $off[$day] ?? null,
            'closed' => AttendanceBook::isClosed($business, $month), 'today' => Employees::today(), 'oldest' => AttendanceWriter::oldest($business), 'settings' => HrSettings::of($business),
        ]);
    }

    public function store(AttendanceSheetRequest $request): RedirectResponse
    {
        $day = (string) $request->validated('day');
        $back = ['day' => $day] + array_filter(['section' => $request->validated('section')]);

        try {
            $written = AttendanceWriter::sheet(CurrentBusiness::get(), $day, $request->marks(), $request->validated('reason'), (string) $request->user()->getKey());
        } catch (HrException $e) {
            return redirect()->route('panel.hr_attendance.index', $back)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.hr_attendance.index', $back)->with('success', $written === 0 ? __('hr_attendance.done.nothing') : __('hr_attendance.done.sheet', ['count' => Display::number($written), 'day' => Display::date(Carbon::parse($day))]));
    }

    /** One person's day with times, note and history. */
    public function dayForm(Employee $employee, string $day): View
    {
        $day = $this->day($day, strict: true);
        $business = CurrentBusiness::get();
        $employee->load(['party', 'shift']);
        $row = HrAttendance::query()->where('employee_id', $employee->getKey())->where('day', $day)->with(['history.user'])->first();

        return view('hr::attendance.day', [
            'employee' => $employee, 'day' => $day, 'row' => $row, 'shift' => AttendanceBook::shiftOf($employee), 'today' => Employees::today(),
            'farm' => AttendanceBook::labourOn($business, collect([$employee]), $day) !== [], 'closed' => AttendanceBook::isClosed($business, substr($day, 0, 7)),
            'editable' => $day >= AttendanceWriter::oldest($business) && $day <= Employees::today() && $employee->wasThereOn($day), 'days' => (int) HrSettings::of($business)['edit_days'],
        ]);
    }

    public function daySave(AttendanceDayRequest $request, Employee $employee, string $day): RedirectResponse
    {
        $day = $this->day($day, strict: true);

        try {
            AttendanceWriter::day($employee->load('party'), $day, $request->details(), $request->validated('reason'), (string) $request->user()->getKey());
        } catch (HrException $e) {
            return redirect()->route('panel.hr_attendance.day', [$employee, $day])->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.hr_attendance.day', [$employee, $day])->with('success', __('hr_attendance.done.day'));
    }

    /** Everybody's month; print=1 is the page for paper. */
    public function month(Request $request): View
    {
        $data = $this->monthData($request);

        return view($request->boolean('print') ? 'hr::attendance.print' : 'hr::attendance.month', $data);
    }

    /** One person's month, day by day; print=1 is the page for paper. */
    public function person(Request $request, Employee $employee): View
    {
        $month = $this->monthOf($request);
        $business = CurrentBusiness::get();
        $id = (string) $employee->load(['party', 'post', 'section'])->getKey();
        $days = AttendanceBook::days($business, [$id], $month)[$id] ?? [];

        return view($request->boolean('print') ? 'hr::attendance.person_print' : 'hr::attendance.person', [
            'employee' => $employee, 'month' => $month, 'days' => $days, 'figures' => AttendanceBook::count($days), 'closed' => AttendanceBook::isClosed($business, $month), 'today' => Employees::today(), 'business' => $business,
        ]);
    }

    /** The month as CSV: figures per employee, then a column for each day. */
    public function csv(Request $request): StreamedResponse
    {
        $data = $this->monthData($request);
        $head = [__('hr.fields.number'), __('hr.fields.name'), __('hr.fields.post_id'), __('hr.fields.section_id')];
        Audit::record('hr.attendance.exported', null, summary: __('hr_attendance.audit.exported', ['month' => $data['month']], 'bn'), meta: ['month' => $data['month'], 'rows' => $data['employees']->count()]);

        return response()->streamDownload(function () use ($data, $head) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, [...$head, ...array_map(fn ($k) => __('hr_attendance.figures.'.$k), [...AttendanceBook::DAYS, 'worked_off', ...AttendanceBook::MINUTES]), ...array_map(fn ($d) => substr($d, 8, 2), $data['dates'])]);

            foreach ($data['employees'] as $employee) {
                $id = (string) $employee->getKey();
                $cells = [$employee->number, $employee->displayName(), $employee->post?->name, $employee->section?->name];
                $figures = $data['figures'][$id];
                \App\Support\Csv::put($out, [
                    // A name that starts like a formula stays a name in Excel.
                    ...array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v, $cells),
                    ...array_map(fn ($k) => $figures[$k], [...AttendanceBook::DAYS, 'worked_off', ...AttendanceBook::MINUTES]),
                    ...array_map(fn ($d) => isset($data['days'][$id][$d]) ? __('hr_attendance.short.'.($data['days'][$id][$d]['mark'] ?? 'not_marked')) : '', $data['dates']),
                ]);
            }

            fclose($out);
        }, 'attendance-'.$data['month'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function close(Request $request): RedirectResponse
    {
        $month = $this->monthOf($request);

        try {
            MonthClose::close(CurrentBusiness::get(), $month, $request->boolean('with_gaps'), (string) $request->user()->getKey());
        } catch (HrException $e) {
            return redirect()->route('panel.hr_attendance.month', ['month' => $month])->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.hr_attendance.month', ['month' => $month])->with('success', __('hr_attendance.done.closed', ['month' => MonthClose::label($month)]));
    }

    public function reopen(HrReasonRequest $request): RedirectResponse
    {
        $month = $this->monthOf($request);

        try {
            MonthClose::reopen(CurrentBusiness::get(), $month, (string) $request->validated('reason'));
        } catch (HrException $e) {
            return redirect()->route('panel.hr_attendance.month', ['month' => $month])->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.hr_attendance.month', ['month' => $month])->with('success', __('hr_attendance.done.reopened', ['month' => MonthClose::label($month)]));
    }

    /** The number for a screen at the shop; the page reads itself again when it changes. */
    public function code(): View
    {
        $business = CurrentBusiness::get();

        return view('hr::attendance.code', ['business' => $business, 'code' => ShopCode::now($business), 'seconds' => ShopCode::secondsLeft(), 'settings' => HrSettings::of($business)]);
    }

    /** @return array<string, mixed> */
    private function monthData(Request $request): array
    {
        $business = CurrentBusiness::get();
        $month = $this->monthOf($request);
        $section = $this->section($request);
        $employees = MonthClose::people($business, $month, $section);
        $days = AttendanceBook::days($business, array_map('strval', $employees->modelKeys()), $month);
        [$from, $to] = AttendanceBook::span($month);

        return [
            'business' => $business, 'month' => $month, 'section' => $section, 'sections' => $this->sections(), 'employees' => $employees, 'days' => $days, 'figures' => array_map(AttendanceBook::count(...), $days),
            'dates' => array_map(fn ($d) => $d->toDateString(), \Carbon\CarbonPeriod::create($from, $to)->toArray()), 'off' => AttendanceBook::daysOff($business, $from, $to), 'today' => Employees::today(),
            'closed' => HrMonth::query()->where('month', $month)->whereNotNull('closed_at')->with('closer')->first(), 'over' => $to < Employees::today(),
        ];
    }

    /** A day in the address: a real one, not to come; today when nothing (or nonsense) is given. */
    private function day(mixed $day, bool $strict = false): string
    {
        $day = is_string($day) ? (string) BanglaInput::digits($day) : '';
        $ok = preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4));
        abort_if($strict && ! $ok, 404);

        return $ok && ($strict || $day <= Employees::today()) ? $day : Employees::today();
    }

    private function monthOf(Request $request): string
    {
        $month = is_string($request->input('month')) ? (string) BanglaInput::digits($request->input('month')) : '';

        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= substr(Employees::today(), 0, 7) ? $month : substr(Employees::today(), 0, 7);
    }

    private function section(Request $request): ?string
    {
        $id = $request->query('section');

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }

    /** @return array<string, string> */
    private function sections(): array
    {
        return HrPost::query()->where('kind', 'section')->orderBy('name')->pluck('name', 'id')->all();
    }
}
