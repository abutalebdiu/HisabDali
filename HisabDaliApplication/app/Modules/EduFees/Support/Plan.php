<?php

namespace App\Modules\EduFees\Support;

use App\Models\Business;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Models\EduFeeTerm;
use App\Modules\EduStudents\Support\Houses;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M73.02, M74.02 What should be asked of whom, by the classes students are
 * in, the rates and what is agreed. It only reads; Charges writes what comes
 * out of it. A row: student_id, enrolment_id, group_id, operation_id,
 * head_id, kind, title, month, due_on, gross_paisa, discount_paisa.
 * Added by hand (batch 43).
 */
final class Plan
{
    /**
     * The monthly fees of a month that are not asked yet: whoever is in a
     * class on any day of it pays the whole month. A school asks by the class
     * he was in for most days of that month, a coaching centre for each batch.
     *
     * @param  list<string>|null  $studentIds  null = everybody
     * @return list<array<string, mixed>>
     */
    public static function month(Business $business, string $house, string $month, ?array $studentIds = null): array
    {
        $heads = Heads::of($business, $house, true)->where('kind', EduFeeHead::MONTHLY)->filter(fn (EduFeeHead $h) => $h->rates->isNotEmpty())->values();

        if ($heads->isEmpty() || $studentIds === []) {
            return [];
        }

        $places = self::places($business, $house, $month, $studentIds);
        // Once in a school, whatever the class; once for each batch of a coaching centre.
        $there = DB::table('edu_charges')->where('business_id', $business->getKey())->where('house', $house)->where('month', $month)->whereNull('voided_at')->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))
            ->get(['student_id', 'head_id', 'group_id'])->mapWithKeys(fn (object $r) => [self::slot($house, $r->student_id, $r->head_id, $r->group_id) => true]);
        $terms = Terms::by($business, $heads->pluck('id')->all(), $studentIds);
        $due = self::due($business, $house, $month);
        $days = self::dueOf($business, $house, $month, $places->pluck('group_id')->all());
        $out = [];

        foreach ($places as $p) {
            foreach ($heads as $head) {
                $mine = self::at($terms[$p->student_id][(string) $head->getKey()] ?? collect(), $p->group_id);
                $gross = self::own($mine, $month) ?? $head->sum($p->group_id, $month);

                if ($gross === null || $gross === 0 || isset($there[self::slot($house, $p->student_id, $head->getKey(), $p->group_id)]) || (! $head->for_all && ! self::takes($mine, $month))) {
                    continue;
                }

                $out[] = self::row($p, $head, (string) $head->name, $month, $days[$p->group_id] ?? $due, $gross, self::discount($mine, $month, $gross));
            }
        }

        return $out;
    }

    /**
     * A single fee for students who are here on a day.
     *
     * @param  list<string>  $studentIds
     * @param  ?list<string>  $groupIds  asked for these classes or batches; null = for the class of each, at a coaching centre for each batch with a sum
     * @return list<array<string, mixed>>
     */
    public static function single(Business $business, string $house, EduFeeHead $head, array $studentIds, ?int $paisa, string $dueOn, string $title, ?array $groupIds = null): array
    {
        $month = substr($dueOn, 0, 7).'-01';
        $terms = Terms::by($business, [(string) $head->getKey()], $studentIds);
        $out = $seen = [];

        foreach (self::now($business, $house, $studentIds) as $p) {
            // One sum for whoever is named: once, whatever batches he has.
            if (($groupIds !== null && ! in_array($p->group_id, $groupIds, true)) || ($groupIds === null && $paisa !== null && isset($seen[$p->student_id]))) {
                continue;
            }

            $gross = $paisa ?? $head->sum($p->group_id, $month);

            if ($gross === null || $gross === 0) {
                continue;
            }

            $seen[$p->student_id] = true;
            $out[] = self::row($p, $head, $title, null, $dueOn, $gross, self::discount(self::at($terms[$p->student_id][(string) $head->getKey()] ?? collect(), $p->group_id), $month, $gross));
        }

        return $out;
    }

    /**
     * The admission fees of one student, by the rates of the day he came: a
     * fee for every class once, one of a class or batch when he joins it.
     *
     * @return list<array<string, mixed>> as above, with ask_key
     */
    public static function admission(Business $business, string $house, string $studentId, string $admittedOn, ?string $leftOn): array
    {
        $heads = Heads::of($business, $house, true)->where('kind', EduFeeHead::ADMISSION);

        if ($heads->isEmpty() || $leftOn !== null) {
            return [];
        }

        $terms = Terms::by($business, $heads->pluck('id')->all(), [$studentId]);
        $out = [];

        foreach ($heads as $head) {
            $mine = $terms[$studentId][(string) $head->getKey()] ?? collect();
            $general = false;

            foreach (self::now($business, $house, [$studentId]) as $p) {
                $day = Houses::batches($house) ? $p->from_on : $admittedOn;
                $month = substr($day, 0, 7).'-01';
                $gross = $head->sum($p->group_id, $month);
                $own = Houses::batches($house) && $gross !== $head->sum(null, $month);

                if ($gross === null || $gross === 0 || ($general && ! $own) || (! $head->for_all && ! self::takes($mine, $month))) {
                    continue;
                }

                $general = $general || ! $own;
                // Asked once (and once for this batch), also when the row was taken back or the day of admission put right since.
                $out[] = self::row($p, $head, (string) $head->name, null, $day, $gross, self::discount($mine, $month, $gross))
                    + ['ask_key' => self::key('admission', $studentId, $own ? $p->group_id : '')];
            }
        }

        return $out;
    }

    /** The day until which a month is expected. */
    public static function due(Business $business, string $house, string $month): string
    {
        return CarbonImmutable::parse($month)->setDay(FeeSettings::of($business, $house)['due_day'])->toDateString();
    }

    /**
     * M75.02 A tutor has a day for each place (edu_batches.due_day): in the
     * month itself, or in the next one where a month is paid when it is over.
     *
     * @param  list<string>  $groupIds
     * @return array<string, string> group id => day; what is not in it goes by due()
     */
    public static function dueOf(Business $business, string $house, string $month, array $groupIds): array
    {
        return $house !== Houses::TUTOR || $groupIds === [] ? [] : DB::table('edu_batches')->where('business_id', $business->getKey())->whereIn('group_id', array_unique($groupIds))->whereNotNull('due_day')->get(['group_id', 'due_day', 'pays'])
            ->mapWithKeys(fn (object $b) => [(string) $b->group_id => self::dueDay($month, (int) $b->due_day, (string) $b->pays)])->all();
    }

    /** @param string $pays ahead: in that month; after: in the next one */
    public static function dueDay(string $month, int $day, string $pays): string
    {
        return CarbonImmutable::parse($month)->addMonthsNoOverflow($pays === 'after' ? 1 : 0)->setDay($day)->toDateString();
    }

    /** What is agreed for this place, or for wherever he pays the fee. @param Collection<int, EduFeeTerm> $terms @return Collection<int, EduFeeTerm> */
    public static function at(Collection $terms, ?string $groupId): Collection
    {
        return $terms->filter(fn (EduFeeTerm $t) => $t->at($groupId))->values();
    }

    /** A sum of his own in this month; one written for this month alone (a part of a month, a pause) goes before the standing one. @param Collection<int, EduFeeTerm> $terms */
    public static function own(Collection $terms, string $month): ?int
    {
        return $terms->filter(fn (EduFeeTerm $t) => $t->kind === EduFeeTerm::OWN && $t->covers($month))
            ->sortByDesc(fn (EduFeeTerm $t) => [$t->why === EduFeeTerm::PAUSE ? 2 : (int) $t->alone(), $t->from_month->toDateString(), (string) $t->created_at, (string) $t->getKey()])->first()?->amount_paisa;
    }

    /** Same words, same key: what is asked once stays once. */
    public static function key(string ...$parts): string
    {
        return (string) \Ramsey\Uuid\Uuid::uuid5('6f2f6d0e-0d43-4c40-9a43-4c5b1d6f9a43', implode('|', $parts));
    }

    /**
     * Who is in which class or batch in a month: for a school one row each,
     * that of the class he was in for most days (mostDays).
     *
     * @param  list<string>|null  $studentIds
     * @return Collection<int, object{student_id: string, id: string, group_id: string, operation_id: ?string, from_on: string}>
     */
    public static function places(Business $business, string $house, string $month, ?array $studentIds = null): Collection
    {
        $last = CarbonImmutable::parse($month)->endOfMonth()->toDateString();
        // A batch of a coaching centre that begins later is not asked yet, also when somebody was admitted before (EduBatches).
        $rows = self::enrolments($business, $house, $studentIds)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('edu_batches as b')->whereColumn('b.group_id', 'e.group_id')->where('b.starts_on', '>', $last))->where('e.from_on', '<=', $last)->where(fn ($q) => $q->whereNull('e.until_on')->orWhere(fn ($w) => $w->where('e.until_on', '>=', $month)->whereColumn('e.until_on', '>=', 'e.from_on')))
            ->orderByDesc('e.from_on')->orderByRaw('e.until_on desc nulls first')->orderByDesc('e.id')->get(self::COLUMNS);

        return $house === Houses::SCHOOL ? $rows->groupBy('student_id')->map(fn (Collection $own) => self::mostDays($own, $month))->values() : $rows->unique(fn (object $r) => $r->student_id.$r->group_id)->values();
    }

    private const COLUMNS = ['e.student_id', 'e.id', 'e.group_id', 'g.operation_id', 'e.from_on', 'e.until_on'];

    /**
     * The place that counts for a month at a school: a class that goes up on 5
     * January pays January as the new class does, one that goes up on 28
     * December pays December as the old one did. The newer one of two halves.
     *
     * @param  Collection<int, object{from_on: string, until_on: ?string}>  $places  all of them in that month
     */
    public static function mostDays(Collection $places, string $month): ?object
    {
        $last = CarbonImmutable::parse($month)->endOfMonth()->toDateString();
        $days = fn (object $p) => (int) CarbonImmutable::parse(max((string) $p->from_on, $month))->diffInDays(CarbonImmutable::parse(min((string) ($p->until_on ?? $last), $last)), false);

        return $places->sort(fn (object $a, object $b) => [$days($b), (string) $b->from_on] <=> [$days($a), (string) $a->from_on])->first();
    }

    /** Where students are now, or will be when they come. @param list<string> $studentIds @return Collection<int, object> */
    private static function now(Business $business, string $house, array $studentIds): Collection
    {
        return self::enrolments($business, $house, $studentIds)->whereNull('e.until_on')->orderBy('e.from_on')->orderBy('e.id')->get(self::COLUMNS);
    }

    /** The newest class or batch of one student, also one he has left; null when there is none. */
    public static function latest(Business $business, string $house, string $studentId): ?object
    {
        return self::enrolments($business, $house, [$studentId])->orderByRaw('e.until_on desc nulls first')->orderByDesc('e.from_on')->orderByDesc('e.id')->first(self::COLUMNS);
    }

    /** @param list<string>|null $studentIds */
    private static function enrolments(Business $business, string $house, ?array $studentIds): \Illuminate\Database\Query\Builder
    {
        return DB::table('edu_enrolments as e')->join('edu_groups as g', 'g.id', '=', 'e.group_id')->where('e.business_id', $business->getKey())->where('e.house', $house)->when($studentIds !== null, fn ($q) => $q->whereIn('e.student_id', $studentIds));
    }

    /** @param Collection<int, EduFeeTerm> $terms */
    public static function takes(Collection $terms, string $month): bool
    {
        return $terms->contains(fn (EduFeeTerm $t) => $t->kind === EduFeeTerm::TAKES && $t->covers($month));
    }

    /** @param Collection<int, EduFeeTerm> $terms */
    public static function discount(Collection $terms, string $month, int $gross): int
    {
        return min($gross, (int) $terms->filter(fn (EduFeeTerm $t) => $t->covers($month))->sum(fn (EduFeeTerm $t) => $t->off($gross)));
    }

    private static function slot(string $house, string $student, ?string $head, ?string $group): string
    {
        return $student.'|'.$head.'|'.(Houses::batches($house) ? $group : '');
    }

    /** @return array<string, mixed> */
    private static function row(object $place, EduFeeHead $head, string $title, ?string $month, string $due, int $gross, int $discount): array
    {
        return ['student_id' => $place->student_id, 'enrolment_id' => $place->id, 'group_id' => $place->group_id, 'operation_id' => $place->operation_id, 'head_id' => (string) $head->getKey(), 'kind' => $head->kind, 'title' => mb_substr($title, 0, 80), 'month' => $month, 'due_on' => $due, 'gross_paisa' => $gross, 'discount_paisa' => $discount];
    }
}
