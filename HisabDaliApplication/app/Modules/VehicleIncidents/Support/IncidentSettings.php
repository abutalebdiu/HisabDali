<?php

namespace App\Modules\VehicleIncidents\Support;

use Carbon\CarbonImmutable;

/** M37.06 Fixed limits: config hisabdali.vehicle_incidents over the values here. Added by hand (batch 24). */
final class IncidentSettings
{
    private const FIXED = [
        // The account of what it costs, and the one of what others bear (SystemAccounts).
        'cost_account' => '5955',
        'back_account' => '5960',
        'due_account' => '1100',
        'payable_account' => '2010',
        // Pictures of one incident, their weight and longest side after they are drawn again.
        'photos' => 10,
        'photo_kb' => 8192,
        'photo_side' => 1600,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        // Days before the last day of a fine on which the business is told; -1 = once after it is over.
        'remind_days' => [3, 1, 0, -1],
        // An older one is not told about any more.
        'remind_over_days' => 7,
        'job_time' => '08:40',
        'reason_min' => 3,
        'per_page' => 25,
        // Rows on the page of a vehicle and of a driver.
        'recent' => 5,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.vehicle_incidents.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
