<?php

namespace App\Modules\CompanyDues\Support;

use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;

/** M60.03 Settings of the companies of a feed shop; config('hisabdali.company_dues.…') wins over these. Added by hand (batch 36). */
final class CompanySettings
{
    /** Module => its key: a feed shop, or a pharmacy (batch 46). */
    private const MODULES = ['M60' => 'commerce.feed_shop', 'M83' => 'commerce.pharmacy'];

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

    /** The signed-in person may see (view) or write (manage) here: by the key of a module that is on in the open business (batch 46). */
    public static function may(string $what): bool
    {
        $b = CurrentBusiness::get();

        foreach ($b === null ? [] : self::MODULES as $module => $key) {
            if (ModuleSwitch::on($b, $module) && Access::allows($key.'.company.'.$what)) {
                return true;
            }
        }

        return false;
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
