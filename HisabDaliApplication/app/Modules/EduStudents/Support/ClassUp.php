<?php

namespace App\Modules\EduStudents\Support;

use App\Models\Business;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduGroup;
use App\Support\BanglaInput;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M73.01 A whole class goes up at the end of a year: who goes to the next
 * class, who stays in the same one, who has finished. Read first, then done;
 * once: whoever was moved is not in the old class and year any more. Added by
 * hand (batch 43).
 */
final class ClassUp
{
    public const UP = 'up';

    public const STAY = 'stay';

    public const FINISHED = 'finished';

    /** As it was: this one is left out now. */
    public const SKIP = 'skip';

    /** Classes with somebody in them, for each year. @return list<array{group: EduGroup, year: int, n: int}> */
    public static function classes(Business $business): array
    {
        $rows = EduEnrolment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', Houses::SCHOOL)->whereNull('until_on')->groupBy('group_id', 'year')->selectRaw('group_id, year, count(*) as n')->get();
        $groups = Groups::open($business, Houses::SCHOOL);
        $place = $groups->mapWithKeys(fn (EduGroup $g, int $i) => [(string) $g->getKey() => $i]);

        return $rows->filter(fn ($r) => $place->has((string) $r->group_id))->sortBy(fn ($r) => sprintf('%05d-%05d', $r->year, $place[(string) $r->group_id]))
            ->map(fn ($r) => ['group' => $groups[$place[(string) $r->group_id]], 'year' => (int) $r->year, 'n' => (int) $r->n])->values()->all();
    }

    /** @return Collection<int, EduEnrolment> */
    public static function of(Business $business, EduGroup $group, int $year): Collection
    {
        return Students::inGroup($business, Houses::SCHOOL, (string) $group->getKey())->where('year', $year)->values();
    }

    /** The class after this one in the list of the office, a proposal; null after the last one. */
    public static function next(Business $business, EduGroup $group): ?EduGroup
    {
        $later = Groups::open($business, Houses::SCHOOL)->filter(fn (EduGroup $g) => $g->sort > $group->sort || ($g->sort === $group->sort && $g->name !== $group->name));

        return $later->first(fn (EduGroup $g) => (string) $g->section === (string) $group->section) ?? $later->first();
    }

    /**
     * What will happen to each one. $rolls: enrolment id => what was typed; an
     * empty one keeps the old roll for who goes up and stays.
     *
     * @param  array<string, string>  $what  enrolment id => up | stay | finished | skip
     * @param  array<string, mixed>  $rolls
     * @return list<array{row: EduEnrolment, what: string, roll: ?int, problem: ?string}>
     */
    public static function plan(Business $business, EduGroup $from, int $year, ?EduGroup $to, int $newYear, array $what, array $rolls): array
    {
        $plan = [];
        $taken = [];

        foreach (array_filter([$to, $from]) as $g) {
            foreach (Students::inGroup($business, Houses::SCHOOL, (string) $g->getKey())->where('year', $newYear)->whereNotNull('roll') as $e) {
                $taken[$g->getKey().':'.$e->roll] = (string) $e->student_id;
            }
        }

        foreach (self::of($business, $from, $year) as $row) {
            $id = (string) $row->getKey();
            $do = in_array($what[$id] ?? null, [self::UP, self::STAY, self::FINISHED, self::SKIP], true) ? $what[$id] : ($to === null ? self::FINISHED : self::UP);
            $do === self::UP && $to === null && $do = self::FINISHED;
            $typed = array_key_exists($id, $rolls) && is_scalar($rolls[$id]) ? (string) BanglaInput::digits((string) $rolls[$id]) : null;
            $roll = $typed === null ? $row->roll : (ctype_digit($typed) && (int) $typed > 0 && (int) $typed <= (int) EduSettings::get('roll_max') ? (int) $typed : null);
            $problem = $typed !== null && $typed !== '' && $roll === null ? 'roll_bad' : null;

            if (in_array($do, [self::UP, self::STAY], true) && $roll !== null) {
                $key = ($do === self::UP ? $to : $from)->getKey().':'.$roll;
                isset($taken[$key]) && $problem = 'roll_twice';
                $taken[$key] ??= (string) $row->student_id;
            }

            $plan[] = ['row' => $row, 'what' => $do, 'roll' => $roll, 'problem' => $problem];
        }

        return $plan;
    }

    /**
     * @param  array<string, string>  $what
     * @param  array<string, mixed>  $rolls
     * @return array{up: int, stay: int, finished: int}
     *
     * @throws EduException up_year, up_empty, up_rolls and what Students::move() refuses
     */
    public static function run(Business $business, EduGroup $from, int $year, ?EduGroup $to, int $newYear, string $day, array $what, array $rolls, bool $over, string $userId): array
    {
        return DB::transaction(function () use ($business, $from, $year, $to, $newYear, $day, $what, $rolls, $over, $userId) {
            EduSettings::lock($business, Houses::SCHOOL);
            $newYear > $year || throw new EduException('up_year', [], 'new_year');
            $plan = array_filter(self::plan($business, $from, $year, $to, $newYear, $what, $rolls), fn (array $p) => $p['what'] !== self::SKIP);
            $plan === [] && throw new EduException('up_empty');
            array_filter(array_column($plan, 'problem')) === [] || throw new EduException('up_rolls');
            $n = [self::UP => 0, self::STAY => 0, self::FINISHED => 0];

            // Too many for the class? One question for all, not one for each.
            $goes = count(array_filter($plan, fn (array $p) => $p['what'] === self::UP));

            if ($to?->seats !== null && ! $over && ($there = Groups::sizes($business, Houses::SCHOOL)[(string) $to->getKey()] ?? 0) + $goes > $to->seats) {
                throw new EduException('up_full', ['class' => $to->label(), 'n' => EduSettings::num($to->seats), 'all' => EduSettings::num($there + $goes)], 'over');
            }

            foreach ($plan as $p) {
                $student = $p['row']->student;
                match ($p['what']) {
                    self::UP => Students::move($student, (string) $from->getKey(), (string) $to->getKey(), $day, $p['roll'], $newYear, $userId, true),
                    self::STAY => Students::move($student, (string) $from->getKey(), (string) $from->getKey(), $day, $p['roll'], $newYear, $userId, true),
                    self::FINISHED => Students::leave($student, $day, 'finished', $userId),
                };
                $n[$p['what']]++;
            }

            return $n;
        });
    }
}
