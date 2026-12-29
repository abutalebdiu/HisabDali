<?php

namespace App\Modules\WorkWages\Support;

use Illuminate\Support\Facades\Lang;

/** M70.03, M71.03, M72.03 A step of the work in words (পালিশ), or a fixed key of the brick kiln (raw, load, unload, fire). Added by hand (batch 42). */
final class Steps
{
    public const BRICK = ['raw', 'load', 'unload', 'fire'];

    /** As it is kept: one space between words, 40 letters at most; empty is null. */
    public static function clean(?string $step): ?string
    {
        $step = trim((string) preg_replace('/\s+/u', ' ', (string) $step));

        return $step === '' ? null : mb_substr($step, 0, 40);
    }

    /** As it is compared. */
    public static function key(?string $step): string
    {
        return mb_strtolower((string) self::clean($step));
    }

    public static function label(?string $step, ?string $locale = null): string
    {
        return in_array($step, self::BRICK, true) && Lang::has('work_wages.steps.'.$step, $locale) ? (string) __('work_wages.steps.'.$step, [], $locale) : (string) $step;
    }
}
