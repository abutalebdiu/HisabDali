<?php

namespace App\Modules\EduDays\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduDays\Requests\SessionRequest;
use App\Modules\EduDays\Support\AbsentSms;
use App\Modules\EduDays\Support\Attendance;
use App\Modules\EduDays\Support\Sessions;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M74.03 Attendance: the lessons of a day as cards, one page for a lesson with
 * everybody "came" beforehand, put right on the same page, an extra lesson.
 * Written by hand (batch 44): a process, no list of rows; Support\Sessions
 * does the work.
 */
class PresenceController extends Controller
{
    use DayPages;

    /** ?day=2027-01-20 */
    public function index(Request $request): View
    {
        [$b, $day] = [self::business(), min(self::dayOf($request), Lessons::today())];

        return view('edu_days::coaching.index', ['day' => $day, 'today' => Lessons::today(), 'lessons' => Sessions::on($b, self::house(), $day), 'record' => self::may('presence.record') && (self::late() || ! Sessions::isOld($day)),
            'names' => self::may('student.view'), 'missing' => $day === Lessons::today() ? Attendance::missing($b, self::house()) : null]);
    }

    /** ?group=, ?day=, ?from= : one lesson of the timetable, or with ?extra=1 and ?until= one beside it */
    public function lesson(Request $request): View|RedirectResponse
    {
        [$b, $day, $from] = [self::business(), self::dayOf($request), self::timeOf($request, 'from')];
        $batch = Batches::ofGroup($b, self::typed($request, 'group'), self::house()) ?? abort(404);
        $row = Sessions::between($b, self::house(), $day, $day, $batch)[$day]->first(fn (object $l) => $l->from === $from && ! $l->off);
        $until = self::timeOf($request, 'until');

        if ($row === null && $request->query('extra') === '1' && $from !== '' && $from < $until && $day <= Lessons::today()) {
            $row = (object) ['batch' => $batch, 'group' => $batch->group, 'day' => $day, 'from' => $from, 'until' => $until, 'room' => null, 'teacher' => null, 'off' => false, 'why' => null, 'planned' => false, 'schedule_id' => null, 'session' => null];
        }

        abort_if($row === null, 404);
        $s = $row->session;
        $names = self::may('student.view');
        $teacher = $row->teacher === null ? null : (string) $row->teacher->getKey();

        return view('edu_days::coaching.lesson', ['l' => $row, 'names' => $names, 'students' => Sessions::students($b, self::house(), (string) $batch->group_id, $day), 'states' => $s === null ? [] : $s->presences()->pluck('state', 'student_id')->all(),
            'record' => $day <= Lessons::today() && self::may('presence.record') && (self::late() || ! Sessions::isOld($day)) && ! ($s !== null && Sessions::isPaid($s)), 'paid' => $s !== null && Sessions::isPaid($s), 'ahead' => $day > Lessons::today(),
            'teachers' => Teachers::options($b, $teacher), 'teacher' => $teacher, 'key' => (string) Str::uuid(), 'tell' => $s !== null && $s->isHeld() && self::may('message.send') ? AbsentSms::state($b, $s) : null]);
    }

    /** An extra lesson: batch, day and time, then the same page as every other lesson. */
    public function extra(Request $request): View|RedirectResponse
    {
        if ($request->query('group') !== null) {
            $values = ['group' => self::typed($request, 'group'), 'day' => self::typed($request, 'day'), 'from' => self::timeOf($request, 'from'), 'until' => self::timeOf($request, 'until')];
            $wrong = match (true) {
                ! Str::isUuid($values['group']) => ['group' => __('edu_days.errors.group')],
                $values['day'] !== self::dayOf($request) || $values['day'] > Lessons::today() => ['day' => __('edu_days.errors.ahead')],
                $values['from'] === '' || $values['until'] <= $values['from'] => ['until' => __('edu_days.errors.times')],
                default => [],
            };

            return $wrong === [] ? redirect()->route('panel.coaching_days.lesson', ['extra' => '1'] + $values) : redirect()->route('panel.coaching_days.extra')->withInput($values)->withErrors($wrong);
        }

        return view('edu_days::coaching.extra', ['batches' => self::batches()->mapWithKeys(fn (EduBatch $b) => [(string) $b->group_id => $b->name()])->all(), 'today' => Lessons::today()]);
    }

    public function store(SessionRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $row = Sessions::write(self::business(), self::house(), ['late' => self::late()] + $request->values(), (string) $request->user()->getKey());
            $day = $row->day->toDateString();
            [$all, $came] = [$row->presences()->count(), $row->presences()->whereIn('state', ['present', 'late'])->count()];
            $words = $row->state === EduSession::MISSED ? __('edu_days.done.missed') : __('edu_days.done.taken', ['came' => Display::number($came), 'all' => Display::number($all)]);
            $to = $row->isHeld() && $came < $all ? route('panel.coaching_days.lesson', ['group' => $row->group_id, 'day' => $day, 'from' => $row->from_time]) : route('panel.coaching_days.index', ['day' => $day]);

            return redirect()->to($to)->with('success', $words);
        });
    }

    public function undo(string $session): RedirectResponse
    {
        return $this->doing(function () use ($session) {
            $row = Sessions::find(self::business(), self::house(), $session);
            Sessions::undo($row, self::late());

            return redirect()->route('panel.coaching_days.index', ['day' => $row->day->toDateString()])->with('success', __('edu_days.done.undone'));
        });
    }
}
