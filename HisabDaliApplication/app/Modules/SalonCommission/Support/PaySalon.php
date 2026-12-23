<?php

namespace App\Modules\SalonCommission\Support;

use App\Modules\Budgets\Support\Months as MonthDays;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;

/**
 * M42.04 The commission of the salon as Payroll (PayWork) takes it: each part
 * of the month whose pay reads the salon gets what its days came to, the last
 * of them also what belongs to the month as a whole. Added by hand (batch 26).
 */
final class PaySalon
{
    /** @param list<array<string, mixed>> $parts of PayWork, with terms, from, to @return list<array<string, mixed>> the same with "salon" in paisa */
    public static function into(array $parts, string $employeeId): array
    {
        $of = self::of($parts);

        foreach ($of as $i) {
            $last = $i === end($of);
            // The last one goes on to the end of the month, for days nobody marked.
            $to = $last && $i === array_key_last($parts) ? MonthDays::last(substr((string) $parts[$i]['to'], 0, 7)) : (string) $parts[$i]['to'];
            $from = $i === 0 ? MonthDays::first(substr((string) $parts[$i]['from'], 0, 7)) : (string) $parts[$i]['from'];
            $parts[$i]['salon'] = Commission::forEmployee($employeeId, $from, $to, $last);
        }

        return $parts;
    }

    /** Where the commission of a pay structure can come from; the salon only for a business that has one. @return array<string, string> */
    public static function ways(?string $now): array
    {
        $ways = (array) __('payroll.commission_ways');

        return $now === 'salon' || ModuleSwitch::on(CurrentBusiness::get(), 'M42') ? $ways : array_diff_key($ways, ['salon' => 1]);
    }

    /** What to look at before the pay is approved. @param list<array<string, mixed>> $parts @return list<array{key: string}> */
    public static function warnings(array $parts, string $employeeId, string $month): array
    {
        $say = ['open' => 'salon_open', 'none' => 'salon_none', 'here' => 'salon_here'][self::of($parts) === [] ? '' : Commission::state($employeeId, $month)] ?? null;

        return $say === null ? [] : [['key' => $say]];
    }

    /** @param list<array<string, mixed>> $parts @return list<int> */
    private static function of(array $parts): array
    {
        return array_keys(array_filter($parts, fn (array $p) => $p['terms']['kind'] === 'commission' && $p['terms']['commission_from'] === 'salon'));
    }
}
