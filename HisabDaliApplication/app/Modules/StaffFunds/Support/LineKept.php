<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\StaffFunds\Models\SalaryTaxYear;
use App\Modules\StaffFunds\Models\StaffTaxRow;
use Illuminate\Database\Eloquent\Collection;

/** M79.10 What the page of one line of a salary sheet shows about tax and the provident fund: worked out now while the sheet is open, as it was once it is approved. Added by hand (batch 26). */
final class LineKept
{
    /** @return array{taxed: bool, tax: int, typed: ?string, pf_own: int, pf_business: int, sums: ?array<string, mixed>, confirmed: bool}|null null when nothing is kept */
    public static function of(PayRun $run, PayLine $line): ?array
    {
        $funds = (array) ($line->facts['funds'] ?? []);

        if ($funds === []) {
            return null;
        }

        $taxed = isset($funds['tax_year']);
        $sums = null;

        if ($taxed && $run->isOpen()) {
            $plan = SalaryTax::plan(Business::query()->findOrFail($run->business_id), (string) $run->month, new Collection([$line->employee()->firstOrFail()]), (string) $run->getKey());
            $sums = $plan['rules'] === null ? null : SalaryTax::sums($plan['rules'], $plan['people'][(string) $line->employee_id], $line->gross_paisa - $line->cut_paisa);
        } elseif ($taxed) {
            $kept = StaffTaxRow::query()->withoutGlobalScope('business')->where('pay_run_id', $run->getKey())->where('employee_id', $line->employee_id)->first()?->sums;
            $sums = $kept === null ? null : json_decode((string) $kept, true);
        }

        return [
            'taxed' => $taxed, 'tax' => SalaryKept::item($line, 'tax'), 'typed' => isset($funds['tax_typed']) ? (string) ($line->inputs['tax_why'] ?? '') : null, 'pf_own' => SalaryKept::item($line, 'pf'), 'pf_business' => (int) ($funds['pf_business'] ?? 0),
            'sums' => $sums, 'confirmed' => $taxed && (bool) SalaryTaxYear::query()->find($funds['tax_year'])?->isConfirmed(),
        ];
    }
}
