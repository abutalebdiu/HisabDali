<?php

namespace App\Modules\Loans\Support;

use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\Loans\Models\Loan;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Operations\Support\ScheduleRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M13.05 Instalment plan of a loan (FR-M13.05-11, -12). Added by hand.
 *
 * The plan is a loan_due schedule (M41.03) on the loan's operation, so the
 * reminders and the calendar of the Operations module show it. Which
 * instalments are paid is never stored apart: it follows the money,
 * instalment by instalment, from what was paid toward the plan (LP or LC
 * principal + interest, and দাদন set-off lines):
 *
 *     instalment k is paid when paid ≥ k × instalment amount
 *
 * After every voucher or reversal sync() marks the schedule's occurrence
 * rows done or opens them again, so a reversed instalment shows as due
 * again (FR-M13.05-12, AC-M13.05-10).
 */
final class LoanSchedule
{
    /**
     * Make or replace the plan. $plan: freq (once|weekly|monthly),
     * instalment_paisa, first_due_on, count, remind_before_days.
     *
     * @param  array<string, mixed>  $plan
     */
    public static function apply(Loan $loan, array $plan, ?string $userId = null): ?Schedule
    {
        $old = $loan->schedule_id ? Schedule::withoutGlobalScope('business')->find($loan->schedule_id) : null;

        if ($old && in_array($old->status, [Schedule::ACTIVE, Schedule::PAUSED], true)) {
            $old->status = Schedule::CANCELLED;
            $old->version = (int) $old->version + 1;
            $old->save();
            ScheduleEngine::removePendingFuture($old);
        }

        if (empty($plan['freq'])) {
            $loan->forceFill(['schedule_id' => null, 'plan_freq' => null, 'instalment_paisa' => null, 'first_due_on' => null,
                'instalment_count' => null, 'remind_before_days' => null])->save();

            return null;
        }

        $freq = (string) $plan['freq'];
        $count = $freq === 'once' ? 1 : max(1, min((int) ($plan['count'] ?? 1), (int) LoanSettings::get('max_instalments')));
        $first = (string) $plan['first_due_on'];
        $remind = max(0, min((int) ($plan['remind_before_days'] ?? LoanSettings::get('default_remind_before_days')), (int) LoanSettings::get('remind_before_max')));
        $amount = (int) $plan['instalment_paisa'];

        $schedule = new Schedule;
        $schedule->forceFill([
            'business_id' => $loan->business_id,
            'schedule_type' => $loan->isMemberLoan() || $loan->isDadon() ? 'member_loan' : (string) LoanSettings::get('schedule_type'), // batch 30: quiet, no list of tasks and no notice names who borrowed; batch 42: the same for money given ahead at a brick kiln
            // Batch 32: at home neither the name nor the sum stands open here.
            'title' => mb_substr(__('loans.plan.schedule_title', ['code' => $loan->code, 'name' => $loan->isAtHome() ? __('loans.kind_short.'.$loan->loan_kind, [], 'bn') : $loan->name], 'bn'), 0, 120),
            'operation_id' => $loan->operation_id,
            'party_id' => $loan->party_id,
            'rule' => self::rule($freq, $count),
            'starts_on' => $first,
            'remind_before_days' => $remind,
            'amount_paisa' => $amount > 0 && ! $loan->isAtHome() ? $amount : null,
            // Instalments dated before today are made too, so an older loan's plan shows them (ScheduleEngine starts at generate_from).
            'attributes' => ['generate_from' => $first, 'loan_id' => $loan->getKey()],
            'status' => Schedule::ACTIVE,
            'created_by' => $userId,
        ]);
        $schedule->save();

        $loan->forceFill([
            'schedule_id' => $schedule->getKey(),
            'plan_freq' => $freq,
            'instalment_paisa' => $amount,
            'first_due_on' => $first,
            'instalment_count' => $count,
            'remind_before_days' => $remind,
        ])->save();

        ScheduleEngine::generate($schedule);
        self::sync($loan);

        return $schedule;
    }

    /** The schedule rule of a plan. @return array<string, mixed> */
    public static function rule(string $freq, int $count): array
    {
        return $freq === 'once' ? ['freq' => 'once'] : ['freq' => $freq, 'interval' => 1, 'count' => $count];
    }

