<?php

namespace App\Modules\EduFees\Support;

use App\Models\Business;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Models\EduFeeTerm;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Houses;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M73.02, M74.02 What is agreed for one student: a fee he takes that is not
 * for all, or a discount. The only writer of edu_fee_terms. A discount makes
 * what is asked smaller; it is no line in the books (rule of M12). What is
 * asked and not paid at all follows at once. Added by hand (batch 43).
 */
final class Terms
{
    /** @return Collection<int, EduFeeTerm> of one student, those that stand, the newest first */
    public static function of(EduStudent $student): Collection
    {
        return EduFeeTerm::query()->withoutGlobalScope('business')->where('student_id', $student->getKey())->whereNull('dropped_at')->with('head')->orderByDesc('from_month')->orderByDesc('created_at')->get()->toBase();
    }

    /**
     * @param  list<string>  $headIds
     * @param  list<string>|null  $studentIds
     * @return array<string, array<string, Collection<int, EduFeeTerm>>> student id => head id => terms
     */
    public static function by(Business $business, array $headIds, ?array $studentIds): array
    {
        return EduFeeTerm::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('dropped_at')->whereIn('head_id', $headIds)->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))->get()->toBase()
            ->groupBy(fn (EduFeeTerm $t) => (string) $t->student_id)->map(fn (Collection $c) => $c->groupBy(fn (EduFeeTerm $t) => (string) $t->head_id)->all())->all();
    }

    /**
     * @param  array{head_id: string, kind: string, percent?: ?int, paisa?: ?int, from: string, until?: ?string, why?: ?string}  $data  from, until: YYYY-MM-01
     *
     * @throws EduException not_head, for_all, one_of_two, term_there, until_before
     */
    public static function add(EduStudent $student, array $data, string $userId): EduFeeTerm
    {
        return DB::transaction(function () use ($student, $data, $userId) {
            $business = Business::query()->findOrFail($student->business_id);
            Charges::lock($business, (string) $student->house);
            $head = Heads::find($business, (string) $student->house, $data['head_id']);
            $head === null || ! $head->isActive() ? throw Charges::no('not_head', [], 'head_id') : null;
            $takes = $data['kind'] === EduFeeTerm::TAKES;
            [$percent, $paisa, $until] = [$takes ? null : ($data['percent'] ?? null), $takes ? null : ($data['paisa'] ?? null), $data['until'] ?? null];
            $takes && $head->for_all && throw Charges::no('for_all', ['fee' => $head->name], 'head_id');
            ! $takes && ($percent === null) === ($paisa === null) && throw Charges::no('one_of_two', [], 'percent');
            $until !== null && $until < $data['from'] && throw Charges::no('until_before', [], 'until');
            // One discount of a fee at a time: nobody has to add them up.
            self::of($student)->contains(fn (EduFeeTerm $t) => (string) $t->head_id === (string) $head->getKey() && $t->kind === $data['kind'] && ($until === null || $t->from_month->toDateString() <= $until) && ($t->until_month === null || $t->until_month->toDateString() >= $data['from']))
                && throw Charges::no('term_there', ['fee' => $head->name], 'head_id');
            $term = (new EduFeeTerm)->forceFill(['business_id' => $business->getKey(), 'student_id' => $student->getKey(), 'head_id' => $head->getKey(), 'kind' => $data['kind'], 'percent' => $percent, 'amount_paisa' => $paisa, 'from_month' => $data['from'], 'until_month' => $until, 'why' => $takes ? null : ($data['why'] ?? 'other'), 'created_by' => $userId]);
            $term->save();
            Charges::settle($student);
            $takes && Charges::fill($student, $data['from'], (string) $head->getKey());
            self::log($student, $head, $takes ? 'takes' : 'discount');

            return $term;
        });
    }

    /**
     * M75.02 A sum of his own at one place from a month on, more or less than
     * the others pay; null = as the place from then on. With $until it is for
     * that month alone (a part of the first month, a pause: $why) and stands
     * beside the lasting one; null then takes only one of the same $why away.
     * What is asked already follows with Charges::anew(), which the caller does
     * once for the whole place. The caller holds the locks.
     *
     * @param  string  $from  YYYY-MM-01
     */
    public static function own(EduStudent $student, EduFeeHead $head, string $groupId, ?int $paisa, string $from, ?string $until, string $userId, ?string $why = null): void
    {
        $why = $until === null ? null : ($why ?? EduFeeTerm::PART);

        foreach (self::of($student)->filter(fn (EduFeeTerm $t) => $t->kind === EduFeeTerm::OWN && (string) $t->head_id === (string) $head->getKey() && (string) $t->group_id === $groupId) as $t) {
            if ($until !== null ? $t->why === $why && $t->from_month->toDateString() === $from : ! $t->alone() && $t->covers($from)) {
                $t->from_month->toDateString() >= $from ? $t->forceFill(['dropped_at' => now()])->save() : $t->forceFill(['until_month' => CarbonImmutable::parse($from)->subMonth()->toDateString()])->save();
            } elseif ($until === null && ! $t->alone() && $t->from_month->toDateString() > $from) {
                $t->forceFill(['dropped_at' => now()])->save();
            }
        }

        $paisa === null || (new EduFeeTerm)->forceFill(['business_id' => $student->business_id, 'student_id' => $student->getKey(), 'head_id' => $head->getKey(), 'group_id' => $groupId, 'kind' => EduFeeTerm::OWN, 'amount_paisa' => $paisa, 'why' => $why, 'from_month' => $from, 'until_month' => $until, 'created_by' => $userId])->save();
        self::log($student, $head, 'own');
    }

    /** From this month on no more; from its first month or before: as if it never was. @param string $month YYYY-MM-01 */
    public static function end(EduFeeTerm $term, string $month): void
    {
        DB::transaction(function () use ($term, $month) {
            $student = $term->student()->firstOrFail();
            Charges::lock((string) $term->business_id, (string) $student->house);
            $from = $term->from_month->toDateString();
            $month <= $from ? $term->forceFill(['dropped_at' => now()])->save() : $term->forceFill(['until_month' => CarbonImmutable::parse($month)->subMonth()->toDateString()])->save();
            Charges::settle($student, $term->kind === EduFeeTerm::TAKES ? (string) $term->head_id : null);
            self::log($student, $term->head()->firstOrFail(), 'ended');
        });
    }

    public static function find(EduStudent $student, ?string $id): ?EduFeeTerm
    {
        return $id !== null && Str::isUuid($id) ? EduFeeTerm::query()->withoutGlobalScope('business')->where('student_id', $student->getKey())->whereNull('dropped_at')->find($id) : null;
    }

    /** Which student and which fee; never how much. */
    private static function log(EduStudent $student, EduFeeHead $head, string $what): void
    {
        Audit::record(Houses::key((string) $student->house, 'fee.term_'.$what), $student, summary: __('edu_fees.audit.term_'.$what, ['student' => $student->auditLabel(), 'fee' => $head->name], 'bn'), business: (string) $student->business_id);
    }
}
