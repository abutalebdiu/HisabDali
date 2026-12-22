<?php

namespace App\Modules\Delivery\Support;

use App\Models\Business;

/**
 * Settings of M19.01 to M19.03 from config('hisabdali.delivery.*'), with
 * the defaults below when a key is missing. What the admin changes (code
 * on or off, tries, more days) is in ShopRules. Added by hand (batch 14).
 */
final class DeliverySettings
{
    /** Where the seller's own tick "send the code by SMS" is kept in businesses.settings. */
    public const SMS = 'delivery_code_sms';

    public const DEFAULTS = [
        // Digits of the buyer's code.
        'code_length' => 4,
        // Shortest and longest reason for finishing without a code (at most 300).
        'why' => [5, 300],
        // How many days ahead the next try may be.
        'next_try_days' => 14,
        // New codes a buyer may take in an hour, from one address.
        'new_codes_per_hour' => 10,
        // Hours before the goods go back on sale that the buyer is reminded.
        'remind_hours' => 24,
        'remind_batch' => 500,
        'per_page' => 25,
        // Days the admin's list of orders finished without a code looks back.
        'no_code_days' => 90,
        // Heaviest a courier limit may be set to, kg.
        'courier_kg_max' => 10000,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.delivery.'.$key, self::DEFAULTS[$key]);
    }

    /** @return array{0: int, 1: int} */
    public static function why(): array
    {
        $value = array_values((array) self::get('why'));

        return [(int) ($value[0] ?? 5), min(300, (int) ($value[1] ?? 300))];
    }

    /** Does this seller pay for an SMS with the code? Off until they tick it. */
    public static function sms(Business $business): bool
    {
        return (bool) (((array) $business->settings)[self::SMS] ?? false);
    }
}
