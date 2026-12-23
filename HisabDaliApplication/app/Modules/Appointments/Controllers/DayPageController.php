<?php

namespace App\Modules\Appointments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Support\DayBoard;
use App\Modules\Appointments\Support\DayPlan;
use App\Modules\Appointments\Support\VisitReport;
use App\Modules\Appointments\Support\Visits;
use App\Modules\Appointments\Support\VisitWords;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M42.02 The screen of the waiting room, the day on paper, days off with bookings, and the counts. Added by hand (batch 26). */
class DayPageController extends Controller
{
    /** Serial numbers in big digits; first names only when the address asks for them (?names=1). No mobile, no service. */
    public function screen(Request $request): View
    {
        $business = CurrentBusiness::get();
        $day = VisitWords::today();
        $visits = Visits::query($business)->where('day', $day)->whereIn('state', Appointment::OPEN)->get();
        $plan = DayPlan::of($business, $day, null, $visits);
        $groups = DayBoard::groups($visits, $plan);

        return view('appointments::pages.screen', ['business' => $business, 'names' => $request->boolean('names'), 'active' => $groups['active'], 'waiting' => $groups['waiting']->take(VisitWords::limit('screen_max')), 'more' => max(0, $groups['waiting']->count() - VisitWords::limit('screen_max')), 'plan' => $plan, 'seconds' => VisitWords::limit('screen_seconds')]);
    }

    /** The day on paper; ?staff= one person's part. Mobiles only on wish (?mobiles=1). */
    public function print(Request $request): View
    {
        $business = CurrentBusiness::get();
        $day = AppointmentController::day($request->query('day'));
        $visits = Visits::query($business)->where('day', $day)->where('state', '!=', Appointment::CANCELLED)->orderBy('starts_at')->get();
        $people = $visits->flatMap->lines->pluck('staff')->filter()->unique('id')->sortBy('name')->values();
        $staff = $people->firstWhere('id', $request->query('staff'));

        return view('appointments::pages.print', ['business' => $business, 'day' => $day, 'people' => $people, 'staff' => $staff, 'mobiles' => $request->boolean('mobiles'), 'visits' => $staff === null ? $visits : $visits->filter(fn (Appointment $v) => $v->lines->contains('staff_id', $staff->getKey()))->values()]);
    }

    public function clashes(): View
    {
        // Whoever looks here sees the newest, and the day page then says the same.
        DayBoard::forgetClashes((string) CurrentBusiness::id());

        return view('appointments::pages.clashes', ['clashes' => DayBoard::clashes(CurrentBusiness::get())]);
    }

    /** ?by=hour|weekday|staff|service, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), VisitReport::BY, true) ? (string) $request->query('by') : VisitReport::BY[0];
        $entry = ReportRegistry::find(VisitReport::REPORT);
        $report = VisitReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return VisitReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('appointments::pages.report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => VisitReport::columns($by), 'rows' => array_map(VisitReport::cells(...), $report['rows']), 'totals' => $report['rows'] === [] ? null : VisitReport::cells($report['sums'])]);
    }
}
