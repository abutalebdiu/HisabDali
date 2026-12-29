<?php

namespace App\Modules\EduDays\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Models\EduPresence;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduPay\Support\Reckon;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\EduTutor\Support\Tuitions;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M74.03, M75.03 The only writer of edu_sessions and edu_presences: a lesson
 * was held or was not, who taught, and at a coaching centre who came. What was
 * planned comes out of the timetable (EduBatches\Support\Lessons) and is never
 * copied; a lesson nobody wrote anything about has no row.
 *
 * Never ahead of today. As many days back as DaySettings 'back_days'; older
 * ones only with 'late' (who runs the batches, or the tutor himself: the pages
 * decide). A lesson that stands in the pay of a teacher (EduPay\Support\
 * Reckon) is not changed any more. Lock: the writers of the house one after
 * the other (EduSettings::lock), then the row. Added by hand (batch 44).
 */
final class Sessions
{
    /** Since this text of the consent (EduStudents, lang consent.of_coaching) guardians are told that the attendance is kept, and are asked for SMS about it. */
    public const CONSENT = '2026-12-2';

    // --------------------------------------------------------------- reading

    /** @return Builder<EduSession> */
    public static function query(Business $b, string $house): Builder
    {
        return EduSession::query()->withoutGlobalScope('business')->where('edu_sessions.business_id', $b->getKey())->where('edu_sessions.house', $house);
    }

