<?php

namespace App\Modules\StaffFunds\Support;

use App\Modules\Payroll\Support\PayMath;

/**
 * M79.10 The sums of tax on a salary. Pure: nothing is read or written,
 * whole paisa only. Section 86: the tax of the whole year as it looks now,
 * less what was kept, spread over the months that are left; so more or less
 * pay evens out by itself. Every amount is rounded to the nearest paisa.
 * The minimum tax is not applied by an employer. Added by hand (batch 26).
 */
final class TaxMath
{
    /**
     * @param  array<string, mixed>  $rules  a SalaryTaxYear as an array
     * @return array{income: int, exempt: int, taxable: int, free: int, over: int, steps: list<array{amount: int, rate_bp: int, tax: int}>, gross_tax: int, rebate_income: int, rebate_invest: int, rebate_max: int, rebate: int, tax: int}
     */
    public static function year(array $rules, string $category, int $dependants, int $income, int $investment): array
    {
        $income = max(0, $income);
        $exempt = min(PayMath::share($income, 1, max(1, (int) $rules['exempt_divisor'])), (int) $rules['exempt_max_paisa']);
        $taxable = $income - $exempt;
        $free = (int) $rules['free_'.$category.'_paisa'] + $dependants * (int) $rules['free_dependant_paisa'];
        $rest = $over = max(0, $taxable - $free);
        $steps = [];

        foreach ((array) $rules['slabs'] as $slab) {
            $part = $slab['width_paisa'] === null ? $rest : min($rest, (int) $slab['width_paisa']);

            if ($part <= 0) {
                break;
            }

            $steps[] = ['amount' => $part, 'rate_bp' => (int) $slab['rate_bp'], 'tax' => PayMath::share($part, (int) $slab['rate_bp'], 10000)];
            $rest -= $part;
        }

        $tax = array_sum(array_column($steps, 'tax'));
        $byIncome = PayMath::share($taxable, (int) $rules['rebate_income_bp'], 10000);
        $byInvest = PayMath::share(max(0, $investment), (int) $rules['rebate_invest_bp'], 10000);
        // Nothing told, no rebate; and never more than the tax.
        $rebate = min($tax, $byIncome, $byInvest, (int) $rules['rebate_max_paisa']);

        return [
            'income' => $income, 'exempt' => $exempt, 'taxable' => $taxable, 'free' => $free, 'over' => $over, 'steps' => $steps, 'gross_tax' => $tax,
            'rebate_income' => $byIncome, 'rebate_invest' => $byInvest, 'rebate_max' => (int) $rules['rebate_max_paisa'], 'rebate' => $rebate, 'tax' => $tax - $rebate,
        ];
    }

    /** This month's part of what is left; too much kept is nothing now, and evens out. */
    public static function month(int $yearTax, int $kept, int $monthsLeft): int
    {
        return PayMath::share(max(0, $yearTax - $kept), 1, max(1, $monthsLeft));
    }
}
