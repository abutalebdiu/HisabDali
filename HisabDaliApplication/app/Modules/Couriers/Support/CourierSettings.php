<?php

namespace App\Modules\Couriers\Support;

/** Settings of M19.04 from config('hisabdali.couriers.*'), with the defaults below when a key is missing; what differs by company is in the couriers table. Added by hand (batch 17). */
final class CourierSettings
{
    public const DEFAULTS = [
        // Seconds to wait for a courier's server.
        'timeout' => 20,
        // Minutes between two looks at the same parcel, parcels looked at in one run, days after which we stop asking.
        'look_minutes' => 60,
        'look_batch' => 200,
        'look_days' => 60,
        // Calls to our notice address a minute, from one place.
        'notices_per_minute' => 120,
        'per_page' => 25,
        'max_grams' => 1000000,
        // Rows and size of an area list.
        'area_rows' => 2000,
        'area_kb' => 1024,
        // Days the admin's desk looks back at first.
        'desk_days' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.couriers.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
