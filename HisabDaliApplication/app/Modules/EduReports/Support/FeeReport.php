<?php

namespace App\Modules\EduReports\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\FlatCharges\Support\Rates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M73.06 Fees of a school or a coaching centre by class or batch, month, kind
 * and student. What was asked (edu_charges) counts by its last day of paying,
 * what was taken by the day of the money in the books, and
 * what is owed is of today, whatever time is looked at. It only reads; a sum
 * of a class is that of the class a student was in when it was asked. A few
 * queries, however many students. Added by hand (batch 43).
 */
final class FeeReport
{
    public const BY = ['class', 'month', 'kind', 'student'];

    public const KINDS = ['monthly', 'admission', 'exam', 'other'];

    private const EMPTY = ['students' => 0, 'asked' => 0, 'discount' => 0, 'let_off' => 0, 'got' => 0, 'monthly' => 0, 'admission' => 0, 'exam' => 0, 'other' => 0, 'taken' => 0, 'owed' => 0, 'late' => 0];

    /**
     * @return list<array<string, int|string|null>> key, label and the sums of EMPTY in paisa; got = paid so far of what was asked in this time
     */
    public static function rows(Business $business, string $house, string $from, string $to, string $by, ?EduGroup $group = null): array
    {
        $key = match ($by) {
            'month' => null,
            'kind' => 'c.kind',
            'student' => 'c.student_id',
            default => 'c.group_id',
        };
        $rows = [];
        $add = function (?string $k, array $sums) use (&$rows) {
            $k = (string) $k;
            $rows[$k] ??= self::EMPTY;

            foreach ($sums as $name => $n) {
                $rows[$k][$name] += (int) $n;
            }
        };

        foreach (self::charges($business, $house, $group)->whereBetween('c.due_on', [$from, $to])->groupByRaw($key ?? "to_char(c.due_on, 'YYYY-MM')")->selectRaw(($key ?? "to_char(c.due_on, 'YYYY-MM')").' as k, sum(c.gross_paisa) as asked, sum(c.discount_paisa) as discount, sum(c.let_off_paisa) as let_off, sum(coalesce(p.paid, 0)) as got')->get() as $r) {
            $add($r->k, ['asked' => $r->asked, 'discount' => $r->discount, 'let_off' => $r->let_off, 'got' => $r->got]);
        }

        foreach (self::taken($business, $house, $from, $to)->join('edu_charges as c', 'c.id', '=', 'l.charge_id')->when($group, fn (Builder $q) => $q->where('c.group_id', $group->getKey()))
            ->groupByRaw(($key ?? "to_char(e.entry_date, 'YYYY-MM')").', c.kind')->selectRaw(($key ?? "to_char(e.entry_date, 'YYYY-MM')").' as k, c.kind as fee, '.self::TAKEN.' as n')->get() as $r) {
            (int) $r->n !== 0 && $add($r->k, [(string) $r->fee => $r->n, 'taken' => $r->n]);
        }

        if ($by !== 'month') {
            foreach (self::owing($business, $house, $group)->groupByRaw($key)->selectRaw($key.' as k, '.self::OWED, [self::today()])->get() as $r) {
                (int) $r->owed > 0 && $add($r->k, ['owed' => $r->owed, 'late' => $r->late]);
            }
        }

        return match ($by) {
            'month' => self::months($rows),
            'kind' => self::kinds($house, $rows),
            'student' => self::students($business, $house, $to, $rows, $group),
            default => self::classes($business, $house, $to, $rows),
        };
    }

