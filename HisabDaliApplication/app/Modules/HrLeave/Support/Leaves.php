<?php

namespace App\Modules\HrLeave\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\AttendanceWriter;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrException;
use App\Modules\HrLeave\Models\HrLeave;
use App\Modules\HrLeave\Models\HrLeaveDay;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M79.03 The only writer of hr_leaves and hr_leave_days.
 *
 *  - ask(): by the employee with his own login, or by the office for him;
 *  - approve(): writes the days, and "leave" (or half a day) in the
 *    attendance through AttendanceWriter; nobody approves his own unless he
 *    is the owner;
 *  - refuse(), withdraw(), cancel(): cancel puts the attendance back;
 *  - left(): what lies after somebody's last day falls away.
 *
 * Two leaves never stand on one day, a closed month never changes, and a
 * leave for days on which somebody came is refused until the attendance is
 * put right. More than is left, too early or too long is refused or only
 * said, as the business has set.
 *
 * The employee's row is held (FOR NO KEY UPDATE, so that the attendance can
 * still point to it) before the leave, the months and the days. Added by
 * hand (batch 19).
 */
final class Leaves
{
    /**
     * @param  array{from: string, to: string, half_part: ?string, reason: ?string}  $data
     * @return HrLeave asked, or approved when $approve is given (['note' => ?string, 'paper_seen' => bool])
     *
     * @throws LeaveException|HrException
     */
    public static function ask(Employee $employee, HrLeaveKind $kind, array $data, ?UploadedFile $paper, string $userId, bool $bySelf, ?array $approve = null): HrLeave
    {
        $settings = LeaveSettings::of($employee->business);

        if ($bySelf && ! $settings['self_request']) {
            throw new LeaveException('self_off');
        }

        $path = $paper === null ? null : LeavePapers::store($paper, (string) $employee->business_id);

        try {
            return DB::transaction(function () use ($employee, $kind, $data, $path, $userId, $bySelf, $approve, $settings) {
                $employee = self::hold($employee);

                if ($bySelf && HrLeave::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->where('state', HrLeave::ASKED)->count() >= (int) LeaveSettings::get('waiting_max')) {
                    throw new LeaveException('too_many_waiting');
                }

                $plan = self::mustFit($employee, $kind, $data['from'], $data['to'], $data['half_part']);

                if ($settings['over'] === 'refuse' && ($said = self::warnings($employee, $kind, $plan)) !== []) {
                    throw new LeaveException($said[0][0], $said[0][1], 'from');
                }

                $leave = new HrLeave;
                $leave->forceFill([
                    'business_id' => $employee->business_id, 'employee_id' => $employee->getKey(), 'hr_leave_kind_id' => $kind->getKey(), 'number' => self::nextNumber($employee->business), 'state' => HrLeave::ASKED,
                    'from_day' => $data['from'], 'to_day' => $data['to'], 'half_part' => $data['half_part'], 'halves' => array_sum($plan), 'reason' => $data['reason'], 'paper_path' => $path, 'by_self' => $bySelf, 'asked_by' => $userId,
                ])->save();
                $leave->setRelation('employee', $employee)->setRelation('kind', $kind);
                self::audit($leave, 'asked');

                if ($approve !== null) {
                    return self::approve($leave, $approve['note'] ?? null, (bool) ($approve['paper_seen'] ?? false), $userId);
                }

                $bySelf && DB::afterCommit(fn () => LeaveNotices::asked($leave));

                return $leave;
            });
        } catch (\Throwable $e) {
            LeavePapers::remove($path);

            throw $e;
        }
    }

