<?php

namespace App\Modules\EduPay\Support;

use App\Models\Business;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduFees\Support\Plan;
use App\Modules\EduPay\Models\EduPayLine;
use App\Modules\EduPay\Models\EduPayRate;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\MosquePay\Support\MosquePay;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M74.04 What the teachers of a coaching centre earned in a month and what is
 * not on a slip yet. It only reads; Slips writes what comes out of it.
 *
 *   by the class     each class he really taught (EduDays\Support\Sessions), at
 *                    the rate of that day, once (edu_pay_lines.session_id)
 *   by the student   each student who was in the batch in that month (the rule
 *                    of the monthly fee: EduFees\Support\Plan::places), for the
 *                    batches he teaches in the timetable of that month; who
 *                    comes later stands on the next slip
 *
 * For a batch the rate that counts on the 1st of the month says which of the
 * two it is. What cannot be worked out is told and never guessed: no rate, a
 * lesson nobody wrote anything about, a class in a batch that is not his.
 * Added by hand (batch 44).
 */
final class Reckon
{
    /** Does this class stand on a slip? Then its attendance and its teacher are not changed any more (EduDays). */
    public static function covers(string $sessionId): bool
    {
        return DB::table('edu_pay_lines')->where('session_id', $sessionId)->whereNull('undone_at')->exists();
    }

