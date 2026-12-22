<?php

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\AttendanceWriter;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrException;
use App\Modules\Hr\Support\HrSettings;
use App\Modules\Hr\Support\ShiftMath;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M79.02 An employee's own attendance with their own login. No permission is
 * asked: the page shows only the employee behind the login, and nobody else
 * can be named in the address. Added by hand (batch 18).
 */
class MyAttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $me = $this->me();
        $business = CurrentBusiness::get();
        $id = (string) $me->getKey();
        $month = is_string($request->query('month')) ? (string) BanglaInput::digits($request->query('month')) : '';
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= substr(Employees::today(), 0, 7) ? $month : substr(Employees::today(), 0, 7);
        $days = AttendanceBook::days($business, [$id], $month)[$id] ?? [];
        $shift = AttendanceBook::shiftOf($me);
        $open = AttendanceWriter::openRow($me);

        return view('hr::attendance.mine', [
            'me' => $me, 'month' => $month, 'days' => $days, 'figures' => AttendanceBook::count($days), 'today' => Employees::today(), 'settings' => HrSettings::of($business), 'shift' => $shift, 'open' => $open,
            'doneToday' => $open === null ? HrAttendance::query()->where('employee_id', $id)->where('day', AttendanceWriter::selfDay($me, $shift))->whereNotNull('in_at')->first() : null,
        ]);
    }

    public function comeIn(Request $request): RedirectResponse
    {
        return $this->press($request, 'in');
    }

    public function goOut(Request $request): RedirectResponse
    {
        return $this->press($request, 'out');
    }

    private function press(Request $request, string $way): RedirectResponse
    {
        $code = is_string($request->input('code')) ? mb_substr((string) BanglaInput::number($request->input('code')), 0, 10) : null;
        $me = $this->me();

        try {
            $row = $way === 'in' ? AttendanceWriter::selfIn($me, $code, (string) $request->user()->getKey()) : AttendanceWriter::selfOut($me, $code, (string) $request->user()->getKey());
        } catch (HrException $e) {
            return redirect()->route('panel.my_attendance.index')->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.my_attendance.index')->with('success', __('hr_attendance.done.self_'.$way, ['time' => Display::digits((string) ShiftMath::clock($way === 'in' ? $row->in_at : $row->out_at))]));
    }

    private function me(): Employee
    {
        return Employees::behind(CurrentBusiness::membership())?->load(['party', 'post', 'shift', 'business']) ?? abort(404);
    }
}
