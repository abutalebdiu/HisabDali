<?php

namespace App\Modules\SalePlans\Support;

use Carbon\CarbonImmutable;

/** M63.05 Fixed limits of selling by instalments, over config('hisabdali.sale_plans'). Added by hand (batch 38). */
final class PlanSettings
{
    private const FIXED = ['count_max' => 60, 'lines' => 3, 'soon_days' => 7, 'remind_days' => 1, 'remind_max' => 7, 'news_time' => '08:40', 'per_page' => 30];

    public static function get(string $key): mixed
    {
        return config('hisabdali.sale_plans.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