    /**
     * Everybody who has something to do with the month, by name.
     *
     * @param  ?string  $until  a day of the month: classes until then; null = its last day, today at the latest
     * @param  list<string>|null  $teacherIds  only these; they come also when there is nothing
     * @return list<array{teacher: EduTeacher, lines: list<array{kind: string, group_id: string, operation_id: ?string, name: string, n: int, rate_id: string, rate_paisa: int, sum: int, sessions: list<string>, shared: list<string>}>, sum: int, open: list<array{why: string, name: string, n: int}>, hr: bool, seen: string, slips: int}>
     */
    public static function month(Business $b, string $month, ?string $until = null, ?array $teacherIds = null): array
    {
        [$first, $until] = [$month.'-01', self::until($month, $until)];
        $everybody = Teachers::query($b)->get()->keyBy(fn (EduTeacher $t) => (string) $t->party_id);
        $teachers = $teacherIds === null ? $everybody : $everybody->filter(fn (EduTeacher $t) => in_array((string) $t->getKey(), $teacherIds, true));
        $times = self::times($b, $month);
        $taught = Sessions::taught($b, Houses::COACHING, $first, $until)->groupBy(fn (object $s) => (string) $s->party_id);
        $waiting = self::waiting($b, $first, $until);
        $batches = Batches::query($b)->get()->keyBy(fn (EduBatch $x) => (string) $x->group_id);
        $covered = array_flip(EduPayLine::query()->withoutGlobalScope('business')->whereNull('undone_at')->whereIn('session_id', $taught->flatten(1)->pluck('id'))->pluck('session_id')->all());
        $before = self::before($b, $month);
        $rates = Rates::table($b);
        $salaried = Salaried::in($b, $month, $teachers->keys()->map(strval(...))->all());
        $students = null;
        $out = [];

        foreach ($teachers as $party => $t) {
            $id = (string) $t->getKey();
            [$own, $mine, $his] = [$rates[$id] ?? collect(), $times[$party] ?? [], ($taught[$party] ?? collect())->groupBy('group_id')];
            [$lines, $open] = [[], []];
            $was = $before['kinds'][$id] ?? [];

            foreach (array_unique([...array_keys($mine), ...$his->keys()->all()]) as $g) {
                $batch = $batches->get($g);

                if ($batch === null) {
                    continue;
                }

                $row = ['group_id' => (string) $g, 'operation_id' => $batch->operation_id, 'name' => $batch->name()];
                $say = function (string $why, int $n) use (&$open, $row) {
                    $open[] = ['why' => $why, 'name' => $row['name'], 'n' => $n];
                };
                $held = ($his[$g] ?? collect())->reject(fn (object $s) => isset($covered[$s->id]));
                $base = Rates::counting($own, (string) $g, $first);
                // "Nothing" by the student is no way of paying the month: a rate by the class may begin in the middle of it.
                $byStudent = $base?->kind === EduPayRate::STUDENT && $base->amount_paisa > 0;
                $other = $was[$g] ?? null;

                // The rate became the other kind after this month was reckoned: no month is paid both ways.
                if ($other !== null && $other !== ($byStudent ? EduPayRate::STUDENT : EduPayRate::LESSON)) {
                    ($byStudent || $held->isNotEmpty()) && $say('other_way', $held->count());

                    continue;
                }

                if ($byStudent) {
                    if (! isset($mine[$g])) {
                        $held->isEmpty() || $say('stand_in', $held->count());

                        continue;
                    }

                    $students ??= Plan::places($b, Houses::COACHING, $first)->filter(fn (object $p) => substr((string) $p->from_on, 0, 10) <= $until)->countBy('group_id')->all();
                    $n = ($students[$g] ?? 0) - ($before['students'][$id][$g] ?? 0);
                    $n > 0 && $lines[] = $row + ['kind' => EduPayRate::STUDENT, 'n' => $n, 'rate_id' => (string) $base->getKey(), 'rate_paisa' => $base->amount_paisa, 'sum' => $n * $base->amount_paisa, 'sessions' => [], 'shared' => self::others($times, $rates, $everybody, $party, (string) $g, $first)];
                    $n < 0 && $say('fewer', -$n);

                    continue;
                }

                $none = 0;
                $sums = [];

                foreach ($held as $s) {
                    $rate = Rates::counting($own, (string) $g, $s->day);
                    if ($rate === null) {
                        $none++;
                    } elseif ($rate->amount_paisa > 0) {
                        $sums[(string) $rate->getKey()] ??= ['rate' => $rate, 'ids' => []];
                        $sums[(string) $rate->getKey()]['ids'][] = $s->id;
                    }
                }

                foreach ($sums as $rateId => ['rate' => $rate, 'ids' => $ids]) {
                    $lines[] = $row + ['kind' => EduPayRate::LESSON, 'n' => count($ids), 'rate_id' => $rateId, 'rate_paisa' => $rate->amount_paisa, 'sum' => count($ids) * $rate->amount_paisa, 'sessions' => $ids, 'shared' => []];
                }

                // Lessons nobody wrote anything about; who gets nothing for them waits for nothing.
                $quiet = array_filter($waiting[$party][$g] ?? [], fn (string $day) => Rates::counting($own, (string) $g, $day)?->amount_paisa !== 0);
                ($none > 0 || ($quiet !== [] && Rates::counting($own, (string) $g, max($quiet)) === null)) && $say('no_rate', $none);
                $quiet === [] || $say('not_written', count($quiet));
            }

            $hr = isset($salaried[$party]);
            $hr && [$lines, $open] = [[], []];
            $slips = $before['slips'][$id] ?? 0;

            if ($teacherIds === null && $lines === [] && $open === [] && $slips === 0 && ! ($hr && $mine !== [])) {
                continue;
            }

            usort($lines, fn (array $x, array $y) => [$x['name'], $x['rate_paisa']] <=> [$y['name'], $y['rate_paisa']]);
            $out[] = ['teacher' => $t, 'lines' => $lines, 'sum' => array_sum(array_column($lines, 'sum')), 'open' => $open, 'hr' => $hr, 'seen' => self::seen($lines), 'slips' => $slips];
        }

        usort($out, fn (array $x, array $y) => [mb_strtolower($x['teacher']->name()), (string) $x['teacher']->getKey()] <=> [mb_strtolower($y['teacher']->name()), (string) $y['teacher']->getKey()]);

        return $out;
    }

    /** One teacher. @return array<string, mixed> as a row of month() */
    public static function of(Business $b, EduTeacher $t, string $month, ?string $until = null): array
    {
        return self::month($b, $month, $until, [(string) $t->getKey()])[0];
    }

    /** Classes of a month that were held but nobody wrote who taught. @return array<string, int> name of the batch => how many */
    public static function nobody(Business $b, string $month, ?string $until = null): array
    {
        $rows = Sessions::taught($b, Houses::COACHING, $month.'-01', self::until($month, $until))->whereNull('party_id')->countBy('group_id');

        return $rows->isEmpty() ? [] : Batches::query($b)->whereIn('group_id', $rows->keys())->get()->mapWithKeys(fn (EduBatch $x) => [$x->name() => $rows[(string) $x->group_id]])->all();
    }

    /** The last day that is reckoned. */
    public static function until(string $month, ?string $until = null): string
    {
        $last = min(CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString(), self::today());

        return $until === null || $until < $month.'-01' ? $last : min($until, $last);
    }

    public static function today(): string
    {
        return Lessons::today();
    }

