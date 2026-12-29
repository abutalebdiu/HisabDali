<?php

namespace App\Modules\EduBatches\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Requests\LessonDayRequest;
use App\Modules\EduBatches\Requests\LessonRequest;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\BatchSettings;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M74.01 The timetable: the week by day and by room, today, on paper; a time of lessons written, changed from a day on or ended; one day off or moved, the whole centre closed on a day. Written by hand (batch 43): these are pages of a process, Support\Lessons does the work. */
class LessonController extends Controller
{
    use BatchPages;

    /** ?from=2027-01-16 (any day of the week), ?by=room */
    public function week(Request $request): View
    {
        return view('edu_batches::lessons.week', $this->weekOf($request) + ['by' => $request->query('by') === 'room' ? 'room' : 'day', 'mayManage' => Access::allows('education.coaching.batch.manage'), 'today' => Lessons::today()]);
    }

    /** The week on paper; ?batch=<id> only one. No student, no mobile. */
    public function print(Request $request): View
    {
        $id = $request->query('batch');
        $batch = is_string($id) && $id !== '' ? Batches::find(self::business(), $id) : null;

        return view('edu_batches::lessons.print', $this->weekOf($request, $batch) + ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for(self::business(), 'invoice', paper: 'a4'),
            'title' => __('coaching_batches.print_title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')), 'batch' => $batch, 'times' => $batch === null ? collect() : Lessons::of($batch)]);
    }

    /** ?day=2027-01-20 */
    public function today(Request $request): View
    {
        $b = self::business();
        $day = self::dayOf($request, 'day', Lessons::today());

        return view('edu_batches::lessons.today', ['day' => $day, 'today' => Lessons::today(), 'lessons' => Lessons::on($b, $day, Houses::COACHING), 'closed' => Lessons::closedDays($b, $day)[$day] ?? null, 'mayManage' => Access::allows('education.coaching.batch.manage')]);
    }

    public function create(string $batch): View
    {
        $row = Batches::find(self::business(), $batch);
        abort_unless($row->isOpen(), 404);

        return view('edu_batches::lessons.form', ['batch' => $row, 'lesson' => null, 'first' => max($row->starts_on->toDateString(), Lessons::today())] + $this->lists($row));
    }

    public function store(LessonRequest $request, string $batch): RedirectResponse
    {
        return $this->doing(function () use ($request, $batch) {
            $row = Batches::find(self::business(), $batch);
            Lessons::write($row, $request->values(), (string) $request->user()->getKey(), $request->boolean('same'));

            return redirect()->route('panel.coaching_batches.show', $row)->with('success', __('coaching_batches.done.lesson'));
        });
    }

    public function edit(string $lesson): View
    {
        [$s, $batch] = $this->lesson($lesson);
        abort_unless($batch->isOpen(), 404);

        return view('edu_batches::lessons.form', ['batch' => $batch, 'lesson' => $s, 'first' => max($s->starts_on->toDateString(), Lessons::today())] + $this->lists($batch, $s->party_id === null ? null : (string) $s->party_id));
    }

    public function update(LessonRequest $request, string $lesson): RedirectResponse
    {
        return $this->doing(function () use ($request, $lesson) {
            [$s, $batch] = $this->lesson($lesson);
            Lessons::change($s, $request->values(), (string) $request->user()->getKey(), $request->boolean('same'));

            return redirect()->route('panel.coaching_batches.show', $batch)->with('success', __('coaching_batches.done.lesson_changed'));
        });
    }

    public function stop(LessonDayRequest $request, string $lesson): RedirectResponse
    {
        return $this->doing(function () use ($request, $lesson) {
            [$s, $batch] = $this->lesson($lesson);
            Lessons::stop($s, (string) $request->validated('last'));

            return redirect()->route('panel.coaching_batches.show', $batch)->with('success', __('coaching_batches.done.lesson_stopped'));
        });
    }

    /** ?day=: which day is off or goes to another day */
    public function day(Request $request, string $lesson): View
    {
        [$s, $batch] = $this->lesson($lesson);
        abort_unless($batch->isOpen(), 404);
        $day = self::dayOf($request, 'day', '');
        $days = Lessons::days($s, Lessons::today(), (int) BatchSettings::get('days_shown'));
        $day !== '' && Lessons::falls($s, $day) && ! in_array($day, $days, true) && array_unshift($days, $day);

        return view('edu_batches::lessons.day', ['batch' => $batch, 'lesson' => $s, 'days' => $days, 'day' => $day, 'rooms' => Lessons::rooms(self::business())]);
    }

    public function off(LessonDayRequest $request, string $lesson): RedirectResponse
    {
        return $this->doing(function () use ($request, $lesson) {
            [$s, $batch] = $this->lesson($lesson);
            $moved = $request->moved();
            Lessons::off($s, (string) $request->validated('day'), $request->validated('why'), $moved, $request->boolean('same'));

            return redirect()->route('panel.coaching_batches.show', $batch)->with('success', __('coaching_batches.done.'.($moved === null ? 'lesson_off' : 'lesson_moved')));
        });
    }

    public function back(LessonDayRequest $request, string $lesson): RedirectResponse
    {
        return $this->doing(function () use ($request, $lesson) {
            [$s, $batch] = $this->lesson($lesson);
            Lessons::offBack($s, (string) $request->validated('day'), $request->boolean('same'));

            return redirect()->route('panel.coaching_batches.show', $batch)->with('success', __('coaching_batches.done.lesson_back'));
        });
    }

    /** The whole centre is closed on a day. */
    public function close(LessonDayRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $day = (string) $request->validated('day');
            Lessons::closeDay(self::business(), $day, $request->validated('why'), (string) $request->user()->getKey());

            return redirect()->route('panel.coaching_batches.today', ['day' => $day])->with('success', __('coaching_batches.done.day_closed'));
        });
    }

    public function open(LessonDayRequest $request): RedirectResponse
    {
        $day = (string) $request->validated('day');
        Lessons::openDay(self::business(), $day);

        return redirect()->route('panel.coaching_batches.today', ['day' => $day])->with('success', __('coaching_batches.done.day_opened'));
    }

    /** @return array{0: \App\Models\Schedule, 1: EduBatch} */
    private function lesson(string $id): array
    {
        $s = Lessons::find(self::business(), $id);

        return [$s, Batches::query(self::business())->where('operation_id', $s->operation_id)->firstOrFail()];
    }

    /** @return array<string, mixed> */
    private function lists(EduBatch $batch, ?string $teacher = null): array
    {
        $b = self::business();

        return ['teachers' => Teachers::options($b, $teacher), 'rooms' => Lessons::rooms($b)];
    }

    /** @return array{days: array<string, \Illuminate\Support\Collection<int, object>>, first: string, last: string, before: string, after: string} */
    private function weekOf(Request $request, ?EduBatch $only = null): array
    {
        $first = self::saturday(self::dayOf($request, 'from', Lessons::today()));
        $at = CarbonImmutable::parse($first);
        $last = $at->addDays(6)->toDateString();

        return ['days' => Lessons::between(self::business(), $first, $last, $only, Houses::COACHING), 'first' => $first, 'last' => $last, 'before' => $at->subWeek()->toDateString(), 'after' => $at->addWeek()->toDateString()];
    }
}
