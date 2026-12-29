<?php

namespace App\Modules\EduTutor\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Models\EduFeeTerm;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\Plan;
use App\Modules\EduFees\Support\Terms;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M75.01, M75.02 The places at which a private tutor teaches. A place is one
 * batch (EduBatches, house tutor) with its times, its students, one monthly
 * fee and the day of the month on which it is given. One form writes all of
 * it, or nothing. There are no tables here: every step goes through Batches,
 * Lessons, Students, Heads, Terms and Charges; only the fee date of a batch
 * (due_day, pays, remind) is written here.
 *
 * All places share one fee head with a rate for each place. A student who
 * pays another sum than his place, less or more, has a term of the kind "own"
 * for that place (EduFeeTerm::OWN): a discount could not say more, and a fee
 * head of his own would ask him twice. The same term for one month alone says
 * a part of the first month, and 0 says a month without lessons.
 *
 * Lock: EduSettings::lock, then Charges::lock. Added by hand (batch 44).
 */
final class Tuitions
{
    public const HOUSE = Houses::TUTOR;

    public const PAYS = ['ahead', 'after'];

    /** Words that say nothing of who it is: titles, second names of very many people, numbers. */
    private const TITLES = ['মোহাম্মদ', 'মুহাম্মদ', 'মোহাম্মাদ', 'মোসাম্মৎ', 'মোছাম্মৎ', 'মোছা', 'মোসা', 'বেগম', 'আক্তার', 'খাতুন', 'আব্দুল', 'আবদুল', 'mohammad', 'muhammad', 'mohammed', 'mst', 'begum', 'akter', 'khatun', 'abdul', 'নমুনা', 'এক', 'দুই', 'তিন', 'চার', 'পাঁচ', 'one', 'two', 'three', 'four', 'five'];

    /** What people put behind a name when they speak of somebody's home; '' = the word itself. */
    private const ENDINGS = ['', 'র', 'ের', 'য়ের', 'য়ের', 'দের', 'েদের', 'রা', 'েরা', 'কে', 's'];

    /** @return Builder<EduBatch> */
    public static function query(Business $b): Builder
    {
        return Batches::query($b, self::HOUSE);
    }

    /** One of this tutor, or 404. */
    public static function find(Business $b, string $id): EduBatch
    {
        return Batches::find($b, $id, self::HOUSE);
    }

    /**
     * A new place with its first student: name, days, fee, consent, all or
     * nothing. The same form_key once more gives the place that is there.
     *
     * @param  array<string, mixed>  $data  form_key, place, weekdays, from, until, busy (yes, two places at a time), fee (paisa), due_day, pays, first_month (YYYY-MM-01), first_sum (?paisa), on (first day),
     *                                      and of the student what Students::admit() takes: name, relation, adult, party_id or guardian_name and guardian_mobile, same, again, consent
     *
     * @throws EduException|\App\Modules\EduBatches\Support\BatchException
     */
    public static function create(Business $b, array $data, string $userId): EduBatch
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            EduSettings::lock($b, self::HOUSE);

            if (($there = self::query($b)->where('form_key', $data['form_key'])->first()) !== null) {
                return $there;
            }

            $data = self::first($data);
            self::noName((string) $data['place'], [(string) $data['name']]);
            $batch = self::naming(fn () => Batches::create($b, ['form_key' => $data['form_key'], 'name' => $data['place'], 'starts_on' => $data['on']], $userId, self::HOUSE));
            $batch->forceFill(['due_day' => (int) $data['due_day'], 'pays' => $data['pays']])->save();
            Lessons::write($batch, ['weekdays' => $data['weekdays'], 'from' => $data['from'], 'until' => $data['until'], 'starts_on' => $data['on']], $userId, (bool) ($data['busy'] ?? false));
            Heads::save($b, self::HOUSE, $head = self::head($b), ['name' => $head?->name ?? self::freeName($b), 'kind' => EduFeeHead::MONTHLY, 'for_all' => true], [(string) $batch->group_id => (int) $data['fee']], $data['first_month'], $userId);
            self::admit($b, $batch, ['fee' => null, 'form_key' => Plan::key('tuition', (string) $data['form_key'])] + $data, $userId);

