<?php

namespace App\Modules\Payroll\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\HrLeave\Support\LeaveBook;
use App\Modules\Payroll\Models\PayBonus;
use App\Modules\Payroll\Models\PayRun;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.08 The only writer of pay_bonuses, and what each comes to: a percent
 * of the basic or the whole pay of a month as it stands on the day of the
 * bonus, or the same taka for each. Given to everybody or to people the
 * business chooses by name; nobody's religion is asked or kept.
 *
 * A bonus goes with the salary of its month or is a run of its own; both
 * are worked out again from here until they are approved. Added by hand
 * (batch 19).
 */
final class Bonuses
{
    /** @param array<string, mixed> $data as PayBonusRequest::details() @throws PayrollException month_paid */
    public static function add(Business $business, array $data, string $userId): PayBonus
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::mayStand($business, (string) $data['pay_with'], (string) $data['month']);
            $bonus = new PayBonus;
            $bonus->forceFill($data + ['business_id' => $business->getKey(), 'created_by' => $userId])->save();
            Audit::record('hr.bonus.added', $bonus, summary: __('payroll.audit.bonus_added', ['name' => $bonus->name], 'bn'), meta: ['kind' => $bonus->kind, 'month' => $bonus->month, 'pay_with' => $bonus->pay_with], business: $business);

