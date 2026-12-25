<?php

namespace App\Modules\MyTasks\Support;

use Carbon\CarbonImmutable;

/** Limits and hours of the to-do list (config hisabdali.my_tasks). Added by hand (batch 34). */
final class TaskSettings
{
    public static function get(string $key): mixed
    {
        return config('hisabdali.my_tasks.'.$key);
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka');
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }
}
