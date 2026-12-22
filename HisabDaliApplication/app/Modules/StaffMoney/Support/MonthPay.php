<?php

namespace App\Modules\StaffMoney\Support;

use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Payroll\Support\PayMath;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Modules\Payroll\Support\Structures;

/** M79.06 What somebody's pay comes to in a whole month, for the limit of advances; null while no pay is set for him (M79.04). Added by hand (batch 19). */
final class MonthPay
{
    public static function of(Employee $employee): ?int
    {
        $structure = Structures::on($employee, Employees::today());

        if ($structure === null) {
            return null;
        }

        $gross = (int) PayMath::wholeMonth($structure->terms(), PayrollSettings::of($employee->business))['gross'];

        // Paid by the piece or by commission only: there is no pay to measure by.
        return $gross > 0 ? $gross : null;
    }
}
