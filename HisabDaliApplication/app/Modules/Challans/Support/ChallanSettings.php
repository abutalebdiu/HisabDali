<?php

namespace App\Modules\Challans\Support;

use Carbon\Carbon;

/**
 * Settings of M12.09 Delivery challan, from config('hisabdali.challans.*'),
 * with the defaults below used until that block is added to
 * config/hisabdali.php (wiring B). Code reads these settings only through
 * here. Added by hand.
 */
final class ChallanSettings
{
    public const DEFAULTS = [
        // Number series per business: DC-YY-DEVICE-NNNN (like vouchers).
        'prefix' => 'DC',
        // Lines on one challan.
        'max_lines' => 100,
        // Field limits.
        'name_max' => 100,
        'address_max' => 300,
        'vehicle_max' => 150,
        'notes_max' => 500,
        // Reason to cancel.
        'reason' => [3, 200],
        // The receiver's signature or photo: private disk, folder, largest file, file kinds [default to confirm].
        'proof_disk' => 'local',
        'proof_max_kb' => 2048,
        'proof_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'per_page' => 25,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.challans.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** Today in Asia/Dhaka, YYYY-MM-DD. */
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