            return $batch;
        });
    }

    /**
     * One more who learns at this place, with the same fee or one of his own.
     *
     * @param  array<string, mixed>  $data  as create() for the student; fee (?paisa, null = as the place), first_month, first_sum, on, form_key
     *
     * @throws EduException
     */
    public static function addStudent(EduBatch $batch, array $data, string $userId): EduStudent
    {
        return DB::transaction(function () use ($batch, $data, $userId) {
            $b = Business::query()->findOrFail($batch->business_id);
            EduSettings::lock($b, self::HOUSE);
            $data = self::first($data);
            self::noName($batch->name(), [(string) $data['name']]);
            $data['on'] >= $batch->starts_on->toDateString() || throw self::no('before_place', ['day' => Display::date($batch->starts_on)], 'on');

            return self::admit($b, $batch, $data, $userId);
        });
    }

    /**
     * The name of a place, the day of the month on which its fee is given and
     * whether a reminder may go out. What is asked for this month and later
     * gets the new day.
     *
     * @param  array{place: string, due_day: int, pays: string, remind: bool}  $data
     *
     * @throws EduException|\App\Modules\EduBatches\Support\BatchException
     */
    public static function change(EduBatch $given, array $data): EduBatch
    {
        return DB::transaction(function () use ($given, $data) {
            EduSettings::lock((string) $given->business_id, self::HOUSE);
            self::noName($data['place'], self::here($given)->map(fn (EduEnrolment $e) => (string) $e->student->name)->all());
            $batch = self::naming(fn () => Batches::change($given, ['name' => $data['place'], 'starts_on' => $given->starts_on->toDateString()]));
            $was = [$batch->due_day, $batch->pays];
            $batch->forceFill(['due_day' => (int) $data['due_day'], 'pays' => $data['pays'], 'remind' => (bool) $data['remind']]);
            $changed = array_keys($batch->getDirty());
            $batch->save();
            $was === [$batch->due_day, $batch->pays] || self::dues($batch);
            $changed === [] || Audit::record('education.tutor.tuition.fee_day', $batch, summary: __('tutor_tuitions.audit.fee_day', ['name' => $batch->name()], 'bn'), meta: ['fields' => $changed], business: (string) $batch->business_id);

            return $batch;
        });
    }

    public static function remind(EduBatch $batch, bool $on): void
    {
        DB::transaction(function () use ($batch, $on) {
            $batch->forceFill(['remind' => $on])->save();
            $batch->wasChanged('remind') && Audit::record('education.tutor.tuition.remind_'.($on ? 'on' : 'off'), $batch, summary: __('tutor_tuitions.audit.remind_'.($on ? 'on' : 'off'), ['name' => $batch->name()], 'bn'), business: (string) $batch->business_id);
        });
    }

    /**
     * Another fee from a month on, for the place and for those who pay their
     * own. Months that are paid, also in part, stay as they are.
     *
     * @param  string  $month  YYYY-MM-01
     * @param  array<string, ?int>  $own  student id => his own sum; null = as the place
     */
    public static function fee(EduBatch $batch, int $paisa, string $month, array $own, string $userId): void
    {
        DB::transaction(function () use ($batch, $paisa, $month, $own, $userId) {
            $b = Business::query()->findOrFail($batch->business_id);
            [$group, $head] = self::locked($b, $batch);
            Heads::later($head, $group, $month);
            $head = Heads::save($b, self::HOUSE, $head, ['name' => $head->name, 'kind' => $head->kind, 'for_all' => true], [$group => $paisa], $month, $userId);

            foreach (self::here($batch) as $e) {
                $id = (string) $e->student_id;

                if (array_key_exists($id, $own)) {
                    // The same as everybody at the place is no sum of his own.
                    $sum = $own[$id] === $paisa ? null : $own[$id];
                    $sum === self::ownSum($e->student, $head, $group, $month) || Terms::own($e->student, $head, $group, $sum, $month, null, $userId);
                }
            }

            Charges::anew($b, self::HOUSE, $group, $month);
        });
    }

    /**
     * No lessons for a month (an exam, a journey): nothing is asked for it.
     * What was paid for it already must be given back first; what is left of a
     * part that was paid is let off.
     *
     * @throws EduException pause_paid
     */
    public static function pause(EduBatch $batch, string $month, string $userId): void
    {
        DB::transaction(function () use ($batch, $month, $userId) {
            $b = Business::query()->findOrFail($batch->business_id);
            [$group, $head] = self::locked($b, $batch);
            $students = self::here($batch)->map(fn (EduEnrolment $e) => $e->student);
            $rows = self::rowsOf($b, $group, $month);
            $rows !== [] && array_sum(array_column($rows, 'owed')) === 0 && array_sum(array_column($rows, 'paid')) > 0 && throw self::no('pause_paid');
            $students->each(fn (EduStudent $s) => Terms::own($s, $head, $group, 0, $month, $month, $userId, EduFeeTerm::PAUSE));
            Charges::anew($b, self::HOUSE, $group, $month);

            foreach (self::rowsOf($b, $group, $month) as $r) {
                $r['owed'] > 0 && Charges::letOff(Charges::find($b, self::HOUSE, $r['id']), null, 'special', $userId);
            }

            Audit::record('education.tutor.tuition.paused', $batch, summary: __('tutor_tuitions.audit.paused', ['name' => $batch->name()], 'bn'), meta: ['month' => substr($month, 0, 7)], business: $b);
        });
    }

    /** The month is taught after all: asked as every month again. */
    public static function pauseBack(EduBatch $batch, string $month, string $userId): void
    {
        DB::transaction(function () use ($batch, $month, $userId) {
            $b = Business::query()->findOrFail($batch->business_id);
            [$group, $head] = self::locked($b, $batch);

            foreach (self::here($batch) as $e) {
                Terms::own($e->student, $head, $group, null, $month, $month, $userId, EduFeeTerm::PAUSE);
            }

            foreach (self::rowsOf($b, $group, $month) as $r) {
                $r['let_off'] > 0 && $r['let_off_why'] === 'special' && Charges::letOffBack(Charges::find($b, self::HOUSE, $r['id']), $userId);
            }

            Charges::anew($b, self::HOUSE, $group, $month);
            Audit::record('education.tutor.tuition.pause_back', $batch, summary: __('tutor_tuitions.audit.pause_back', ['name' => $batch->name()], 'bn'), meta: ['month' => substr($month, 0, 7)], business: $b);
        });
    }

    /**
     * No more lessons at this place after a day. Who learns nowhere else with
     * him has left on that day; what is owed stays owed.
     *
     * @throws EduException|\App\Modules\EduBatches\Support\BatchException
     */
    public static function end(EduBatch $given, string $day, string $userId): void
    {
        DB::transaction(function () use ($given, $day, $userId) {
            EduSettings::lock((string) $given->business_id, self::HOUSE);
            $batch = $given->state === EduBatch::PLANNED ? Batches::start($given) : $given;
            $day = max($day, $batch->starts_on->toDateString());

            foreach (self::here($batch) as $e) {
                $e->student->current()->count() === 1 && Students::leave($e->student, max($day, min($e->student->admitted_on->toDateString(), Lessons::today())), 'finished', $userId);
            }

            Batches::finish($batch, $day, true);
        });
    }

    /** It goes on after all, with those who left because of it (while their guardian's yes stands). */
    public static function goOn(EduBatch $given, string $userId): void
    {
        DB::transaction(function () use ($given, $userId) {
            EduSettings::lock((string) $given->business_id, self::HOUSE);
            $day = $given->closed_on?->toDateString();
            $batch = Batches::reopen($given, (string) __('tutor_tuitions.goes_on', [], 'bn'), true, $userId);

            foreach ($day === null ? [] : EduEnrolment::query()->withoutGlobalScope('business')->where('group_id', $batch->group_id)->where('why', 'left')->with('student.enrolments')->orderBy('id')->get() as $e) {
                $s = $e->student;

                if ($s->left_on?->toDateString() !== $day || $s->left_why !== 'finished' || $s->wiped_at !== null || (Consents::now(Business::query()->findOrFail($s->business_id), self::HOUSE, [(string) $s->getKey()])[(string) $s->getKey()][EduConsent::DATA] ?? null)?->given !== true) {
                    continue;
                }

                Students::back($s, $userId);
            }
        });
    }

    // --------------------------------------------------------------- reading

    /** Who learns here now, or did until the last day of a place that is over. @return Collection<int, EduEnrolment> with student */
    public static function here(EduBatch $batch): Collection
    {
        $b = Business::query()->findOrFail($batch->business_id);

        return $batch->state === EduBatch::CANCELLED ? collect() : Students::inGroup($b, self::HOUSE, (string) $batch->group_id, $batch->state === EduBatch::FINISHED ? $batch->closed_on?->toDateString() : null)->toBase();
    }

    /** What the place pays for one student in a month; null = nothing written. */
    public static function sum(Business $b, EduBatch $batch, string $month): ?int
    {
        return self::head($b)?->sum((string) $batch->group_id, $month);
    }

    /** The own sum of a student in a month; null = as the place. */
    public static function ownSum(EduStudent $student, EduFeeHead $head, string $group, string $month): ?int
    {
        // One written for this month alone does not count here: it is a part of a month or a pause.
        return Terms::of($student)->first(fn ($t) => $t->kind === 'own' && (string) $t->head_id === (string) $head->getKey() && (string) $t->group_id === $group && $t->covers($month) && ! $t->alone())?->amount_paisa;
    }

    /** Months without lessons at a place, out of those that are asked about. @param list<string> $months @return list<string> */
    public static function paused(EduBatch $batch, array $months): array
    {
        $here = self::here($batch)->pluck('student_id')->map(strval(...))->all();

        return $here === [] ? [] : DB::table('edu_fee_terms')->where('group_id', $batch->group_id)->where('why', EduFeeTerm::PAUSE)->whereNull('dropped_at')->whereColumn('from_month', 'until_month')->whereIn('from_month', $months)->whereIn('student_id', $here)
            ->groupBy('from_month')->havingRaw('count(distinct student_id) = ?', [count($here)])->pluck('from_month')->map(fn ($m) => substr((string) $m, 0, 10))->values()->all();
    }

    /**
     * Places and months without lessons between two days: whoever learns there
     * in that month is paused (one who came all the same has lessons).
     *
     * @return array<string, true> "group id|2027-02"
     */
    public static function quiet(Business $b, string $from, string $until): array
    {
        $same = fn ($q) => $q->selectRaw('1')->from('edu_fee_terms as p')->whereColumn('p.student_id', 'e.student_id')->whereColumn('p.group_id', 'e.group_id')->whereColumn('p.from_month', 't.from_month')->where('p.why', EduFeeTerm::PAUSE)->whereNull('p.dropped_at');

        return DB::table('edu_fee_terms as t')->where('t.business_id', $b->getKey())->where('t.why', EduFeeTerm::PAUSE)->whereNull('t.dropped_at')->whereBetween('t.from_month', [substr($from, 0, 7).'-01', $until])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('edu_enrolments as e')->whereColumn('e.group_id', 't.group_id')->whereRaw("e.from_on < t.from_month + interval '1 month'")->where(fn ($w) => $w->whereNull('e.until_on')->orWhereColumn('e.until_on', '>=', 't.from_month'))->whereNotExists($same))
            ->distinct()->get(['t.group_id', 't.from_month'])->mapWithKeys(fn (object $r) => [$r->group_id.'|'.substr((string) $r->from_month, 0, 7) => true])->all();
    }

    /** The fee that every place shares: the oldest monthly one for all that is in use. */
    public static function head(Business $b): ?EduFeeHead
    {
        return Heads::query($b, self::HOUSE)->where('kind', EduFeeHead::MONTHLY)->where('state', EduFeeHead::ACTIVE)->where('for_all', true)->with('rates')->orderBy('created_at')->orderBy('id')->first();
    }

    /** What is asked at a place for a month. @return list<array<string, mixed>> rows of Charges::state */
    public static function rowsOf(Business $b, string $group, string $month): array
    {
        $ids = Charges::table($b, self::HOUSE)->where('c.group_id', $group)->where('c.month', $month)->distinct()->pluck('c.student_id')->map(strval(...))->all();

        return $ids === [] ? [] : array_values(array_filter(array_merge(...array_column(Charges::state($b, self::HOUSE, $ids), 'rows')), fn (array $r) => (string) $r['group_id'] === $group && $r['month'] === $month));
    }

    /** @param array<string, mixed> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): EduException
    {
        return new EduException($reason, $values, $field, 'tutor_tuitions');
    }

    // --------------------------------------------------------------- steps

    /** @param array<string, mixed> $data */
    private static function admit(Business $b, EduBatch $batch, array $data, string $userId): EduStudent
    {
        $group = (string) $batch->group_id;
        $student = Students::admit($b, self::HOUSE, ['groups' => [$group]] + $data, $userId);

        // The same form again: everything stands already.
        if (! $student->wasRecentlyCreated) {
            return $student;
        }

        $head = self::head($b);
        $first = (string) $data['first_month'];
        $now = Charges::thisMonth();
        $sum = $data['fee'] ?? null;
        $sum === null || $sum === $head->sum($group, max($first, $now)) || Terms::own($student, $head, $group, $sum, $first, null, $userId);
        ($data['first_sum'] ?? null) === null || Terms::own($student, $head, $group, (int) $data['first_sum'], $first, $first, $userId);
        // He comes this month and pays from the next one.
        $now < $first && $data['on'] < $first && $head->sum($group, $now) > 0 && Terms::own($student, $head, $group, 0, $now, $now, $userId);
        Charges::lock($b, self::HOUSE);
        Charges::anew($b, self::HOUSE, $group, min($first, $now), (string) $student->getKey());
        self::months($b, $student, $first);

        return $student;
    }

    /**
     * No fee for a month before the first day: it would be asked of nobody
     * and never be missed. A first day further ahead than the form can name
     * takes its own month.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws EduException first_month
     */
    private static function first(array $data): array
    {
        $month = substr((string) $data['on'], 0, 7).'-01';
        $data['first_month'] >= $month || $month > CarbonImmutable::parse(Charges::thisMonth())->addMonth()->toDateString() || throw self::no('first_month', ['day' => Display::date(CarbonImmutable::parse($data['on']))], 'first_month');

        return ['first_month' => max($month, (string) $data['first_month'])] + $data;
    }

    /** Months that are here already are asked at once; those to come come by themselves (MonthRun). */
    private static function months(Business $b, EduStudent $student, string $first): void
    {
        for ($m = CarbonImmutable::parse($first), $now = Charges::thisMonth(); $m->toDateString() <= $now; $m = $m->addMonth()) {
            $month = $m->toDateString();
            Charges::monthOf($b, self::HOUSE, $month) === null && Heads::hasMonthly($b, self::HOUSE, $month) ? Charges::openMonth($b, self::HOUSE, $month, null) : Charges::fill($student, $month);
        }
    }

    /** The locks and what the fee of a place needs. @return array{0: string, 1: EduFeeHead} @throws EduException closed, no_fee */
    private static function locked(Business $b, EduBatch $batch): array
    {
        EduSettings::lock($b, self::HOUSE);
        Charges::lock($b, self::HOUSE);
        $batch->refresh()->isOpen() || throw self::no('closed');

        return [(string) $batch->group_id, self::head($b) ?? throw self::no('no_fee')];
    }

    /** A new fee date holds for what is asked for this month and later, and for the month that is just over where it is paid afterwards. */
    private static function dues(EduBatch $batch): void
    {
        $since = CarbonImmutable::parse(Charges::thisMonth())->subMonths($batch->pays === 'after' ? 1 : 0)->toDateString();
        Charges::lock((string) $batch->business_id, self::HOUSE);

        foreach (EduCharge::query()->withoutGlobalScope('business')->where('business_id', $batch->business_id)->where('house', self::HOUSE)->where('group_id', $batch->group_id)->standing()->where('month', '>=', $since)->get() as $row) {
            $row->forceFill(['due_on' => Plan::dueDay($row->month->toDateString(), $batch->due_day, $batch->pays)])->save();
        }
    }

    /** "মাসিক বেতন", or with a number where a fee of that name is there and meant for something else. */
    private static function freeName(Business $b): string
    {
        $name = (string) __('tutor_tuitions.fee_head', [], 'bn');
        $there = Heads::query($b, self::HOUSE)->pluck('name')->map(fn ($n) => mb_strtolower((string) $n))->all();

        for ($i = 2, $free = $name; in_array(mb_strtolower($free), $there, true); $i++) {
            $free = $name.' '.EduSettings::num($i, 'bn');
        }

        return $free;
    }

    /** The name of a place stands in papers, SMS lists and the books: no name of a child in it. @param list<string> $names @throws EduException place_name */
    private static function noName(string $place, array $names): void
    {
        $words = fn (string $text) => array_values(array_filter(array_map(People::flat(...), preg_split("/[^\p{L}\p{M}']+/u", $text) ?: []), fn (string $w) => mb_strlen($w) >= 3 && ! in_array($w, self::TITLES, true)));

        foreach ($names as $name) {
            $flat = People::flat($name);
            $flat !== '' && mb_strlen($flat) >= 3 && str_contains(People::flat($place), $flat) && throw self::no('place_name', [], 'place');

            // One word of it says it too: "রাফি", "রাফির বাসা", "Rafi's home".
            foreach ($words($name) as $part) {
                foreach ($words($place) as $word) {
                    str_starts_with($word, $part) && in_array(mb_substr($word, mb_strlen($part)), self::ENDINGS, true) && throw self::no('place_name', [], 'place');
                }
            }
        }
    }

    /** What EduStudents says of a class or batch, said of a place. @param \Closure(): EduBatch $do */
    private static function naming(\Closure $do): EduBatch
    {
        try {
            return $do();
        } catch (EduException $e) {
            throw in_array($e->reason, ['same_group', 'groups_max'], true) ? self::no($e->reason, $e->values, 'place') : $e;
        }
    }
}
