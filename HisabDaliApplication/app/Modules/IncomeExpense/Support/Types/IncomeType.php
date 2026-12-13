<?php

namespace App\Modules\IncomeExpense\Support\Types;

/**
 * M13.03 Voucher type income (IN), posting rule income.v1 (SRS R1 Part 4b
 * BR-M13.03-03, -10): Dr each payment account, Dr 1100 পাওনা with the party
 * for what is not yet received / Cr each category with its cycle and asset.
 *
 *     IN-26-K7Q2-0003: Dr 1100 পাওনা (মতিন) ৳400.00 / Cr 4090 অন্যান্য আয় ৳400.00 (PL-004)
 */
final class IncomeType extends CategoryVoucherType
{
    protected function categoryType(): string
    {
        return 'income';
    }

    protected function categorySide(): string
    {
        return 'credit';
    }
}
