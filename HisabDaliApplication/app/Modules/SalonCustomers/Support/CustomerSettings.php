<?php

namespace App\Modules\SalonCustomers\Support;

use Carbon\CarbonImmutable;

/** M42.06 Limits of the customer pages; config('hisabdali.salon_customers') may change them. Added by hand (batch 26). */
final class CustomerSettings
{
    private const DEFAULTS = [
        'per_page' => 25,
        // Visits and bills shown on the page of a customer.
        'visits' => 20,
        'bills' => 20,
        // Notes about one customer.
        'notes_max' => 50,
        // "Not seen for N days" of the list.
        'away_days' => [30, 60, 90, 180],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.salon_customers.'.$key, self::DEFAULTS[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
