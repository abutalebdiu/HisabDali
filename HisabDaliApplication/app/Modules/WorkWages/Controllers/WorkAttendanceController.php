<?php

namespace App\Modules\WorkWages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Requests\AttendanceSheetRequest;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\AttendanceWriter;
use App\Modules\Hr\Support\HrSettings;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Requests\WorkWageRequest;
use App\Modules\WorkWages\Support\Days;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\WageBook;
use App\Modules\WorkWages\Support\Works;
use App\Support\Access\Access;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** M70.03, M71.03, M72.03 "হাজিরা": the day or the month of the staff as HR has it, and for which order somebody worked. Marks are written by HR's own AttendanceWriter, only for who may do so in HR. Added by hand (batch 42). */
class WorkAttendanceController extends Controller
{
    use WagePages;

    /** ?day=2027-01-16 or ?month=2027-01 */
    public function index(Request $request): View
    {
        [$business, $trade] = [self::business(), self::trade()];
        $today = WageBook::today();
        $ok = fn (mixed $v, array $rules) => is_string($v) && validator(['v' => $v], ['v' => $rules])->passes();
        $month = $ok($request->query('month'), ['date_format:Y-m']) && $request->query('month') <= substr($today, 0, 7) ? (string) $request->query('month') : null;
        $day = $ok($request->query('day'), FieldRules::businessDate()) && $request->query('day') <= $today ? (string) $request->query('day') : $today;
        [$from, $to] = $month === null ? [$day, $day] : AttendanceBook::span($month);
        $staff = self::hrIsOn() ? Employee::query()->thereBetween($from, $to)->with('party:id,name')->limit((int) HrSettings::get('sheet_max'))->get()->sortBy(fn (Employee $e) => $e->displayName())->values() : collect();
        $days = $staff->isEmpty() ? [] : AttendanceBook::days($business, $staff->modelKeys(), substr($from, 0, 7));
        $written = Entries::query($business, $trade)->where('kind', WorkEntry::DAY)->whereBetween('day', [$from, min($to, $today)])->with('operation:id,code,title')->get();

        return self::page('attendance', [
            'day' => $day, 'month' => $month, 'today' => $today, 'staff' => $staff, 'days' => $days, 'counts' => array_map(AttendanceBook::count(...), $month === null ? [] : $days),
            'written' => $month === null ? $written->keyBy(fn (WorkEntry $e) => (string) $e->party_id) : $written->groupBy(fn (WorkEntry $e) => (string) $e->party_id), 'orders' => $month === null ? Works::options($business, $trade) : [],
            'mayMark' => Access::allows('hr.attendance.manage') && $month === null && ! AttendanceBook::isClosed($business, substr($day, 0, 7)) && $day >= AttendanceWriter::oldest($business), 'mayOrder' => self::mayRecord(), 'mayHr' => Access::allows('hr.attendance.view'),
        ]);
    }

    public function mark(AttendanceSheetRequest $request): RedirectResponse
    {
        $day = (string) $request->validated('day');

        return $this->doing(function () use ($request, $day) {
            abort_unless(self::hrIsOn(), 404);
            $n = AttendanceWriter::sheet(self::business(), $day, $request->marks(), $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to(self::to('attendance', ['day' => $day]))->with('success', __('work_wages.attendance.saved', ['n' => Display::number($n)]));
        }, self::to('attendance', ['day' => $day]));
    }

    /** For which order each of these worked that day; empty = none. */
    public function order(WorkWageRequest $request): RedirectResponse
    {
        $day = (string) $request->validated('work_day');

        return $this->doing(function () use ($request, $day) {
            DB::transaction(function () use ($request, $day) {
                $have = Entries::query(self::business(), self::trade())->where('kind', WorkEntry::DAY)->whereDate('day', $day)->pluck('operation_id', 'party_id')->all();

                foreach ((array) $request->validated('orders') as $party => $operation) {
                    // Only what changed: a day that is reckoned stays as it is.
                    ($have[strtolower((string) $party)] ?? null) === ($operation ?: null) || Days::order(self::business(), self::trade(), (string) $party, $day, $operation ?: null, (string) $request->user()->getKey());
                }
            });

            return redirect()->to(self::to('attendance', ['day' => $day]))->with('success', __('work_wages.attendance.ordered'));
        }, self::to('attendance', ['day' => $day]));
    }

    private static function hrIsOn(): bool
    {
        return People::hrOn(self::business());
    }
}
