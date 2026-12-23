<?php

namespace App\Modules\StaffFunds\Support;

use App\Modules\Hr\Models\Employee;
use Illuminate\Support\Carbon;

/**
 * M79.10, M79.11 How long somebody has worked here, to the day, without the
 * time between leaving and coming back; years an earlier final settlement
 * was made for do not count again. The last day counts: from 1 January
 * to 31 December is a year. Added by hand (batch 26).
 */
final class ServiceTime
{
    /** @return array{years: int, months: int, days: int} full years, full months and days after them */
    public static function of(Employee $employee, string $day): array
    {
        $since = self::since($employee);
        $until = Carbon::parse($day)->addDay();

        if ($since->greaterThanOrEqualTo($until)) {
            return ['years' => 0, 'months' => 0, 'days' => 0];
        }

        $years = (int) floor($since->diffInYears($until));
        $since->addYearsNoOverflow($years);
        $months = (int) floor($since->diffInMonths($until));
        $since->addMonthsNoOverflow($months);

        return ['years' => $years, 'months' => $months, 'days' => (int) $since->diffInDays($until)];
    }

    /** Full years; when $round, what is over six months counts as a year. */
    public static function years(Employee $employee, string $day, bool $round = false): int
    {
        $time = self::of($employee, $day);

        return $time['years'] + ($round && ($time['months'] > 6 || ($time['months'] === 6 && $time['days'] > 0)) ? 1 : 0);
    }

    public static function months(Employee $employee, string $day): int
    {
        $time = self::of($employee, $day);

        return 12 * $time['years'] + $time['months'];
    }

    private static function since(Employee $employee): Carbon
    {
        $gaps = (array) $employee->away;

        if ($gaps === []) {
            return Carbon::parse($employee->joined_on->toDateString());
        }

        // What an earlier final settlement has paid for is over: the service begins again with the day of coming back.
        $start = \App\Modules\StaffLeaving\Support\Proposal::serviceFrom($employee);
        $away = 0;

        foreach (array_filter($gaps, fn (array $gap) => $gap[0] >= $start) as [$from, $to]) {
            $away += (int) Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        }

        return Carbon::parse($start)->addDays($away);
    }
}
