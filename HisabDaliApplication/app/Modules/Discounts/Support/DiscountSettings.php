<?php

namespace App\Modules\Discounts\Support;

/**
 * Settings of M12.05 Discount that the Sales settings do not already hold
 * (the role limits stay in SalesSettings "discount_limits", set by the
 * owner on /panel/sales/settings). Read as config('hisabdali.discounts.*')
 * with these defaults until the block is added to config/hisabdali.php
 * (batch report, CONFIG). Added by hand.
 */
final class DiscountSettings
{
    public const DEFAULTS = [
        // BR-M12.05-02 measures the role limit on the whole voucher only
        // (discount_total ÷ subtotal). true also holds each line's own
        // discount to the limit (the batch-4 behaviour).
        'check_each_line' => false,
        // Percent discounts: 0 to 100 with 2 decimals (SRS §7.3 fields).
        'max_percent' => 100,
        // The owner's role always has this limit and it cannot change (OI-177).
        'owner_percent' => 100,
        // Discount report page.
        'report' => [
            'per_page' => 25,
            'people_max' => 50,
        ],
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.discounts.'.$key, data_get(self::DEFAULTS, $key, $default));
    }
}
