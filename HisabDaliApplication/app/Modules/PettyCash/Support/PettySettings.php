<?php

namespace App\Modules\PettyCash\Support;

use Carbon\Carbon;

/**
 * Settings of M13.17 Petty cash and staff cash, from
 * config('hisabdali.petty_cash.*'), with the batch-5 defaults below used
 * until that block is added to config/hisabdali.php (see the batch
 * report, CONFIG). Code reads these settings only through here. Added by
 * hand.
 */
final class PettySettings
{
    public const DEFAULTS = [
        // Box (SRS §7.6 input fields).
        'name' => [2, 80],
        'default_name_bn' => 'খুচরা খরচের ক্যাশ',
        'default_name_en' => 'Petty cash',
        // Alert below, when left empty: this percent of the fixed amount.
        'low_alert_percent' => 20,
        // Staff advance and settlement.
        'advance_account' => '1130',
        'advance_account_name_bn' => 'স্টাফের হাতে অগ্রিম',
        'advance_account_name_en' => 'Staff cash advance',
        // Who may get an advance: an active party with one of these open roles (OI-178).
        // Batch 24 (M39.04): a driver takes money along for the road.
        'staff_roles' => ['worker', 'driver'],
        'purpose' => [2, 200],
        'settlement_lines_max' => 50,
        'note_max' => 200,
        // Voucher prefixes when config hisabdali.vouchers.prefixes lacks them.
        'prefixes' => ['staff_advance' => 'SV', 'staff_settlement' => 'SS'],
        // Daily alert check (routes/console.php, batch report).
        'job_time' => '07:00',
        'per_page' => 25,
        'history_rows' => 30,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.petty_cash.'.$key, data_get(self::DEFAULTS, $key, $default));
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

    /** Number prefix of staff_advance / staff_settlement: config vouchers.prefixes first, then ours. */
    public static function prefix(string $type): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.'.$type) ?? self::get('prefixes.'.$type) ?? strtoupper(substr($type, 0, 2)));
    }

    /** Alert level when none is given: low_alert_percent of the fixed amount, in paisa. */
    public static function defaultAlert(int $floatPaisa): int
    {
        return intdiv($floatPaisa * (int) self::get('low_alert_percent'), 100);
    }
}