    /** One of this house, or 404. */
    public static function find(Business $b, string $house, string $id): EduSession
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b, $house)->with(['group', 'teacher'])->findOrFail($id);
    }

    /** What was written for one lesson. */
    public static function at(Business $b, string $house, string $groupId, string $day, string $from): ?EduSession
    {
        return Str::isUuid($groupId) ? self::query($b, $house)->where('group_id', $groupId)->where('day', $day)->where('from_time', $from)->with(['group', 'teacher'])->first() : null;
    }

    /**
     * The lessons of a day by the clock: the planned ones (off ones too) with
     * what was written, and the extra ones.
     *
     * @return Collection<int, object{batch: EduBatch, group: \App\Modules\EduStudents\Models\EduGroup, day: string, from: string, until: string, room: ?string, teacher: ?\App\Modules\Parties\Models\Party, off: bool, why: ?string, planned: bool, schedule_id: ?string, session: ?EduSession}> teacher: who taught, before that who is planned
     */
    public static function on(Business $b, string $house, string $day): Collection
    {
        return self::between($b, $house, $day, $day)[$day];
    }

    /** @return array<string, Collection<int, object>> day => as on(), every day from the first to the last */
    public static function between(Business $b, string $house, string $from, string $until, ?EduBatch $only = null): array
    {
        $planned = Lessons::between($b, $from, $until, $only);
        $rows = self::query($b, $house)->whereBetween('day', [$from, $until])->when($only, fn ($q) => $q->where('group_id', $only->group_id))->with(['group', 'teacher'])->withCount(['presences', 'presences as came_count' => fn ($q) => $q->whereIn('state', EduPresence::CAME)])->get();
        $written = $rows->groupBy(fn (EduSession $s) => $s->day->toDateString());
        $batches = $only !== null ? collect([(string) $only->group_id => $only]) : collect($planned)->flatten(1)->mapWithKeys(fn (object $l) => [(string) $l->batch->group_id => $l->batch]);
        $else = $rows->pluck('group_id')->map(strval(...))->unique()->diff($batches->keys());
        $else->isEmpty() || $batches = $batches->union(Batches::query($b, $house)->whereIn('group_id', $else)->get()->keyBy(fn (EduBatch $x) => (string) $x->group_id));
        // A month a tutor paused (no lessons, no fee) has no planned days; what was taught all the same stands.
        $quiet = $house === Houses::TUTOR ? Tuitions::quiet($b, $from, $until) : [];
        $out = [];

        foreach ($planned as $day => $lessons) {
            $left = ($written[$day] ?? collect())->keyBy(fn (EduSession $s) => $s->group_id.'|'.$s->from_time);
            $list = [];

            foreach ($lessons as $l) {
                if ($l->group->house !== $house) {
                    continue;
                }

                $key = $l->group->getKey().'|'.$l->from;
                $s = $left->get($key);

                // One that is off and was written all the same stands once, as what was written.
                if ($l->off && $lessons->contains(fn (object $o) => ! $o->off && $o->group->getKey() === $l->group->getKey() && $o->from === $l->from)) {
                    continue;
                }

                $left->forget($key);
                $paused = isset($quiet[$l->group->getKey().'|'.substr($day, 0, 7)]);
                $list[] = (object) ['batch' => $l->batch, 'group' => $l->group, 'day' => $day, 'from' => $l->from, 'until' => $s?->until_time ?: $l->until, 'room' => $l->room, 'teacher' => $s === null ? $l->teacher : $s->teacher, 'off' => ($l->off || $paused) && $s === null, 'why' => $paused && ! $l->off ? (string) __('edu_days.tutor.paused') : $l->why, 'planned' => true, 'schedule_id' => (string) $l->schedule->getKey(), 'session' => $s];
            }

            foreach ($left as $s) {
                $batch = $batches->get((string) $s->group_id);
                $batch === null || $list[] = (object) ['batch' => $batch, 'group' => $s->group, 'day' => $day, 'from' => (string) $s->from_time, 'until' => (string) $s->until_time, 'room' => null, 'teacher' => $s->teacher, 'off' => false, 'why' => null, 'planned' => false, 'schedule_id' => null, 'session' => $s];
            }

            $out[$day] = collect($list)->sortBy(fn (object $l) => [$l->from === '' ? '99' : $l->from, mb_strtolower($l->group->label())])->values();
        }

        return $out;
    }

    /**
     * What was really taught, for the pay of teachers and for profit by batch.
     *
     * @return Collection<int, object{id: string, group_id: string, operation_id: string, party_id: ?string, day: string, from: string, until: string, minutes: int, state: string}> only held ones, by day and clock; minutes 0 when no time was written
     */
    public static function taught(Business $b, string $house, string $from, string $until, ?string $partyId = null): Collection
    {
        return self::query($b, $house)->where('edu_sessions.state', EduSession::HELD)->whereBetween('edu_sessions.day', [$from, $until])->when($partyId !== null, fn ($q) => $q->where('edu_sessions.party_id', $partyId))
            ->join('edu_batches', 'edu_batches.group_id', '=', 'edu_sessions.group_id')->orderBy('edu_sessions.day')->orderBy('edu_sessions.from_time')->orderBy('edu_sessions.id')
            ->toBase()->get(['edu_sessions.id', 'edu_sessions.group_id', 'edu_batches.operation_id', 'edu_sessions.party_id', 'edu_sessions.day', 'edu_sessions.from_time', 'edu_sessions.until_time', 'edu_sessions.state'])
            ->map(fn (object $r) => (object) ['id' => (string) $r->id, 'group_id' => (string) $r->group_id, 'operation_id' => (string) $r->operation_id, 'party_id' => $r->party_id === null ? null : (string) $r->party_id, 'day' => substr((string) $r->day, 0, 10),
                'from' => (string) $r->from_time, 'until' => (string) $r->until_time, 'minutes' => EduSession::length((string) $r->from_time, (string) $r->until_time), 'state' => (string) $r->state]);
    }

    /**
     * One batch in a month ("2027-01" or a day in it).
     *
     * @return array{planned: int, held: int, missed: int, extra: int, open: int} planned: lessons of the timetable that are not off; extra: held beside it (counted in held too); open: planned ones up to today nobody wrote anything about
     */
    public static function month(EduBatch $batch, string $month): array
    {
        [$first, $last] = self::span($month);
        $b = Business::query()->findOrFail($batch->business_id);
        $all = collect(self::between($b, Batches::house($batch), $first, $last, $batch))->flatten(1);

        return self::count($all);
    }

    /** @param Collection<int, object> $all as between() gives @return array{planned: int, held: int, missed: int, extra: int, open: int} */
    public static function count(Collection $all): array
    {
        $today = Lessons::today();

        return [
            'planned' => $all->filter(fn (object $l) => $l->planned && ! $l->off)->count(), 'held' => $all->filter(fn (object $l) => $l->session?->isHeld() === true)->count(),
            'missed' => $all->filter(fn (object $l) => $l->session !== null && ! $l->session->isHeld())->count(), 'extra' => $all->filter(fn (object $l) => ! $l->planned && $l->session->isHeld())->count(),
            'open' => $all->filter(fn (object $l) => $l->session === null && ! $l->off && $l->day <= $today)->count(),
        ];
    }

    /** @return array{0: string, 1: string} the first and the last day of a month */
    public static function span(string $month): array
    {
        $d = CarbonImmutable::parse(substr($month, 0, 7).'-01');

        return [$d->toDateString(), $d->endOfMonth()->toDateString()];
    }

    /** Is the day so long ago that only who runs the batches writes it? */
    public static function isOld(string $day): bool
    {
        return $day < CarbonImmutable::parse(Lessons::today())->subDays(DaySettings::get('back_days'))->toDateString();
    }

    /** Does it stand in the pay of a teacher? */
    public static function isPaid(EduSession $s): bool
    {
        return class_exists(Reckon::class) && Reckon::covers((string) $s->getKey());
    }

    /** Who was in the batch on that day, by roll; older = true where the yes was given before the text spoke of the attendance. @return Collection<int, EduEnrolment> */
    public static function students(Business $b, string $house, string $groupId, string $day): Collection
    {
        $rows = Students::inGroup($b, $house, $groupId, $day)->unique('student_id')->filter(fn (EduEnrolment $e) => $e->student !== null && $e->student->wiped_at === null);
        $yes = Consents::now($b, $house, $rows->map(fn (EduEnrolment $e) => (string) $e->student_id)->values()->all());

        // Whose guardian took the consent back is written nowhere any more. older: the yes was given to a text that did not speak of the attendance.
        return $rows->reject(fn (EduEnrolment $e) => ($yes[(string) $e->student_id][EduConsent::DATA] ?? null)?->given === false)
            ->each(fn (EduEnrolment $e) => $e->setAttribute('older', ! Consents::covers($yes[(string) $e->student_id][EduConsent::DATA] ?? null, self::CONSENT)))->values();
    }

    // --------------------------------------------------------------- writing

    /**
     * A lesson was held or was not; the same call puts right what stands there.
     *
     * @param  array<string, mixed>  $data  group (id of edu_groups), day, from ("17:00"; '' only for an extra day without a time), state (held, missed),
     *                                      optional: until (left out = as planned), why (missed: EduSession::WHY), teacher (party id of EduTeacher or null; left out = who is planned),
     *                                      presences (student id => state; only coaching; who is not named came; left out = nobody's attendance is written), extra (a lesson beside the timetable),
     *                                      session (id of the row that is put right; without it a lesson that stands there is not overwritten), late (older days allowed), form_key (uuid)
     *
     * @throws DayException ahead, old, closed, before, after, no_lesson, off, times, why, teacher, there, paid, extra_max
     */
    public static function write(Business $b, string $house, array $data, string $userId): EduSession
    {
        return DB::transaction(function () use ($b, $house, $data, $userId) {
            EduSettings::lock($b, $house);
            $batch = Batches::ofGroup($b, (string) $data['group'], $house) ?? abort(404);
            [$day, $from, $key] = [(string) $data['day'], (string) ($data['from'] ?? ''), $data['form_key'] ?? null];
            $row = self::query($b, $house)->where('group_id', $batch->group_id)->where('day', $day)->where('from_time', $from)->with(['group', 'teacher'])->lockForUpdate()->first();

            // The same form once more.
            if ($row !== null && $key !== null && $row->form_key === strtolower((string) $key)) {
                return $row;
            }

            self::allowed($batch, $day, ! empty($data['late']));
            $held = $data['state'] === EduSession::HELD;
            $why = $held ? null : ($data['why'] ?? null);
            $held || in_array($why, EduSession::WHY, true) || throw new DayException('why', [], 'why');

            if ($row !== null && ($data['session'] ?? null) !== (string) $row->getKey()) {
                // Two taps on the same button of a tutor say the same.
                if ($house === Houses::TUTOR && $row->state === $data['state'] && $row->why === $why) {
                    return $row;
                }

                throw new DayException('there');
            }

            $row !== null && self::isPaid($row) && throw new DayException('paid');
            $plan = self::planned($b, $batch, $day, $from);
            $extra = $row !== null ? $row->extra : ! empty($data['extra']);
            $row === null && $plan === null && ! $extra && throw new DayException('no_lesson');
            $row === null && $plan !== null && $plan->off && ! $extra && throw new DayException('off');
            $until = array_key_exists('until', $data) && $data['until'] !== null ? (string) $data['until'] : (string) ($row?->until_time ?? $plan?->until ?? '');
            ($from === '') === ($until === '') && ($from === '' || $from < $until) || throw new DayException('times', [], 'until');
            $from === '' && ! ($extra && $house === Houses::TUTOR) && throw new DayException('times', [], 'from');
            $row === null && $extra && self::query($b, $house)->where('group_id', $batch->group_id)->where('day', $day)->where('extra', true)->count() >= DaySettings::get('extra_max') && throw new DayException('extra_max', ['n' => Display::number(DaySettings::get('extra_max'))]);
            $new = $row === null;
            $row ??= (new EduSession)->forceFill(['business_id' => $b->getKey(), 'house' => $house, 'group_id' => $batch->group_id, 'day' => $day, 'from_time' => $from, 'extra' => $extra, 'schedule_id' => $extra ? null : $plan?->schedule->getKey(), 'created_by' => $userId]);
            $row->forceFill(['until_time' => $until, 'state' => $data['state'], 'why' => $why, 'party_id' => self::teacher($b, $house, $held, $data, $row->exists ? $row->party_id : $plan?->schedule->party_id, $row->exists ? $row->party_id : null), 'form_key' => $key === null ? null : strtolower((string) $key)]);
            $changed = array_diff(array_keys($row->getDirty()), ['form_key', 'business_id', 'created_by']);
            $row->save();
            $row->setRelation('group', $batch->group)->load('teacher');
            $moved = self::presences($b, $row, $data);

            if ($new || $changed !== [] || $moved > 0) {
                // How many came is no secret of one child; who it was is not written here.
                Audit::record(Houses::key($house, 'lesson.'.($new ? 'written' : 'changed')), $row, summary: (string) Houses::say($house, 'edu_days.audit.'.($new ? $row->state : 'changed'), ['lesson' => $row->auditLabel()], 'bn'), meta: ['day' => $day, 'state' => $row->state, 'extra' => $row->extra], business: $b);
            }

            return $row;
        });
    }

    /** As if nothing had been written: the lesson stands open again, an extra one is gone. @throws DayException old, paid */
    public static function undo(EduSession $given, bool $late = false): void
    {
        DB::transaction(function () use ($given, $late) {
            EduSettings::lock((string) $given->business_id, (string) $given->house);
            $row = EduSession::query()->withoutGlobalScope('business')->whereKey($given->getKey())->with('group')->lockForUpdate()->first();

            if ($row === null) {
                return;
            }

            ! $late && self::isOld($row->day->toDateString()) && throw new DayException('old', ['n' => Display::number(DaySettings::get('back_days'))], 'day');
            self::isPaid($row) && throw new DayException('paid');
            Audit::record(Houses::key((string) $row->house, 'lesson.undone'), $row, summary: (string) Houses::say((string) $row->house, 'edu_days.audit.undone', ['lesson' => $row->auditLabel()], 'bn'), meta: ['day' => $row->day->toDateString(), 'state' => $row->state], business: (string) $row->business_id);
            $row->delete();
        });
    }

    /** The name of a student is taken off, or his guardian took the consent back: his presences go, the lessons stay. */
    public static function wipe(string $studentId): void
    {
        DB::table('edu_presences')->where('student_id', $studentId)->delete();
        AbsentSms::wipe($studentId);
    }

    /** The owner's account is deleted and the business closed with it: who came and who taught goes. */
    public static function forget(string $userId): void
    {
        $mine = fn () => DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('edu_presences')->whereIn('business_id', $mine())->delete();
        AbsentSms::forget($mine()->pluck('id')->all());
        DB::table('edu_sessions')->whereIn('business_id', $mine())->update(['party_id' => null, 'updated_at' => now()]);
    }

    // --------------------------------------------------------------- inside

    /** @throws DayException ahead, old, closed, before, after */
    private static function allowed(EduBatch $batch, string $day, bool $late): void
    {
        $day <= Lessons::today() || throw new DayException('ahead', [], 'day');
        $late || ! self::isOld($day) || throw new DayException('old', ['n' => Display::number(DaySettings::get('back_days'))], 'day');
        in_array($batch->state, [EduBatch::RUNNING, EduBatch::FINISHED], true) || throw new DayException('closed');
        $day >= $batch->starts_on->toDateString() || throw new DayException('before', ['day' => Display::date($batch->starts_on)], 'day');
        $batch->closed_on === null || $day <= $batch->closed_on->toDateString() || throw new DayException('after', ['day' => Display::date($batch->closed_on)], 'day');
    }

    /** The lesson of the timetable at that hour; one that is off only when no other stands there. */
    private static function planned(Business $b, EduBatch $batch, string $day, string $from): ?object
    {
        return $from === '' ? null : Lessons::between($b, $day, $day, $batch)[$day]->filter(fn (object $l) => $l->from === $from)->sortBy(fn (object $l) => $l->off ? 1 : 0)->first();
    }

    /** @param array<string, mixed> $data @throws DayException teacher */
    private static function teacher(Business $b, string $house, bool $held, array $data, ?string $planned, ?string $was): ?string
    {
        // A tutor teaches himself; of a lesson that was not nobody was the teacher.
        if ($house === Houses::TUTOR || ! $held) {
            return null;
        }

        if (! array_key_exists('teacher', $data)) {
            return $planned;
        }

        $id = blank($data['teacher']) ? null : strtolower((string) $data['teacher']);
        $id === null || $id === $was || $id === $planned || EduTeacher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $id)->exists() || throw new DayException('teacher', [], 'teacher');

        return $id;
    }

    /** @param array<string, mixed> $data @return int how many changed */
    private static function presences(Business $b, EduSession $row, array $data): int
    {
        if ($row->house !== Houses::COACHING) {
            return 0;
        }

        if (! $row->isHeld()) {
            $n = DB::table('edu_presences')->where('session_id', $row->getKey())->delete();
            $row->forceFill(['taken_at' => null])->save();

            return $n;
        }

        if (! array_key_exists('presences', $data)) {
            return 0;
        }

        $given = (array) $data['presences'];
        $was = DB::table('edu_presences')->where('session_id', $row->getKey())->pluck('state', 'student_id')->all();
        $n = 0;

        foreach (self::students($b, (string) $row->house, (string) $row->group_id, $row->day->toDateString()) as $e) {
            $id = (string) $e->student_id;
            $state = in_array($given[$id] ?? null, EduPresence::STATES, true) ? $given[$id] : EduPresence::PRESENT;

            if (($was[$id] ?? null) !== $state) {
                DB::table('edu_presences')->upsert([['id' => (string) Str::uuid(), 'business_id' => $b->getKey(), 'session_id' => $row->getKey(), 'student_id' => $id, 'state' => $state, 'created_at' => now(), 'updated_at' => now()]], ['session_id', 'student_id'], ['state', 'updated_at']);
                $n++;
            }

            unset($was[$id]);
        }

        // Who was not in the batch on that day after all.
        $was === [] || $n += DB::table('edu_presences')->where('session_id', $row->getKey())->whereIn('student_id', array_keys($was))->delete();
        ($n > 0 || $row->taken_at === null) && $row->forceFill(['taken_at' => now()])->save();

        return $n;
    }
}
