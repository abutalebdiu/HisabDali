<?php

namespace App\Modules\SmsPacks\Support;

/**
 * M24.12 SMS packs, prices, grants and sender IDs (SRS R1 Part 7 §7.9)
 * settings. Each value is config('hisabdali.sms_packs.<key>') when set,
 * else the default here. The gateway cost the admin saves on
 * /admin/sms_packs/costs (settings row "sms_packs.costs") wins over
 * gateway_cost below (GatewayCosts).
 */
final class SmsPackSettings
{
    public const DEFAULTS = [
        // Pack form limits (PG-D40).
        'name_min' => 2,
        'name_max' => 60,
        'count_max' => 1000000,
        'valid_days_max' => 3650,
        'sort_max' => 999,
        // Gateway cost per SMS segment, in taka, before the admin saves a value.
        // Bulk SMS BD's public prices (Plan/02, proposals until the contract, OI-27):
        // non-masking ৳0.35 at 1,000, masking ৳0.55, masking fee ৳500 a month.
        'gateway_cost' => [
            'cost_per_segment_nonmasking' => '0.3500',
            'cost_per_segment_masking' => '0.5500',
            'masking_monthly_fee' => '500.00',
        ],
        // Rate limits of the cost form (rate 0.0000 to 100.0000; fee 0.00 to 999,999.99).
        'cost_max' => 100,
        'fee_max' => 999999.99,
        // Free grant (BR-M24.12-02).
        'grant_max' => 100000,
        'reason_min' => 3,
        'reason_max' => 200,
        // How many businesses the grant form's search shows.
        'business_search_max' => 20,
        // Masking sender ID (OI-181: 3 to 11 English letters, digits and spaces, one letter at least).
        'sender_id_min' => 3,
        'sender_id_max' => 11,
        'sender_id_regex' => '/^(?=.*[A-Za-z])[A-Za-z0-9 ]+$/',
        // Papers with the application (§3.0.16: JPEG, PNG, WebP, PDF up to 10 MB).
        'files_min' => 1,
        'files_max' => 5,
        'file_max_kb' => 10240,
        'file_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'disk' => 'local',
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.sms_packs.'.$key) ?? data_get(self::DEFAULTS, $key);
    }
}
