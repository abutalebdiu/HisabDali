<?php

namespace App\Modules\EduFees\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Models\EduFeeMonth;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\FlatCharges\Support\Rates as Months;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M73.02, M74.02 What is asked of students and what they still owe. Writes
 * edu_charges (with Receipts, for months paid ahead) and edu_fee_months.
 *
 * Nothing is asked twice: a month once for a fee (at a coaching centre once
 * for each batch), a single fee once for a form. What is owed is stored
 * nowhere: asked, minus discount, minus let off, minus what receipts whose
 * voucher stands have paid. Nothing here is in the books: fees are income on
 * the day the money comes. Added by hand (batch 43).
 */
final class Charges
{
    /** One writer at a time for the fees of a house; inside the caller's transaction. EduSettings::lock (students) always comes before it. */
    public static function lock(Business|string $business, string $house): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['edu.fees:'.$house.':'.($business instanceof Business ? $business->getKey() : $business)]);
    }

    /** @param array<string, mixed> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): EduException
    {
        return new EduException($reason, $values, $field, 'edu_fees');
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function thisMonth(): string
    {
        return substr(self::today(), 0, 7).'-01';
    }

    // --------------------------------------------------------------- asking

    /**
     * The monthly fees of a month for everybody who is in a class in it, by
     * rates and terms. Again and again without doubles.
     *
     * @param  string  $month  YYYY-MM or a day of it
     * @param  ?string  $userId  null = by itself
     * @return int how many were written
     *
     * @throws EduException month_range, no_rate
     */
    public static function openMonth(Business $business, string $house, string $month, ?string $userId): int
    {
        $month = substr($month, 0, 7).'-01';
        $now = CarbonImmutable::parse(self::thisMonth());
        ($month > $now->addMonth()->toDateString() || $month < $now->subMonths((int) FeeSettings::get('back_months'))->toDateString()) && throw self::no('month_range', [], 'month');

        return DB::transaction(function () use ($business, $house, $month, $userId) {
            self::lock($business, $house);
            Heads::hasMonthly($business, $house, $month) || throw self::no('no_rate', ['month' => Months::month($month)], 'month');
            $made = self::write($business, $house, Plan::month($business, $house, $month), $userId);
            $row = EduFeeMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->where('month', $month)->first()
                ?? (new EduFeeMonth)->forceFill(['business_id' => $business->getKey(), 'house' => $house, 'month' => $month, 'made' => 0]);
            $row->forceFill(['made' => $row->made + $made, 'ran_at' => now(), 'ran_by' => $userId])->save();
            Audit::record(Houses::key($house, 'fee.month_opened'), $business, summary: __('edu_fees.audit.month', ['month' => Months::month($month, 'bn'), 'n' => Display::number($made)], 'bn'), meta: ['month' => substr($month, 0, 7), 'rows' => $made], business: $business);

            return $made;
        });
    }

    /** A month that was set wrongly: what nobody paid yet and nobody changed by hand goes, so that it can be set anew. @return int how many went */
    public static function monthBack(Business $business, string $house, string $month, string $userId): int
    {
        $month = substr($month, 0, 7).'-01';

        return DB::transaction(function () use ($business, $house, $month) {
            self::lock($business, $house);
            $n = self::voidUnpaid(self::table($business, $house)->where('c.month', $month)->whereNull('c.changed_why')->where('c.let_off_paisa', 0), EduCharge::BACK);
            EduFeeMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->where('month', $month)->delete();
            Audit::record(Houses::key($house, 'fee.month_back'), $business, summary: __('edu_fees.audit.month_back', ['month' => Months::month($month, 'bn'), 'n' => Display::number($n)], 'bn'), meta: ['month' => substr($month, 0, 7), 'rows' => $n], business: $business);

            return $n;
        });
    }

    /**
     * A single fee: an exam, a trip, an admission fee asked by hand.
     *
     * @param  list<string>  $studentIds
     * @param  ?int  $paisa  one sum for each; null = by the rate of the class (at a coaching centre of each batch)
     * @param  string  $key  of the form: the same form asks once
     * @param  ?list<string>  $groupIds  only for these classes; at a coaching centre once for each of these batches
     * @return int how many were written
     *
     * @throws EduException nobody, monthly_head, no_rate_for
     */
    public static function ask(Business $business, string $house, EduFeeHead $head, array $studentIds, ?int $paisa, string $dueOn, string $title, string $userId, string $key, ?array $groupIds = null): int
    {
        return DB::transaction(function () use ($business, $house, $head, $studentIds, $paisa, $dueOn, $title, $userId, $key, $groupIds) {
            self::lock($business, $house);

            if (DB::table('edu_charges')->where('business_id', $business->getKey())->where('house', $house)->where('ask_key', $key)->exists()) {
                return 0;
            }

            $studentIds === [] && throw self::no('nobody', [], 'students');
            ((string) $head->business_id !== (string) $business->getKey() || $head->house !== $house || ! $head->isActive()) && throw self::no('not_head', [], 'head_id');
            $head->kind === EduFeeHead::MONTHLY && throw self::no('monthly_head', [], 'head_id');
            $rows = Plan::single($business, $house, $head, $studentIds, $paisa, $dueOn, trim($title) === '' ? (string) $head->name : trim($title), $groupIds);
            $rows === [] && throw self::no('no_rate_for', [], 'sum');
            $n = self::write($business, $house, array_map(fn (array $r) => $r + ['ask_key' => $key], $rows), $userId);
            Audit::record(Houses::key($house, 'fee.asked'), $head, summary: __('edu_fees.audit.asked', ['fee' => $head->name, 'n' => Display::number($n)], 'bn'), meta: ['rows' => $n, 'due_on' => $dueOn], business: $business);

            return $n;
        });
    }

    /** What one form asked goes again, where nobody paid yet. @return int how many went */
    public static function askBack(Business $business, string $house, string $key): int
    {
        return DB::transaction(function () use ($business, $house, $key) {
            self::lock($business, $house);
            $n = self::voidUnpaid(self::table($business, $house)->where('c.ask_key', $key), EduCharge::BACK);
            Audit::record(Houses::key($house, 'fee.ask_back'), $business, summary: __('edu_fees.audit.ask_back', ['n' => Display::number($n)], 'bn'), meta: ['rows' => $n], business: $business);

            return $n;
        });
    }

    /** Owed from before HisabDali: one row for a student, written again when it was wrong; 0 = none. @throws EduException below_paid */
    public static function opening(EduStudent $student, int $paisa, string $userId): void
    {
        DB::transaction(function () use ($student, $paisa, $userId) {
            $business = Business::query()->findOrFail($student->business_id);
            self::lock($business, (string) $student->house);
            $row = self::query($business, (string) $student->house)->where('student_id', $student->getKey())->whereNull('head_id')->first();
            $row !== null && $paisa < self::paidOf($row) + $row->let_off_paisa && throw self::no('below_paid', ['sum' => SheetList::sum(self::paidOf($row) + $row->let_off_paisa)], 'opening');

            if ($row !== null) {
                $paisa === 0 ? $row->forceFill(['voided_at' => now(), 'void_why' => EduCharge::BACK])->save() : $row->forceFill(['gross_paisa' => $paisa])->save();
            } elseif ($paisa > 0) {
                $place = Plan::latest($business, (string) $student->house, (string) $student->getKey());
                self::write($business, (string) $student->house, [['student_id' => (string) $student->getKey(), 'enrolment_id' => $place?->id, 'group_id' => $place?->group_id, 'operation_id' => $place?->operation_id, 'head_id' => null, 'kind' => EduFeeHead::MONTHLY, 'title' => (string) __('edu_fees.opening', [], 'bn'), 'month' => null, 'due_on' => self::today(), 'gross_paisa' => $paisa, 'discount_paisa' => 0]], $userId);
            }

            self::log($student, 'opening');
        });
    }

    /**
     * After admission, a move, leaving or coming back (called by EduStudents):
     * the admission fee is asked; months he is not in that class any more and
     * nobody paid are void; months that are set already are asked of who is new.
     * What is partly paid stays: astray() points it out.
     */
    public static function follow(EduStudent $student): void
    {
        DB::transaction(function () use ($student) {
            $business = Business::query()->findOrFail($student->business_id);
            $house = (string) $student->house;
            self::lock($business, $house);
            self::settle($student);
            $rows = Plan::admission($business, $house, (string) $student->getKey(), $student->admitted_on->toDateString(), $student->left_on?->toDateString());

            // Once for this coming, also when the office took the row back since.
            if ($rows !== []) {
                $asked = DB::table('edu_charges')->where('student_id', $student->getKey())->whereIn('ask_key', array_column($rows, 'ask_key'))->get(['head_id', 'ask_key'])->map(fn (object $r) => $r->head_id.$r->ask_key)->all();
                self::write($business, $house, array_values(array_filter($rows, fn (array $r) => ! in_array($r['head_id'].$r['ask_key'], $asked, true))), null);
            }

            self::fill($student, self::thisMonth());

            // Months that went because of a move or a leaving: when the leaving was a mistake, or the move was written late, they are asked by the class he was in.
            foreach (DB::table('edu_charges')->where('student_id', $student->getKey())->where('void_why', EduCharge::LEFT)->where('month', '<', self::thisMonth())->groupBy('head_id')->selectRaw('head_id, min(month) as since')->get() as $gone) {
                self::fill($student, (string) $gone->since, (string) $gone->head_id);
            }
        });
    }

    /** What is asked and not paid at all follows the classes (months) and what is agreed; what was changed by hand keeps its sum. @param ?string $endedHead a fee he does not take any more */
    public static function settle(EduStudent $student, ?string $endedHead = null): void
    {
        $business = Business::query()->findOrFail($student->business_id);
        $rows = self::unpaid($business, $student)->whereNotNull('head_id')->get();
        $places = self::placesOf($student);
        $terms = Terms::by($business, $rows->pluck('head_id')->unique()->values()->all(), [(string) $student->getKey()])[(string) $student->getKey()] ?? [];
        $again = [];

        foreach ($rows as $row) {
            // A single fee has the discount of the month it is to be paid in, as Plan::single and Plan::admission give it.
            $month = $row->month?->toDateString() ?? substr($row->due_on->toDateString(), 0, 7).'-01';
            $mine = Plan::at($terms[(string) $row->head_id] ?? collect(), $row->group_id === null ? null : (string) $row->group_id);

            // A school asks by the class of most days of a month (Plan::mostDays): a class that goes up on the 5th pays this month as the new class does. What the office changed or let off stays.
            $elsewhere = $row->month !== null && $row->group_id !== null && (! self::there($places, (string) $row->group_id, $month)
                || ($student->house === Houses::SCHOOL && $row->changed_why === null && $row->let_off_paisa === 0 && self::placeOf($places, $month) !== (string) $row->group_id));
            $elsewhere && $again[(string) $row->head_id] = min($again[(string) $row->head_id] ?? $month, $month);

            if ($row->month !== null && ($elsewhere || ($endedHead === (string) $row->head_id && ! Plan::takes($mine, $month)))) {
                $row->forceFill(['voided_at' => now(), 'void_why' => $endedHead === (string) $row->head_id ? EduCharge::ENDED : EduCharge::LEFT])->save();
            } elseif ($row->changed_why === null && ($off = min(Plan::discount($mine, $month, $row->gross_paisa), $row->gross_paisa - $row->let_off_paisa)) !== $row->discount_paisa) {
                $row->forceFill(['discount_paisa' => $off])->save();
            }
        }

        // The class he was in instead is asked for the same months, also when the change is written down later than that.
        foreach ($again as $head => $since) {
            self::fill($student, $since, (string) $head);
        }
    }

    /** The months that are set for everybody are asked of him too, from one on. @param ?string $headId only this fee */
    public static function fill(EduStudent $student, string $since, ?string $headId = null): void
    {
        $business = Business::query()->findOrFail($student->business_id);

        foreach (EduFeeMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $student->house)->where('month', '>=', $since)->orderBy('month')->get() as $m) {
            self::write($business, (string) $student->house, array_values(array_filter(Plan::month($business, (string) $student->house, $m->month->toDateString(), [(string) $student->getKey()]), fn (array $r) => $headId === null || $r['head_id'] === $headId)), null);
        }
    }

    /**
     * M75.02 Another sum or a pause at one place from a month on: what nobody
     * paid yet and nobody changed by hand is asked anew. What was paid, also a
     * part of it, keeps its sum. The caller holds the locks.
     *
     * @param  string  $since  YYYY-MM-01
     * @param  ?string  $studentId  only of him
     */
    public static function anew(Business $business, string $house, string $groupId, string $since, ?string $studentId = null): void
    {
        $there = DB::table('edu_enrolments')->where('business_id', $business->getKey())->where('group_id', $groupId)->when($studentId !== null, fn ($q) => $q->where('student_id', $studentId))->where(fn ($q) => $q->whereNull('until_on')->orWhere('until_on', '>=', $since))->distinct()->pluck('student_id')->all();
        self::voidUnpaid(self::table($business, $house)->where('c.group_id', $groupId)->when($studentId !== null, fn ($q) => $q->where('c.student_id', $studentId))->where('c.month', '>=', $since)->whereNull('c.changed_why')->where('c.let_off_paisa', 0), EduCharge::ENDED);
        EduStudent::query()->withoutGlobalScope('business')->whereIn('id', $there)->orderBy('id')->get()->each(fn (EduStudent $s) => self::fill($s, $since));
    }

    // ------------------------------------------------------------- one row

    /** All of what is left of a row, or a part, is let off. @throws EduException void, over */
    public static function letOff(EduCharge $charge, ?int $paisa, string $why, string $userId): void
    {
        self::onRow($charge, 'let_off', function (EduCharge $row) use ($paisa, $why) {
            $left = $row->net() - self::paidOf($row);
            $paisa ??= $left;
            ($paisa < 1 || $paisa > $left) && throw self::no('over_owed', ['sum' => SheetList::sum(max(0, $left))], 'sum');
            $row->forceFill(['let_off_paisa' => $row->let_off_paisa + $paisa, 'let_off_why' => $why])->save();
        });
    }

    public static function letOffBack(EduCharge $charge, string $userId): void
    {
        self::onRow($charge, 'let_off_back', fn (EduCharge $row) => $row->forceFill(['let_off_paisa' => 0, 'let_off_why' => null])->save());
    }

    /** Another sum for one row, instead of rate and discount: a student who came in the middle of a month. 0 = not asked. @throws EduException below_paid */
    public static function change(EduCharge $charge, int $paisa, string $why, string $userId): void
    {
        self::onRow($charge, 'changed', function (EduCharge $row) use ($paisa, $why) {
            $least = self::paidOf($row) + $row->let_off_paisa;
            $paisa < $least && throw self::no('below_paid', ['sum' => SheetList::sum($least)], 'sum');
            $row->forceFill(['gross_paisa' => $paisa, 'discount_paisa' => 0, 'changed_why' => $why])->save();
        });
    }

    public static function find(Business $business, string $house, ?string $id): ?EduCharge
    {
        return $id !== null && Str::isUuid($id) ? self::query($business, $house)->find($id) : null;
    }

    // -------------------------------------------------------------- reading

    /**
     * What students were asked, paid and owe. Read in one go, nothing stored.
     *
     * @param  list<string>|null  $studentIds  null = everybody who was ever asked something
     * @param  ?string  $day  late is seen from this day; today when empty
     * @return array<string, array{asked: int, discount: int, let_off: int, paid: int, owed: int, late: int, ahead: int, months: int, since: ?string, rows: list<array{id: string, student_id: string, enrolment_id: ?string, group_id: ?string, operation_id: ?string, head_id: ?string, kind: string, title: string, label: string, month: ?string, due_on: string, asked: int, discount: int, let_off: int, let_off_why: ?string, changed_why: ?string, paid: int, owed: int, late: bool}>}>
     */
    public static function state(Business $business, string $house, ?array $studentIds = null, ?string $day = null): array
    {
        $day ??= self::today();
        $empty = ['asked' => 0, 'discount' => 0, 'let_off' => 0, 'paid' => 0, 'owed' => 0, 'late' => 0, 'ahead' => 0, 'months' => 0, 'since' => null, 'rows' => []];
        $out = array_fill_keys(array_map(strval(...), $studentIds ?? []), $empty);

        if ($studentIds === []) {
            return [];
        }

        $rows = self::table($business, $house)->when($studentIds !== null, fn ($q) => $q->whereIn('c.student_id', $studentIds))->leftJoinSub(self::paid($business, $house, $studentIds), 'p', 'p.charge_id', '=', 'c.id')
            // What was owed before HisabDali is the oldest, whatever day it was written.
            ->orderByRaw('c.head_id is not null')->orderByRaw('coalesce(c.month, c.due_on)')->orderBy('c.due_on')->orderBy('c.created_at')->orderBy('c.title')->orderBy('c.id')
            ->get(['c.id', 'c.student_id', 'c.enrolment_id', 'c.group_id', 'c.operation_id', 'c.head_id', 'c.kind', 'c.title', 'c.month', 'c.due_on', 'c.gross_paisa', 'c.discount_paisa', 'c.let_off_paisa', 'c.let_off_why', 'c.changed_why', DB::raw('coalesce(p.paisa, 0) as paid')]);
        [$months, $next, $words] = [[], substr($day, 0, 7).'-31', []];

        foreach ($rows as $r) {
            $s = (string) $r->student_id;
            $out[$s] ??= $empty;
            $paid = (int) $r->paid;
            $owed = $r->gross_paisa - $r->discount_paisa - $r->let_off_paisa - $paid;
            $late = $owed > 0 && $r->due_on < $day;
            $label = $words[$r->title.$r->month.($r->head_id === null)] ??= EduCharge::words($r->head_id === null ? null : $r->title, $r->month);
            $out[$s]['rows'][] = ['id' => (string) $r->id, 'student_id' => $s, 'enrolment_id' => $r->enrolment_id, 'group_id' => $r->group_id, 'operation_id' => $r->operation_id, 'head_id' => $r->head_id, 'kind' => $r->kind, 'title' => $r->title, 'label' => $label, 'month' => $r->month, 'due_on' => $r->due_on,
                'asked' => (int) $r->gross_paisa, 'discount' => (int) $r->discount_paisa, 'let_off' => (int) $r->let_off_paisa, 'let_off_why' => $r->let_off_why, 'changed_why' => $r->changed_why, 'paid' => $paid, 'owed' => $owed, 'late' => $late];
            $out[$s]['asked'] += (int) $r->gross_paisa;
            $out[$s]['discount'] += (int) $r->discount_paisa;
            $out[$s]['let_off'] += (int) $r->let_off_paisa;
            $out[$s]['paid'] += $paid;
            $out[$s]['owed'] += $owed;
            $out[$s]['late'] += $late ? $owed : 0;
            $out[$s]['ahead'] += $r->month !== null && $r->month > $next ? $paid : 0;

            if ($owed > 0) {
                $out[$s]['since'] = min($out[$s]['since'] ?? '9999', $r->month ?? $r->due_on);
                $r->month !== null && $months[$s][$r->month] = true;
            }
        }

        foreach ($months as $s => $m) {
            $out[$s]['months'] = count($m);
        }

        return $out;
    }

    /** All children of one guardian. @return array<string, array<string, mixed>> as state(), those without anything too */
    public static function ofGuardian(Party $guardian, string $house): array
    {
        return self::state(Business::query()->findOrFail($guardian->business_id), $house, EduStudent::query()->withoutGlobalScope('business')->where('business_id', $guardian->business_id)->where('house', $house)->where('party_id', $guardian->getKey())->orderBy('number')->pluck('id')->map(strval(...))->all());
    }

    /** Rows with money on them for months he was not in that class: for the office to look at. @return list<array<string, mixed>> rows of state() */
    public static function astray(EduStudent $student, array $state): array
    {
        $places = self::placesOf($student);

        return array_values(array_filter($state['rows'], fn (array $r) => $r['month'] !== null && $r['paid'] > 0 && $r['group_id'] !== null && ! self::there($places, (string) $r['group_id'], $r['month'])));
    }

    /** What stands of a house. @return \Illuminate\Database\Eloquent\Builder<EduCharge> */
    public static function query(Business $business, string $house): \Illuminate\Database\Eloquent\Builder
    {
        return EduCharge::query()->withoutGlobalScope('business')->where('edu_charges.business_id', $business->getKey())->where('edu_charges.house', $house)->standing();
    }

    /** charge id => what receipts that stand have paid of it. @param list<string>|null $studentIds */
    public static function paid(Business|string $business, string $house, ?array $studentIds = null): Builder
    {
        return DB::table('edu_receipt_lines as l')->join('edu_receipts as r', 'r.id', '=', 'l.receipt_id')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')
            ->where('r.business_id', $business instanceof Business ? $business->getKey() : $business)->where('r.house', $house)->where('v.status', Voucher::POSTED)
            ->when($studentIds !== null, fn ($q) => $q->whereIn('l.charge_id', fn ($w) => $w->select('id')->from('edu_charges')->whereIn('student_id', $studentIds)))
            ->groupBy('l.charge_id')->selectRaw('l.charge_id, sum(l.amount_paisa) as paisa');
    }

    public static function paidOf(EduCharge $charge): int
    {
        // Not value('paisa'): that gives the first column, the id.
        return (int) self::paid((string) $charge->business_id, (string) $charge->house)->where('l.charge_id', $charge->getKey())->first()?->paisa;
    }

    /** When were the fees of a month set, how many, by whom? */
    public static function monthOf(Business $business, string $house, string $month): ?EduFeeMonth
    {
        return EduFeeMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->where('month', substr($month, 0, 7).'-01')->with('runner')->first();
    }

    // ---------------------------------------------------------------- steps

    /** Rows of Plan written; one that another press wrote meanwhile is left out by the index. @param list<array<string, mixed>> $rows */
    public static function write(Business $business, string $house, array $rows, ?string $userId): int
    {
        $n = 0;

        foreach (array_chunk($rows, 500) as $part) {
            $n += DB::table('edu_charges')->insertOrIgnore(array_map(fn (array $r) => ['id' => (string) Str::uuid(), 'business_id' => $business->getKey(), 'house' => $house, 'ask_key' => null, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(), ...$r], $part));
        }

        return $n;
    }

    /** What stands of a business and house, as c. */
    public static function table(Business $business, string $house): Builder
    {
        return DB::table('edu_charges as c')->where('c.business_id', $business->getKey())->where('c.house', $house)->whereNull('c.voided_at');
    }

    public static function voidUnpaid(Builder $rows, string $why): int
    {
        $ids = $rows->whereNotExists(fn ($q) => $q->selectRaw('1')->from('edu_receipt_lines as l')->join('edu_receipts as r', 'r.id', '=', 'l.receipt_id')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')->whereColumn('l.charge_id', 'c.id')->where('v.status', Voucher::POSTED))->pluck('c.id');

        return $ids->chunk(1000)->sum(fn (Collection $some) => DB::table('edu_charges')->whereIn('id', $some->all())->update(['voided_at' => now(), 'void_why' => $why, 'updated_at' => now()]));
    }

    /** @return \Illuminate\Database\Eloquent\Builder<EduCharge> */
    private static function unpaid(Business $business, EduStudent $student): \Illuminate\Database\Eloquent\Builder
    {
        return self::query($business, (string) $student->house)->where('student_id', $student->getKey())->whereNotIn('edu_charges.id', self::paid($business, (string) $student->house, [(string) $student->getKey()])->select('l.charge_id'));
    }

    /** @return Collection<int, object{group_id: string, from_on: string, until_on: ?string}> days he really was in a class */
    private static function placesOf(EduStudent $student): Collection
    {
        return DB::table('edu_enrolments')->where('student_id', $student->getKey())->where(fn ($q) => $q->whereNull('until_on')->orWhereColumn('until_on', '>=', 'from_on'))->get(['group_id', 'from_on', 'until_on']);
    }

    /** Was he in this class on any day of the month? */
    private static function there(Collection $places, string $groupId, string $month): bool
    {
        $last = CarbonImmutable::parse($month)->endOfMonth()->toDateString();

        return $places->contains(fn (object $p) => (string) $p->group_id === $groupId && $p->from_on <= $last && ($p->until_on === null || $p->until_on >= $month));
    }

    /** The class that counts for a month at a school. */
    private static function placeOf(Collection $places, string $month): ?string
    {
        $one = Plan::mostDays($places->filter(fn (object $p) => self::there(collect([$p]), (string) $p->group_id, $month)), $month);

        return $one === null ? null : (string) $one->group_id;
    }

    /** @param \Closure(EduCharge): mixed $do */
    private static function onRow(EduCharge $charge, string $what, \Closure $do): void
    {
        DB::transaction(function () use ($charge, $what, $do) {
            self::lock((string) $charge->business_id, (string) $charge->house);
            $row = EduCharge::query()->withoutGlobalScope('business')->whereKey($charge->getKey())->lockForUpdate()->firstOrFail();
            $row->voided_at === null || throw self::no('void');
            $do($row);
            self::log($row->student()->firstOrFail(), $what, $row->label('bn'));
        });
    }

    /** Which student (by number) and what for; never the sum. */
    private static function log(EduStudent $student, string $what, string $fee = ''): void
    {
        Audit::record(Houses::key((string) $student->house, 'fee.'.$what), $student, summary: __('edu_fees.audit.'.$what, ['student' => $student->auditLabel(), 'fee' => $fee], 'bn'), business: (string) $student->business_id);
    }
}
