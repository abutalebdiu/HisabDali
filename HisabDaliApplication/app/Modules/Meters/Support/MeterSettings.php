<?php

namespace App\Modules\Meters\Support;

use Carbon\Carbon;

/**
 * Settings of M13.14 Utility meter reading, from config('hisabdali.meters.*'),
 * with the defaults below used until that block is added to
 * config/hisabdali.php (see the batch report, CONFIG). Code reads these
 * settings only through here. Added by hand.
 */
final class MeterSettings
{
    public const DEFAULTS = [
        // Field limits (SRS §7.5 input fields).
        'name' => [2, 80],
        'meter_no_max' => 30,
        'token_no_max' => 30,
        // The unit each utility may use; the first is the default (SRS `unit`).
        'units' => [
            'electricity' => ['kwh'],
            'gas' => ['m3'],
            'water' => ['m3', 'litre'],
        ],
        // BR-M13.14-02: a reading whose units are more than this many times the
        // average of the last periods asks "ঠিক আছে?" before it is saved.
        'unusual_factor' => 3,
        'unusual_periods' => 3,
        // A meter may have sub-meters, a sub-meter may not (depth at most 2).
        'max_depth' => 2,
        // BR-M13.14-03: a recharge posts an `expense` (EX) voucher on the linked
        // bill's heading, else on this heading (অন্যান্য খরচ).
        'recharge_account' => '5290',
        // The payment account a recharge starts with (SRS default 1010).
        'payment_account_default' => '1010',
        // Lists.
        'per_page' => 25,
        'readings_on_page' => 24,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.meters.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** Units a utility may use. @return list<string> */
    public static function unitsFor(string $utility): array
    {
        return array_values((array) (self::get('units')[$utility] ?? []));
    }

    /** Every unit any utility may use. @return list<string> */
    public static function allUnits(): array
    {
        return array_values(array_unique(array_merge(...array_values(array_map(fn ($u) => (array) $u, (array) self::get('units'))))));
    }

    /** Today in Asia/Dhaka, YYYY-MM-DD. */
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
