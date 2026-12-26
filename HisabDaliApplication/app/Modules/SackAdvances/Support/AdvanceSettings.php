<?php

namespace App\Modules\SackAdvances\Support;

use Carbon\CarbonImmutable;

/** M61.04 Settings of advances against sacks (config hisabdali.sack_advances) with what holds when one is missing. Added by hand (batch 37). */
final class AdvanceSettings
{
    private const DEFAULTS = ['notice_days' => 1, 'notice_time' => '09:35', 'ahead_days' => 730, 'back_days' => 730];

    public static function get(string $key): mixed
    {
        return config('hisabdali.sack_advances.'.$key) ?? self::DEFAULTS[$key];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
