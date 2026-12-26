<?php

namespace App\Modules\CompanyDues\Support;

use Carbon\CarbonImmutable;

/** M60.03 Settings of the companies of a feed shop; config('hisabdali.company_dues.…') wins over these. Added by hand (batch 36). */
final class CompanySettings
{
    private const DEFAULTS = [
        // The one notice of a day: so many days before the last day to pay a purchase.
        'notice_on' => true, 'notice_days' => 3, 'notice_time' => '09:25',
        // Most days to pay that can be typed.
        'pay_days_max' => 365,
        // Longest time of one target, in days.
        'target_days_max' => 366,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.company_dues.'.$key, self::DEFAULTS[$key]);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