    /**
     * Every instalment of the plan with its state, oldest first.
     *
     * @return list<array{no: int, due_on: string, amount: int, paid: int, state: string}>  state: paid|part|overdue|due_soon|upcoming
     */
    public static function instalments(Loan $loan, ?int $paidTowardPlan = null, ?string $today = null): array
    {
        if (! $loan->hasPlan()) {
            return [];
        }

        $today ??= LoanSettings::today();
        $dates = ScheduleRules::dates(self::rule((string) $loan->plan_freq, (int) $loan->instalment_count),
            $loan->first_due_on->toDateString(), null, $loan->first_due_on->toDateString(), '9999-12-31', null, (int) LoanSettings::get('max_instalments'));
        $left = $paidTowardPlan ?? Loans::paidTowardPlan($loan);
        $amount = (int) $loan->instalment_paisa;
        $soon = CarbonImmutable::parse($today)->addDays((int) LoanSettings::get('due_soon_days'))->toDateString();
        $rows = [];

        foreach ($dates as $i => $date) {
            $paid = min($amount, max(0, $left));
            $left -= $paid;
            $state = match (true) {
                $loan->isSettled() || $paid >= $amount => 'paid',
                $date < $today => 'overdue',
                $paid > 0 => 'part',
                $date <= $soon => 'due_soon',
                default => 'upcoming',
            };

            $rows[] = ['no' => $i + 1, 'due_on' => $date, 'amount' => $amount, 'paid' => $paid, 'state' => $state];
        }

        return $rows;
    }

    /** Next instalment not yet paid, or null. @return array{no: int, due_on: string, amount: int, paid: int, state: string}|null */
    public static function next(Loan $loan, ?int $paidTowardPlan = null): ?array
    {
        foreach (self::instalments($loan, $paidTowardPlan) as $row) {
            if ($row['state'] !== 'paid') {
                return $row;
            }
        }

        return null;
    }

    /**
     * Mark the schedule's occurrence rows by the money: paid instalments
     * done, others pending or missed again (FR-M13.05-12).
     */
    public static function sync(Loan $loan): void
    {
        if (! $loan->schedule_id) {
            return;
        }

        $schedule = Schedule::withoutGlobalScope('business')->find($loan->schedule_id);

        if (! $schedule) {
            return;
        }

        $byDate = [];

        foreach (self::instalments($loan) as $row) {
            $byDate[$row['due_on']] = $row['state'] === 'paid';
        }

        $today = LoanSettings::today();

        DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())
            ->whereIn('status', [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED, ScheduleOccurrence::DONE])
            ->orderBy('due_on')->get(['id', 'due_on', 'status'])
            ->each(function ($occ) use ($byDate, $today) {
                $due = CarbonImmutable::parse($occ->due_on)->toDateString();
                $paid = $byDate[$due] ?? false;

                if ($paid && $occ->status !== ScheduleOccurrence::DONE) {
                    DB::table('schedule_occurrences')->where('id', $occ->id)->update(['status' => ScheduleOccurrence::DONE, 'done_on' => $today, 'updated_at' => now()]);
                } elseif (! $paid && $occ->status === ScheduleOccurrence::DONE) {
                    DB::table('schedule_occurrences')->where('id', $occ->id)->update(['status' => ScheduleEngine::reopenStatus($due, $today), 'done_on' => null, 'updated_at' => now()]);
                }
            });

        // A reopened loan's plan becomes active again and gets its future dates back.
        if ($schedule->status === Schedule::COMPLETED && ! $loan->isSettled()) {
            $schedule->status = Schedule::ACTIVE;
            $schedule->version = (int) $schedule->version + 1;
            $schedule->save();
            ScheduleEngine::generate($schedule);
        }

        ScheduleEngine::refreshNextDue($schedule);
    }

    /** Settled: the plan is completed and its future dates removed (FR-M13.05-09). */
    public static function complete(Loan $loan): void
    {
        if (! $loan->schedule_id) {
            return;
        }

        $schedule = Schedule::withoutGlobalScope('business')->find($loan->schedule_id);

        if ($schedule && $schedule->status === Schedule::ACTIVE) {
            $schedule->status = Schedule::COMPLETED;
            $schedule->version = (int) $schedule->version + 1;
            $schedule->save();
            ScheduleEngine::removePendingFuture($schedule);
        }
    }
}
