<?php

namespace App\Modules\StaffFunds\Database\Seeders;

use App\Modules\StaffFunds\Models\SalaryTaxYear;
use Illuminate\Database\Seeder;

/**
 * M79.10 The rules of salary tax for the income years 2025-26 and 2026-27,
 * as they were looked up on 23 December 2026. Nobody of the trade has
 * confirmed them: confirmed_by stays empty until the admin fills it in. A
 * year that is there already is left as it is. Added by hand (batch 26).
 */
class SalaryTaxYearSeeder extends Seeder
{
    private const SOURCE = 'Income Tax Act 2023 as changed by the Finance Act 2026. Free sums, steps and rebate: PwC Bangladesh, "Finance Act, 2026: Key Amendments" (pwc.com/bd); same steps at bdservicerules.info (2 July 2026). Exempt third of the salary and 3% of taxable income: The Smart Accountant BD, FAQ 2026-27; Taxpert BD. Read on 23 December 2026.';

    public function run(): void
    {
        foreach (['2025-26' => '2026-27', '2026-27' => '2027-28'] as $income => $assessment) {
            if (SalaryTaxYear::query()->where('income_year', $income)->exists()) {
                continue;
            }

            (new SalaryTaxYear)->forceFill([
                'income_year' => $income, 'assessment_year' => $assessment, 'source' => self::SOURCE,
                'free_general_paisa' => 40000000, 'free_woman_paisa' => 45000000, 'free_disability_paisa' => 52500000, 'free_hero_paisa' => 55000000, 'free_dependant_paisa' => 5000000,
                'slabs' => [
                    ['width_paisa' => 30000000, 'rate_bp' => 1000], ['width_paisa' => 40000000, 'rate_bp' => 1500], ['width_paisa' => 50000000, 'rate_bp' => 2000],
                    ['width_paisa' => 200000000, 'rate_bp' => 2500], ['width_paisa' => null, 'rate_bp' => 3000],
                ],
                'exempt_divisor' => 3, 'exempt_max_paisa' => 50000000, 'rebate_income_bp' => 300, 'rebate_invest_bp' => 1000, 'rebate_max_paisa' => 75000000,
            ])->save();
        }
    }
}