    /** @throws LeaveException|HrException not_asked, own, paper_needed, overlap … month_closed, leave_came, farm_on */
    public static function approve(HrLeave $leave, ?string $note, bool $paperSeen, string $userId): HrLeave
    {
        return self::under($leave, function (HrLeave $row) use ($note, $paperSeen, $userId) {
            self::mustBe($row, HrLeave::ASKED);
            self::notOwn($row, $userId);
            [$from, $to] = [$row->from_day->toDateString(), $row->to_day->toDateString()];
            // Worked out again: a holiday may have come or gone since it was asked for.
            $plan = self::mustFit($row->employee, $row->kind, $from, $to, $row->half_part, $row, approving: true);

            if (LeaveSettings::of($row->employee->business)['over'] === 'refuse' && ($said = self::warnings($row->employee, $row->kind, $plan, $row)) !== []) {
                throw new LeaveException($said[0][0], $said[0][1]);
            }

            if (self::needsPaper($row->kind, $plan) && $row->paper_path === null && ! $paperSeen) {
                throw new LeaveException('paper_needed', ['days' => Display::number((int) $row->kind->paper_after)], 'paper_seen');
            }

            $was = AttendanceWriter::leave($row->employee, $plan, $userId);

            foreach ($plan as $day => $halves) {
                (new HrLeaveDay)->forceFill(['business_id' => $row->business_id, 'hr_leave_id' => $row->getKey(), 'employee_id' => $row->employee_id, 'hr_leave_kind_id' => $row->hr_leave_kind_id, 'day' => $day, 'halves' => $halves, 'paid' => $row->kind->paid, 'was_mark' => $was[$day]])->save();
            }

            $row->forceFill(['state' => HrLeave::APPROVED, 'halves' => array_sum($plan), 'decided_by' => $userId, 'decided_at' => now(), 'decision_note' => $note])->save();
            self::audit($row, 'approved', array_filter(['paper_seen' => $paperSeen]));
            DB::afterCommit(fn () => LeaveNotices::decided($row, $userId));
        });
    }

    /** @throws LeaveException not_asked, own */
    public static function refuse(HrLeave $leave, string $note, string $userId): HrLeave
    {
        return self::under($leave, function (HrLeave $row) use ($note, $userId) {
            self::mustBe($row, HrLeave::ASKED);
            self::notOwn($row, $userId);
            $row->forceFill(['state' => HrLeave::REFUSED, 'decided_by' => $userId, 'decided_at' => now(), 'decision_note' => $note])->save();
            self::audit($row, 'refused');
            DB::afterCommit(fn () => LeaveNotices::decided($row, $userId));
        });
    }

    /** By the employee, while nobody has decided. @throws LeaveException not_asked */
    public static function withdraw(HrLeave $leave, string $userId): HrLeave
    {
        return self::under($leave, function (HrLeave $row) use ($userId) {
            self::mustBe($row, HrLeave::ASKED);
            $row->forceFill(['state' => HrLeave::WITHDRAWN, 'cancelled_by' => $userId, 'cancelled_at' => now()])->save();
            self::audit($row, 'withdrawn');
            DB::afterCommit(fn () => LeaveNotices::withdrawn($row));
        });
    }