    /** "জানুয়ারি ২০২৭" */
    public static function name(string $month, ?string $locale = null): string
    {
        return MosquePay::month($month, $locale);
    }

    /** "৮টি ক্লাস", "১২ জন ছাত্র" */
    public static function many(string $kind, int $n, ?string $locale = null): string
    {
        return (string) __('edu_pay.many.'.$kind, ['n' => Display::number($n)], $locale);
    }

    /** What the page showed: when it is something else by now, it is shown again before it is written. @param list<array<string, mixed>> $lines */
    private static function seen(array $lines): string
    {
        return array_sum(array_column($lines, 'sum')).'-'.array_sum(array_column($lines, 'n'));
    }

    /** Which batches each teaches in the timetable of the month. @return array<string, array<string, true>> party => group => true */
    private static function times(Business $b, string $month): array
    {
        $first = $month.'-01';
        $rows = Lessons::query($b)->whereNotNull('schedules.party_id')->where('schedules.starts_on', '<=', CarbonImmutable::parse($first)->endOfMonth()->toDateString())->where(fn ($q) => $q->whereNull('schedules.ends_on')->orWhere(fn ($w) => $w->where('schedules.ends_on', '>=', $first)->whereColumn('schedules.ends_on', '>=', 'schedules.starts_on')))
            ->join('edu_batches as eb', 'eb.operation_id', '=', 'schedules.operation_id')->join('edu_groups as eg', 'eg.id', '=', 'eb.group_id')->where('eg.house', Houses::COACHING)->toBase()->get(['schedules.party_id', 'eb.group_id']);
        $out = [];

        foreach ($rows as $r) {
            $out[(string) $r->party_id][(string) $r->group_id] = true;
        }

        return $out;
    }

    /** Lessons of the timetable that are over and nobody wrote anything about. @return array<string, array<string, list<string>>> party => group => days */
    private static function waiting(Business $b, string $first, string $until): array
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $out = [];

        foreach (Sessions::between($b, Houses::COACHING, $first, $until) as $day => $lessons) {
            foreach ($lessons as $l) {
                if ($l->session === null && ! $l->off && $l->teacher !== null && ($day < $now->toDateString() || $l->until <= $now->format('H:i'))) {
                    $out[(string) $l->teacher->getKey()][(string) $l->group->getKey()][] = $day;
                }
            }
        }

        return $out;
    }

    /**
     * What stands on slips of the month already.
     *
     * @return array{students: array<string, array<string, int>>, kinds: array<string, array<string, string>>, slips: array<string, int>} by teacher (and batch)
     */
    private static function before(Business $b, string $month): array
    {
        $rows = DB::table('edu_pay_slips as s')->leftJoin('edu_pay_lines as l', 'l.slip_id', '=', 's.id')->where('s.business_id', $b->getKey())->where('s.month', $month)->whereNull('s.undone_at')
            ->groupBy('s.teacher_id', 'l.group_id', 'l.kind')->selectRaw('s.teacher_id, l.group_id, l.kind, coalesce(sum(l.n), 0) as n, count(distinct s.id) as slips')->get();
        $out = ['students' => [], 'kinds' => [], 'slips' => []];

        foreach ($rows as $r) {
            $out['slips'][$r->teacher_id] = max($out['slips'][$r->teacher_id] ?? 0, (int) $r->slips);
            $r->group_id === null || $out['kinds'][$r->teacher_id][$r->group_id] = (string) $r->kind;
            $r->kind === EduPayRate::STUDENT && $out['students'][$r->teacher_id][$r->group_id] = (int) $r->n;
        }

        return $out;
    }

    /**
     * Who else teaches this batch in that month and is paid by the student too: each at his own rate, told on the page.
     *
     * @param  array<string, array<string, true>>  $times
     * @param  array<string, Collection<int, EduPayRate>>  $rates
     * @param  Collection<string, EduTeacher>  $teachers
     * @return list<string> names
     */
    private static function others(array $times, array $rates, Collection $teachers, string $me, string $group, string $first): array
    {
        $out = [];

        foreach ($times as $party => $groups) {
            $t = $teachers->get($party);

            if ($party !== $me && isset($groups[$group]) && $t !== null) {
                $rate = Rates::counting($rates[(string) $t->getKey()] ?? [], $group, $first);
                $rate?->kind === EduPayRate::STUDENT && $rate->amount_paisa > 0 && $out[] = $t->name();
            }
        }

        return $out;
    }
}
