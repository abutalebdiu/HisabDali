<?php

namespace App\Modules\EduTutor\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Requests\LessonDayRequest;
use App\Modules\EduBatches\Requests\LessonRequest;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduTutor\Support\Tuitions;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M75.01 Which days of the week and what time at each place, and the week as a list. The times are those of EduBatches (Lessons); a room and a teacher are never asked: it is one person at a home. Written by hand (batch 44). */
class TuitionTimeController extends Controller
{
    use TutorPages;

    /** ?from=2027-01-23: that week, Saturday first. */
    public function week(Request $request): View
    {
        $day = is_string($d = $request->query('from')) && preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $d) === 1 ? $d : Lessons::today();
        $at = CarbonImmutable::parse($day);
        $first = $at->subDays(($at->dayOfWeek + 1) % 7);

        return view('edu_tutor::week', ['days' => Lessons::between(self::business(), $first->toDateString(), $first->addDays(6)->toDateString(), null, Houses::TUTOR), 'quiet' => Tuitions::quiet(self::business(), $first->toDateString(), $first->addDays(6)->toDateString()), 'today' => Lessons::today(), 'first' => $first, 'any' => Tuitions::query(self::business())->exists()]);
    }

    public function create(string $tuition): View
    {
        $row = self::own($tuition);
        abort_unless($row->isOpen(), 404);

        return view('edu_tutor::time', ['place' => $row, 'lesson' => null, 'first' => max($row->starts_on->toDateString(), Lessons::today())]);
    }

    public function store(LessonRequest $request, string $tuition): RedirectResponse
    {
        $row = self::own($tuition);

        return $this->doing(function () use ($request, $row) {
            Lessons::write($row, self::values($request), (string) $request->user()->getKey(), $request->boolean('busy'));

            return redirect()->route('panel.tutor_tuitions.show', $row)->with('success', __('tutor_tuitions.done.time'));
        });
    }

    public function edit(string $lesson): View
    {
        [$s, $row] = self::lesson($lesson);
        abort_unless($row->isOpen(), 404);

        return view('edu_tutor::time', ['place' => $row, 'lesson' => $s, 'first' => max($s->starts_on->toDateString(), Lessons::today())]);
    }

    public function update(LessonRequest $request, string $lesson): RedirectResponse
    {
        [$s, $row] = self::lesson($lesson);

        return $this->doing(function () use ($request, $s, $row) {
            Lessons::change($s, self::values($request), (string) $request->user()->getKey(), $request->boolean('busy'));

            return redirect()->route('panel.tutor_tuitions.show', $row)->with('success', __('tutor_tuitions.done.time'));
        });
    }

    public function stop(LessonDayRequest $request, string $lesson): RedirectResponse
    {
        [$s, $row] = self::lesson($lesson);

        return $this->doing(function () use ($request, $s, $row) {
            Lessons::stop($s, (string) $request->validated('last'));

            return redirect()->route('panel.tutor_tuitions.show', $row)->with('success', __('tutor_tuitions.done.time_stopped'));
        });
    }

    /** @return array<string, mixed> */
    private static function values(LessonRequest $request): array
    {
        return ['room' => null, 'teacher' => null, 'ends_on' => null] + $request->values();
    }

    /** @return array{0: Schedule, 1: EduBatch} only of a place of this tutor, else 404 */
    private static function lesson(string $id): array
    {
        $s = Lessons::find(self::business(), $id);

        return [$s, Tuitions::query(self::business())->where('operation_id', $s->operation_id)->firstOrFail()];
    }
}
