<?php

namespace App\Modules\MyDays\Support;

/** M56.04 A few kind words to copy and send by hand. Words of faith only when the person asks for them. Nothing is sent from here. Added by hand (batch 34). */
final class Wishes
{
    /** @return list<string> */
    public static function of(string $kind, string $name, bool $faith): array
    {
        $words = fn (string $key) => array_values(array_filter((array) __('my_days.wishes.'.$key, ['name' => $name]), fn ($w) => is_string($w) && ! str_starts_with($w, 'my_days.')));

        return array_map(fn (string $w) => str_replace(':name', $name, $w), [...$words($kind), ...($faith ? $words($kind.'_faith') : [])]);
    }

    public static function hasFaith(string $kind): bool
    {
        return is_array(__('my_days.wishes.'.$kind.'_faith'));
    }
}
