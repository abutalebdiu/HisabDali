<?php

namespace App\Modules\Profile\Support;

/**
 * M01.03 / M01.04 Settings of the profile and the business switcher.
 * Added by hand. Values come from config('hisabdali.profile.*') when set
 * there (block reported to the integrator), else from DEFAULTS.
 */
final class ProfileSettings
{
    public const DEFAULTS = [
        // M01.03 §2 / MSG-M01.03-02: JPEG, PNG or WebP, at most 10 MB.
        'photo_max_kb' => 10240,
        'photo_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        // Private disk for photo files (same disk as documents by default).
        'disk' => 'local',
        // FR-M01.03-04 [PROPOSED]: a replaced or removed photo's file is deleted after these days.
        'photo_keep_days' => 30,
        // §9 Cancellation: an uploaded photo never put on the profile is deleted after these hours.
        'unused_photo_hours' => 24,
        // M01.03 §2: address_line at most 250 characters.
        'address_max' => 250,
        // Lowest levels a person may pick for their area (FR-M01.03-02).
        'location_levels' => ['district', 'upazila', 'union', 'village'],
        // M01.04 §9 Very large values: the list pages by 25; the summary reads at most 25 businesses a call.
        'businesses_per_page' => 25,
        'summary_max_businesses' => 25,
        // M01.04 §10: summary periods, default this_month.
        'summary_presets' => ['this_month', 'this_season', 'this_fy', 'custom'],
        'summary_default' => 'this_month',
        // FR-M01.04-05: the key that shows a business's figures in the combined summary.
        'summary_key' => 'core.report.summary.view',
        // M01.04 §11 says switching writes no audit event; turn on to keep one anyway.
        'audit_switch' => false,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.profile.'.$key, data_get(self::DEFAULTS, $key, $default));
    }
}
