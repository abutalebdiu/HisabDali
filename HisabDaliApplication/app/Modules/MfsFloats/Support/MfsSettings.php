<?php

namespace App\Modules\MfsFloats\Support;

/**
 * M65 Lists and limits of the pages of an agent: config hisabdali.mfs_agent
 * over these. No rate of a commission, no limit of a company and no charge is
 * proposed anywhere: his contract says them. Added by hand (batch 39).
 */
final class MfsSettings
{
    private const DEFAULTS = [
        // Companies in words only: key => [Bangla, English].
        'providers' => [
            'agent' => ['bkash' => ['bKash', 'bKash'], 'nagad' => ['Nagad', 'Nagad'], 'rocket' => ['রকেট', 'Rocket'], 'upay' => ['উপায়', 'Upay'], 'other' => ['অন্য', 'Other']],
            'recharge' => ['gp' => ['গ্রামীণফোন', 'Grameenphone'], 'robi' => ['রবি', 'Robi'], 'airtel' => ['এয়ারটেল', 'Airtel'], 'banglalink' => ['বাংলালিংক', 'Banglalink'], 'teletalk' => ['টেলিটক', 'Teletalk'], 'other' => ['অন্য', 'Other']],
        ],
        'floats_max' => 30,
        // Buttons with a sum on the entry pages, in taka.
        'chips' => [500, 1000, 2000, 5000],
        'recharge_chips' => [20, 50, 100, 200],
        // Above it a figure is a slip of the finger (taka): one entry, and the total of a time. No law.
        'entry_max' => 500000,
        'total_max' => 10000000,
        'count_max' => 5000,
        // Minutes in which a person may take back his own last entry.
        'undo_minutes' => 10,
        // How many days back a total can be written.
        'back_days' => 31,
        'recent' => 15,
        'per_page' => 50,
        'days_per_page' => 31,
        // The reminder that the day is not matched yet.
        'remind' => 1,
        'remind_time' => '21:30',
        'hints' => 6,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.mfs_agent.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** key => company in words, for a kind of float. @return array<string, string> */
    public static function providers(string $kind): array
    {
        $at = app()->getLocale() === 'en' ? 1 : 0;

        return array_map(fn ($names) => (string) (((array) $names)[$at] ?? ((array) $names)[0]), (array) self::get('providers.'.$kind));
    }

    public static function providerLabel(string $kind, string $key): string
    {
        return self::providers($kind)[$key] ?? $key;
    }
}
