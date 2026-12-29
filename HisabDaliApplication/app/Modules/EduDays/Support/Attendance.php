<?php

namespace App\Modules\EduDays\Support;

use App\Models\Business;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Models\EduPresence;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Students;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M74.03 What the attendance says: the sheet of a month, who did not come for days, the last weeks of one student. Reads only. Added by hand (batch 44). */
final class Attendance
{
    /**
     * One batch in a month. Who joined later has empty places before that day; they do not count in his percent.
     *
     * @return array{sessions: Collection<int, EduSession>, rows: list<object{id: string, roll: string, who: string, states: array<string, string>, came: int, late: int, absent: int, told: int, percent: ?int}>, count: array<string, int>} came counts those who were late too
     */
    public static function sheet(EduBatch $batch, string $month, bool $names): array
    {
        $b = Business::query()->findOrFail($batch->business_id);
        $house = Batches::house($batch);
        $sessions = Sessions::query($b, $house)->where('group_id', $batch->group_id)->whereBetween('day', Sessions::span($month))->where('state', EduSession::HELD)->whereNotNull('taken_at')->orderBy('day')->orderBy('from_time')->get();
        $marks = EduPresence::query()->withoutGlobalScope('business')->whereIn('session_id', $sessions->modelKeys())->toBase()->get(['session_id', 'student_id', 'state'])->groupBy('student_id');
        [$first, $last] = Sessions::span($month);
        $in = EduEnrolment::query()->withoutGlobalScope('business')->where('group_id', $batch->group_id)->where('from_on', '<=', $last)->where(fn ($q) => $q->whereNull('until_on')->orWhere(fn ($w) => $w->where('until_on', '>=', $first)->whereColumn('until_on', '>=', 'from_on')))
            ->with('student')->orderByDesc('from_on')->get()->unique('student_id')->filter(fn (EduEnrolment $e) => $e->student !== null && $e->student->wiped_at === null)
            ->sortBy(fn (EduEnrolment $e) => [$e->roll ?? PHP_INT_MAX, $e->student->number]);
        $rows = [];

        foreach ($in as $e) {
            $states = ($marks[(string) $e->student_id] ?? collect())->pluck('state', 'session_id')->all();
            $n = array_count_values($states) + array_fill_keys(EduPresence::STATES, 0);
            $came = $n[EduPresence::PRESENT] + $n[EduPresence::LATE];
            $rows[] = (object) ['id' => (string) $e->student_id, 'roll' => $e->roll === null ? '' : Display::number($e->roll), 'who' => self::who($e->student, $names), 'states' => $states,
                'came' => $came, 'late' => $n[EduPresence::LATE], 'absent' => $n[EduPresence::ABSENT], 'told' => $n[EduPresence::TOLD], 'percent' => $states === [] ? null : (int) round($came * 100 / count($states))];
        }

        return ['sessions' => $sessions, 'rows' => $rows, 'count' => Sessions::month($batch, $month)];
    }

    /** The name for who may see students, else "ছাত্র নং ১২". */
    public static function who(EduStudent $student, bool $names): string
    {
        return $names ? $student->label() : (string) __('edu_students.student_no', ['n' => EduSettings::num($student->number)]);
    }

    /**
     * Students of now who did not come for so many days of lessons one after
     * the other (DaySettings 'in_a_row'). A day on which he came to one of his
     * batches ends it; a day that was told beforehand is passed over.
     *
     * @return Collection<int, object{student: EduStudent, days: int, last: string}> last: the day he last did not come; the longest first
     */
    public static function missing(Business $b, string $house): Collection
    {
        $most = DaySettings::get('in_a_row');
        $from = CarbonImmutable::parse(Lessons::today())->subDays(DaySettings::get('look_back'))->toDateString();
        // Only who was absent often enough at all is looked at closely.
        $ids = DB::table('edu_presences as p')->join('edu_sessions as s', 's.id', '=', 'p.session_id')->join('edu_students as t', 't.id', '=', 'p.student_id')->where('p.business_id', $b->getKey())->where('s.house', $house)->where('s.day', '>=', $from)
            ->where('p.state', EduPresence::ABSENT)->whereNull('t.left_on')->groupBy('p.student_id')->havingRaw('count(distinct s.day) >= ?', [$most])->pluck('p.student_id')->all();

        if ($ids === []) {
            return new Collection;
        }

        $found = [];
        $rows = DB::table('edu_presences as p')->join('edu_sessions as s', 's.id', '=', 'p.session_id')->whereIn('p.student_id', $ids)->where('s.day', '>=', $from)->orderByDesc('s.day')->get(['p.student_id', 's.day', 'p.state'])->groupBy('student_id');

        foreach ($rows as $id => $marks) {
            [$days, $last] = [0, null];

            foreach ($marks->groupBy(fn (object $m) => substr((string) $m->day, 0, 10)) as $day => $of) {
                if ($of->contains(fn (object $m) => in_array($m->state, EduPresence::CAME, true))) {
                    break;
                }

                if ($of->contains('state', EduPresence::ABSENT)) {
                    $days++;
                    $last ??= (string) $day;
                }
            }

            $days >= $most && $found[(string) $id] = [$days, $last];
        }

        // Not who left the batch in which he was missed and sits in none now.
        return $found === [] ? new Collection : Students::query($b, $house)->whereIn('edu_students.id', array_keys($found))->whereHas('current')->with(['current.group'])->orderBy('number')->get()->toBase()
            ->map(fn (EduStudent $s) => (object) ['student' => $s, 'days' => $found[(string) $s->getKey()][0], 'last' => (string) $found[(string) $s->getKey()][1]])->sortByDesc('days')->take(DaySettings::get('missing_max'))->values();
    }

    /** The last month of one student: how often he came, and the days he did not. @return array{all: int, came: int, late: int, days: list<array{day: string, batch: string, state: string}>} */
    public static function of(EduStudent $student): array
    {
        $from = CarbonImmutable::parse(Lessons::today())->subMonthNoOverflow()->toDateString();
        $rows = DB::table('edu_presences as p')->join('edu_sessions as s', 's.id', '=', 'p.session_id')->join('edu_groups as g', 'g.id', '=', 's.group_id')->where('p.business_id', $student->business_id)->where('p.student_id', $student->getKey())->where('s.day', '>', $from)
            ->orderByDesc('s.day')->orderByDesc('s.from_time')->get(['s.day', 'g.name', 'p.state']);

        return ['all' => $rows->count(), 'came' => $rows->whereIn('state', EduPresence::CAME)->count(), 'late' => $rows->where('state', EduPresence::LATE)->count(),
            'days' => $rows->reject(fn (object $r) => $r->state === EduPresence::PRESENT)->map(fn (object $r) => ['day' => substr((string) $r->day, 0, 10), 'batch' => (string) $r->name, 'state' => (string) $r->state])->values()->all()];
    }
}