            return $bonus;
        });
    }

    /** @param array<string, mixed> $data @throws PayrollException bonus_used, month_paid, cancelled */
    public static function change(PayBonus $bonus, array $data): void
    {
        self::under($bonus, function (PayBonus $row, Business $business) use ($data) {
            self::mayStand($business, (string) $data['pay_with'], (string) $data['month']);

            // Its own run is there already: that stays its own run.
            if ($data['pay_with'] !== $row->pay_with && $row->runs()->whereIn('state', PayRun::LIVE)->exists()) {
                throw new PayrollException('bonus_has_run', [], 'pay_with');
            }

            $row->forceFill($data)->save();

            if ($row->wasChanged()) {
                // The names of the parts only: the log is read by more people than may see salaries.
                Audit::record('hr.bonus.changed', $row, summary: __('payroll.audit.bonus_changed', ['name' => $row->name], 'bn'), meta: ['parts' => array_keys(Audit::diff($row))], business: $business);
            }
        });
    }

    /** @throws PayrollException bonus_used, bonus_has_run, cancelled */
    public static function cancel(PayBonus $bonus): void
    {
        self::under($bonus, function (PayBonus $row, Business $business) {
            if ($row->runs()->whereIn('state', PayRun::LIVE)->exists()) {
                throw new PayrollException('bonus_has_run');
            }

            $row->forceFill(['cancelled_at' => now()])->save();
            Audit::record('hr.bonus.cancelled', $row, summary: __('payroll.audit.bonus_cancelled', ['name' => $row->name], 'bn'), business: $business);
        });
    }

    /** Is it in an approved run or salary? */
    public static function isUsed(PayBonus $bonus): bool
    {
        return $bonus->pay_with === 'own' ? $bonus->runs()->where('state', PayRun::APPROVED)->exists() : self::salaryApproved((string) $bonus->business_id, (string) $bonus->month);
    }

    /**
     * What the bonus is for each: everybody of it who worked there on its day.
     *
     * @param  ?Collection<int, Employee>  $people  null = those who worked there on the day
     * @return array<string, array{employee: Employee, amount: int, pay_kind: ?string, warnings: list<array<string, mixed>>}> by employee id, by name
     */
    public static function for(Business $business, PayBonus $bonus, ?Collection $people = null): array
    {
        $day = $bonus->day->toDateString();
        $people ??= Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->thereBetween($day, $day)->with(['party', 'post'])->get()->sortBy(fn (Employee $e) => $e->displayName());
        $people = $people->filter(fn (Employee $e) => $e->wasThereOn($day) && ($bonus->for_all || in_array((string) $e->getKey(), (array) $bonus->employee_ids, true)));
        $ids = $people->map(fn (Employee $e) => (string) $e->getKey())->values()->all();
        $structures = Structures::onDay($business, $ids, $day);
        $rules = PayrollSettings::of($business);
        $came = $bonus->kind === 'attendance' ? self::attendance($business, $ids, (string) $bonus->month) : [];
        $out = [];

        foreach ($people as $employee) {
            $id = (string) $employee->getKey();
            $structure = $structures[$id] ?? null;
            $whole = $structure === null ? ['basic' => 0, 'gross' => 0] : PayMath::wholeMonth($structure->terms(), $rules);
            $amount = match ($bonus->way) {
                'percent_basic' => PayMath::share($whole['basic'], $bonus->value, 10000),
                'percent_gross' => PayMath::share($whole['gross'], $bonus->value, 10000),
                default => $bonus->value,
            };
            $warnings = [];
            $months = self::monthsOf($employee, $day);

            if ($structure === null && $bonus->way !== 'fixed') {
                $warnings[] = ['key' => 'no_structure'];
            }

            if ($months < $bonus->min_months) {
                $amount = $bonus->shorter === 'share' ? PayMath::share($amount, $months, $bonus->min_months) : 0;
                $warnings[] = ['key' => $bonus->shorter === 'share' ? 'bonus_share' : 'bonus_too_new', 'count' => $months];
            }

            if ($bonus->kind === 'attendance' && (! ($came[$id]['whole'] ?? false) || $came[$id]['away_halves'] > 2 * $bonus->max_absent || $came[$id]['late'] > $bonus->max_late)) {
                $amount = 0;
                $warnings[] = ['key' => 'bonus_attendance'];
            }

            if ($bonus->kind === 'festival' && $whole['basic'] > 0 && (int) $rules['festival_max_percent'] > 0 && $amount > PayMath::share($whole['basic'], (int) $rules['festival_max_percent'], 100)) {
                $warnings[] = ['key' => 'bonus_over'];
            }

            $out[$id] = ['employee' => $employee, 'amount' => $amount, 'pay_kind' => $structure?->kind, 'warnings' => $warnings];
        }

        return $out;
    }

    /**
     * Bonuses that go with the salary of a month.
     *
     * @param  Collection<int, Employee>  $people
     * @return array<string, array{give: list<array{id: string, name: string, amount: int}>, warnings: list<array<string, mixed>>}>
     */
    public static function withSalary(Business $business, Collection $people, string $month): array
    {
        $out = [];

        foreach (PayBonus::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('pay_with', 'salary')->where('month', $month)->whereNull('cancelled_at')->orderBy('day')->orderBy('id')->get() as $bonus) {
            foreach (self::for($business, $bonus, $people) as $id => $row) {
                $out[$id] ??= ['give' => [], 'warnings' => []];
                $row['amount'] > 0 && $out[$id]['give'][] = ['id' => (string) $bonus->getKey(), 'name' => (string) $bonus->name, 'amount' => $row['amount']];
                array_push($out[$id]['warnings'], ...array_values(array_filter($row['warnings'], fn ($w) => $w['key'] !== 'no_structure')));
            }
        }

        return $out;
    }

    /** Whole months of service up to a day, without the time between leaving and coming back. */
    public static function monthsOf(Employee $employee, string $day): int
    {
        $away = 0;

        foreach ((array) $employee->away as [$from, $to]) {
            $away += (int) Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        }

        $since = Carbon::parse($employee->joined_on->toDateString())->addDays($away);
        // The day itself counts: from 1 January to 31 December is a year.
        $until = Carbon::parse($day)->addDay();

        return $since->greaterThan($until) ? 0 : (int) floor($since->diffInMonths($until));
    }

    /** @param list<string> $ids @return array<string, array{whole: bool, away_halves: int, late: int}> */
    private static function attendance(Business $business, array $ids, string $month): array
    {
        [$from, $to] = AttendanceBook::span($month);
        $leave = LeaveBook::month($business, $ids, $month);
        $all = (int) Carbon::parse($from)->daysInMonth;
        $out = [];

        foreach (AttendanceBook::days($business, $ids, $month) as $id => $days) {
            $sum = AttendanceBook::count($days);
            // Paid leave is no absence; a day nobody marked is one until somebody marks it.
            $out[$id] = ['whole' => count($days) === $all, 'away_halves' => max(0, 2 * ($sum['absent'] + $sum['leave'] + $sum['not_marked']) + $sum['half'] - $sum['labour_half'] - ($leave[$id]['paid_halves'] ?? 0)), 'late' => $sum['late']];
        }

        return $out;
    }

    /** @throws PayrollException month_paid */
    private static function mayStand(Business $business, string $payWith, string $month): void
    {
        // The same order as approving: the business, then the run.
        Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

        if ($payWith === 'salary' && self::salaryApproved((string) $business->getKey(), $month)) {
            throw new PayrollException('month_paid', ['month' => \App\Modules\Hr\Support\MonthClose::label($month)], 'month');
        }
    }

    private static function salaryApproved(string $businessId, string $month): bool
    {
        return PayRun::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('kind', 'salary')->where('month', $month)->where('state', PayRun::APPROVED)->exists();
    }

    private static function under(PayBonus $bonus, \Closure $do): void
    {
        DB::transaction(function () use ($bonus, $do) {
            $business = Business::query()->whereKey($bonus->business_id)->lockForUpdate()->firstOrFail();
            $row = PayBonus::query()->withoutGlobalScope('business')->whereKey($bonus->getKey())->lockForUpdate()->firstOrFail();

            if ($row->cancelled_at !== null) {
                throw new PayrollException('cancelled');
            }

            if (self::isUsed($row)) {
                throw new PayrollException('bonus_used');
            }

            $do($row, $business);
        });
    }
}