    /** All rows in one. @param list<array<string, int|string|null>> $rows @return array<string, int> */
    public static function total(array $rows): array
    {
        return array_combine(array_keys(self::EMPTY), array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), array_keys(self::EMPTY)));
    }

    /** The first page of the panel: taken since the first of this month, owed and late now. @return array{taken: int, owed: int, late: int} */
    public static function now(Business $business, string $house): array
    {
        $today = self::today();
        $r = self::owing($business, $house, null)->selectRaw(self::OWED, [$today])->first();

        return ['taken' => (int) self::taken($business, $house, substr($today, 0, 7).'-01', $today)->selectRaw(self::TAKEN.' as n')->value('n'), 'owed' => (int) ($r->owed ?? 0), 'late' => (int) ($r->late ?? 0)];
    }

    /** How much of what was to be paid in this time has come until now, in percent; null = nothing was to be paid. @param array<string, int|string|null> $row */
    public static function percent(array $row): ?int
    {
        $net = $row['asked'] - $row['discount'] - $row['let_off'];

        return $net > 0 ? (int) floor($row['got'] * 100 / $net) : null;
    }

    // ------------------------------------------------------------------ steps

    private const LEFT = '(c.gross_paisa - c.discount_paisa - c.let_off_paisa - coalesce(p.paid, 0))';

    private const OWED = 'coalesce(sum('.self::LEFT.'), 0) as owed, coalesce(sum(case when c.due_on < ? then '.self::LEFT.' else 0 end), 0) as late';

    private static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Money on what was asked, of receipts whose voucher stands: l = line, r = receipt. */
    private static function lines(Business $business, string $house): Builder
    {
        return DB::table('edu_receipt_lines as l')->join('edu_receipts as r', 'r.id', '=', 'l.receipt_id')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')
            ->where('r.business_id', $business->getKey())->where('r.house', $house)->where('v.status', Voucher::POSTED);
    }

    private const TAKEN = "coalesce(sum(case when e.entry_kind = 'reversal' then -l.amount_paisa else l.amount_paisa end), 0)";

    /**
     * Money by the days it has in the books: a receipt that is taken back is
     * nothing on its own day, but when that day was closed already, the books
     * take it off on a later one, and so does this.
     */
    private static function taken(Business $business, string $house, string $from, string $to): Builder
    {
        return DB::table('edu_receipt_lines as l')->join('edu_receipts as r', 'r.id', '=', 'l.receipt_id')->join('ledger_entries as e', 'e.voucher_id', '=', 'r.voucher_id')
            ->where('r.business_id', $business->getKey())->where('r.house', $house)->whereIn('e.entry_kind', ['original', 'reversal'])->whereBetween('e.entry_date', [$from, $to]);
    }

    /** What was asked and stands, with what was paid of it (p.paid). */
    private static function charges(Business $business, string $house, ?EduGroup $group): Builder
    {
        return DB::table('edu_charges as c')->leftJoinSub(self::lines($business, $house)->groupBy('l.charge_id')->selectRaw('l.charge_id, sum(l.amount_paisa) as paid'), 'p', 'p.charge_id', '=', 'c.id')
            ->where('c.business_id', $business->getKey())->where('c.house', $house)->whereNull('c.voided_at')->when($group, fn (Builder $q) => $q->where('c.group_id', $group->getKey()));
    }

    private static function owing(Business $business, string $house, ?EduGroup $group): Builder
    {
        return self::charges($business, $house, $group)->whereRaw(self::LEFT.' > 0');
    }

    /** @param array<string, array<string, int>> $rows @return list<array<string, int|string|null>> */
    private static function months(array $rows): array
    {
        ksort($rows);

        return array_map(fn (string $k, array $r) => ['key' => $k, 'label' => Rates::month($k)] + $r, array_map(strval(...), array_keys($rows)), $rows);
    }

    /** @param array<string, array<string, int>> $rows @return list<array<string, int|string|null>> */
    private static function kinds(string $house, array $rows): array
    {
        return array_values(array_map(fn (string $k) => ['key' => $k, 'label' => (string) Houses::say($house, 'edu_reports.kinds.'.$k)] + $rows[$k], array_filter(self::KINDS, fn (string $k) => isset($rows[$k]))));
    }

    /** Classes in use and every other one with a sum. @param array<string, array<string, int>> $rows @return list<array<string, int|string|null>> */
    private static function classes(Business $business, string $house, string $to, array $rows): array
    {
        $there = self::there($business, $house, $to)->groupBy('group_id')->selectRaw('group_id, count(distinct student_id) as n')->pluck('n', 'group_id');
        $out = Groups::all($business, $house)->filter(fn (EduGroup $g) => $g->isOpen() || isset($rows[(string) $g->getKey()]) || $there->has((string) $g->getKey()))
            ->map(fn (EduGroup $g) => ['key' => (string) $g->getKey(), 'label' => $g->label()] + ['students' => (int) ($there[(string) $g->getKey()] ?? 0)] + ($rows[(string) $g->getKey()] ?? self::EMPTY))->values()->all();

        return isset($rows['']) ? [...$out, ['key' => null, 'label' => (string) __('edu_reports.no_class.'.$house)] + $rows['']] : $out;
    }

    /** @param array<string, array<string, int>> $rows @return list<array<string, int|string|null>> */
    private static function students(Business $business, string $house, string $to, array $rows, ?EduGroup $group): array
    {
        if ($group === null) {
            return [];
        }

        $here = self::there($business, $house, $to)->where('group_id', $group->getKey())->pluck('student_id')->map(strval(...))->flip()->all();
        $people = EduStudent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->whereIn('id', array_keys($rows + $here))
            ->with(['enrolments' => fn ($q) => $q->where('group_id', $group->getKey())])->get();

        return $people->map(function (EduStudent $s) use ($rows, $here) {
            $id = (string) $s->getKey();
            $roll = $s->enrolments->first(fn (EduEnrolment $e) => $e->roll !== null)?->roll;

            return ['key' => $id, 'label' => $s->label(), 'roll' => $roll, 'number' => (int) $s->number] + ['students' => isset($here[$id]) ? 1 : 0] + ($rows[$id] ?? self::EMPTY);
        })->sort(fn (array $a, array $b) => [$a['roll'] ?? PHP_INT_MAX, $a['number']] <=> [$b['roll'] ?? PHP_INT_MAX, $b['number']])->values()->all();
    }

    /** Who was in a class or batch on a day. */
    private static function there(Business $business, string $house, string $day): Builder
    {
        return DB::table('edu_enrolments')->where('business_id', $business->getKey())->where('house', $house)->where('from_on', '<=', $day)->where(fn (Builder $q) => $q->whereNull('until_on')->orWhere('until_on', '>=', $day));
    }
}