    /** An approved leave is taken back; the attendance says again what it said before. @throws LeaveException|HrException not_approved, own, month_closed */
    public static function cancel(HrLeave $leave, string $reason, string $userId): HrLeave
    {
        return self::under($leave, function (HrLeave $row) use ($reason, $userId) {
            if (! $row->isApproved()) {
                throw new LeaveException('not_approved', ['state' => $row->stateLabel()]);
            }

            self::notOwn($row, $userId);
            self::dropDays($row, null, $userId);
            $row->forceFill(['state' => HrLeave::CANCELLED, 'cancelled_by' => $userId, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
            self::audit($row, 'cancelled');
            DB::afterCommit(fn () => LeaveNotices::decided($row, $userId));
        });
    }

    /**
     * Somebody's last day is written (Employees::move): leave after it falls
     * away. Inside the caller's transaction, which holds the employee.
     */
    public static function left(Employee $employee, string $lastDay, string $userId): void
    {
        $rows = HrLeave::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->whereIn('state', [HrLeave::ASKED, HrLeave::APPROVED])->where('to_day', '>', $lastDay)->orderBy('id')->lockForUpdate()->with('kind')->get();

        foreach ($rows as $row) {
            $row->setRelation('employee', $employee);
            $row->isApproved() && self::dropDays($row, $lastDay, $userId);
            $kept = $row->isApproved() ? HrLeaveDay::query()->withoutGlobalScope('business')->where('hr_leave_id', $row->getKey())->where('live', true)->orderBy('day')->get() : collect();

            if ($kept->isEmpty()) {
                $row->forceFill(['state' => HrLeave::CANCELLED, 'cancelled_by' => $userId, 'cancelled_at' => now(), 'cancel_reason' => __('hr_leave.left_job', [], 'bn')])->save();
            } else {
                $row->forceFill(['to_day' => $lastDay, 'halves' => $kept->sum('halves')])->save();
            }

            self::audit($row, $kept->isEmpty() ? 'cancelled' : 'shortened', ['last_day' => $lastDay]);
        }
    }

    /**
     * What the one who decides should know: too early in the job, too long at
     * once, more than is left. [reason, values] of hr_leave.errors.
     *
     * @param  array<string, int>  $plan
     * @return list<array{0: string, 1: array<string, string>}>
     */
    public static function warnings(Employee $employee, HrLeaveKind $kind, array $plan, ?HrLeave $leave = null): array
    {
        if ($plan === []) {
            return [];
        }

        $out = [];
        $first = array_key_first($plan);

        if ($first < ($open = LeaveBalances::openDay($employee, $kind))) {
            $out[] = ['not_yet', ['kind' => $kind->name, 'day' => Display::date(Carbon::parse($open))]];
        }

        if ($kind->most_at_once !== null && array_sum($plan) > 2 * $kind->most_at_once) {
            $out[] = ['too_long', ['kind' => $kind->name, 'days' => Display::number((int) $kind->most_at_once)]];
        }

        $years = [];
        foreach ($plan as $day => $halves) {
            $years[(int) substr($day, 0, 4)] = ($years[(int) substr($day, 0, 4)] ?? 0) + $halves;
        }

        foreach ($years as $year => $need) {
            $b = LeaveBalances::of($employee->business, collect([$employee]), collect([$kind]), $year, $leave?->getKey())[(string) $employee->getKey()][(string) $kind->getKey()];

            if ($b['left'] !== null && $need > $b['left'] - $b['waiting']) {
                $out[] = ['more_than_left', ['kind' => $kind->name, 'year' => Display::number($year), 'left' => LeaveBook::show(max(0, $b['left'] - $b['waiting'])), 'need' => LeaveBook::show($need)]];
            }
        }

        return $out;
    }

    /** @param array<string, int> $plan */
    public static function needsPaper(HrLeaveKind $kind, array $plan): bool
    {
        return $kind->paper_after !== null && array_sum($plan) > 2 * $kind->paper_after;
    }

    /** May this login decide about this leave? His own only when he is the owner. */
    public static function isOwn(HrLeave $leave, string $userId): bool
    {
        if (LeaveNotices::loginOf($leave->employee) !== $userId) {
            return false;
        }

        $membership = $leave->employee->membership;

        return ! ((string) $leave->employee->business->owner_id === $userId || $membership?->loadMissing('role')->role?->key === Role::OWNER);
    }

    // ------------------------------------------------------------------ steps

    /**
     * What can never be: a kind that is off, half a day of a kind that has
     * none, too far back or ahead, no day to take, another leave on a day, a
     * closed month.
     *
     * @return array<string, int> day => half days
     *
     * @throws LeaveException
     */
    private static function mustFit(Employee $employee, HrLeaveKind $kind, string $from, string $to, ?string $half, ?HrLeave $leave = null, bool $approving = false): array
    {
        $today = Carbon::parse(Employees::today());

        if (! $approving && ! $kind->active) {
            throw new LeaveException('kind_off', ['kind' => $kind->name], 'kind_id');
        }

        if ($half !== null && (! $kind->half_days || $from !== $to)) {
            throw new LeaveException($from !== $to ? 'half_one_day' : 'no_half', ['kind' => $kind->name], 'half_part');
        }

        if ($to < $from || Carbon::parse($from)->diffInDays($to) >= (int) LeaveSettings::get('longest')) {
            throw new LeaveException('too_far', [], 'to');
        }

        if (! $approving && ($from < $today->copy()->subDays((int) LeaveSettings::get('back_days'))->toDateString() || $to > $today->copy()->addDays((int) LeaveSettings::get('ahead_days'))->toDateString())) {
            throw new LeaveException('too_far', [], 'from');
        }

        $plan = LeaveBook::plan($employee, $kind, $from, $to, $half !== null);

        if ($plan === []) {
            throw new LeaveException('no_days', [], 'from');
        }

        // Asked for and approved ones: the whole span of the first, the days of the second.
        $other = HrLeave::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->where('state', HrLeave::ASKED)->when($leave, fn ($q) => $q->whereKeyNot($leave->getKey()))
            ->where('from_day', '<=', $to)->where('to_day', '>=', $from)->orderBy('from_day')->first()
            ?? HrLeaveDay::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->where('live', true)->whereIn('day', array_keys($plan))->orderBy('day')->with('leave')->first()?->leave;

        if ($other !== null && ! ($approving && $other->isAsked())) {
            throw new LeaveException('overlap', ['number' => Display::digits($other->number), 'from' => Display::date($other->from_day), 'to' => Display::date($other->to_day)], 'from');
        }

        foreach (array_unique(array_map(fn ($day) => substr($day, 0, 7), array_keys($plan))) as $month) {
            if (AttendanceBook::isClosed($employee->business, $month)) {
                throw new LeaveException('month_closed', ['month' => \App\Modules\Hr\Support\MonthClose::label($month)], 'from');
            }
        }

        return $plan;
    }

    /** Days of an approved leave after a day (all when null) stop counting, and the attendance goes back. */
    private static function dropDays(HrLeave $leave, ?string $after, string $userId): void
    {
        $days = HrLeaveDay::query()->withoutGlobalScope('business')->where('hr_leave_id', $leave->getKey())->where('live', true)->when($after, fn ($q) => $q->where('day', '>', $after))->orderBy('day')->get();
        AttendanceWriter::unleave($leave->employee, $days->mapWithKeys(fn (HrLeaveDay $d) => [$d->day->toDateString() => ['halves' => $d->halves, 'was' => $d->was_mark]])->all(), $userId);
        HrLeaveDay::query()->withoutGlobalScope('business')->whereKey($days->modelKeys())->update(['live' => false, 'updated_at' => now()]);
    }

    /** @throws LeaveException */
    private static function mustBe(HrLeave $leave, string $state): void
    {
        if ($leave->state !== $state) {
            throw new LeaveException('not_asked', ['state' => $leave->stateLabel()]);
        }
    }

    /** @throws LeaveException */
    private static function notOwn(HrLeave $leave, string $userId): void
    {
        if (self::isOwn($leave, $userId)) {
            throw new LeaveException('own');
        }
    }

    /** The employee's row, held until the end of the transaction, with what is needed of it. */
    private static function hold(Employee $employee): Employee
    {
        return Employee::query()->withoutGlobalScope('business')->whereKey($employee->getKey())->with(['party', 'business', 'membership.role'])->lock('for no key update')->firstOrFail();
    }

    /** Run on the held rows; the caller's model gets the new values. @param Closure(HrLeave): void $do */
    private static function under(HrLeave $leave, Closure $do): HrLeave
    {
        return DB::transaction(function () use ($leave, $do) {
            $employee = self::hold($leave->employee()->firstOrFail());
            $row = HrLeave::query()->withoutGlobalScope('business')->whereKey($leave->getKey())->with('kind')->lockForUpdate()->firstOrFail();
            $row->setRelation('employee', $employee);
            $do($row);
            $leave->setRawAttributes($row->getAttributes(), true)->setRelations($row->getRelations());

            return $leave;
        });
    }

    private static function nextNumber(Business $business): string
    {
        // One after the other within the business, whoever asks at the same moment.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['hr_leaves:'.$business->getKey()]);
        $max = (int) HrLeave::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->selectRaw("max(substring(number from '[0-9]+$')::int) as n")->value('n');

        return LeaveSettings::get('number_prefix').'-'.str_pad((string) ($max + 1), (int) LeaveSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }

    /** Which days and of whom, never why: the change log is read by others too. @param array<string, mixed> $more */
    private static function audit(HrLeave $leave, string $key, array $more = []): void
    {
        Audit::record('hr.leave.'.$key, $leave, summary: __('hr_leave.audit.'.$key, ['name' => $leave->employee->auditLabel(), 'number' => $leave->number], 'bn'),
            meta: ['from' => $leave->from_day->toDateString(), 'to' => $leave->to_day->toDateString(), 'half_days' => (int) $leave->halves] + $more, business: (string) $leave->business_id);
    }
}
