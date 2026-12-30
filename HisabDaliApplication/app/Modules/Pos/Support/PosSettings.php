<?php

namespace App\Modules\Pos\Support;

use App\Models\Business;
use Carbon\Carbon;

/**
 * Settings of M14 Shop / POS (M14.01 bill, M14.02 barcode and receipt,
 * M14.03 retail / wholesale price, M14.04 outlets), from
 * config('hisabdali.pos.*'), with the defaults below used until that
 * block is added to config/hisabdali.php (wiring A.md). The owner's own
 * choices (businesses.settings pos_*) win where a key is theirs. Code reads
 * these settings only through here. Added by hand (batch 9).
 */
final class PosSettings
{
    public const DEFAULTS = [
        // The outlet made the first time a business opens the POS with none [default to confirm].
        'default_outlet_name' => 'মূল দোকান',
        // M14.04: an outlet with no staff list is open to everyone who may use the POS;
        // false = only the owner and the listed staff [default to confirm].
        'open_when_no_staff' => true,
        // Field limits.
        'name' => [2, 80],
        'address_max' => 200,
        // M14.01 bill.
        'max_lines' => 100,
        'max_payment_lines' => 4,
        // The price kinds the POS switch offers (M14.03); dealer and special lists
        // reach a bill through the customer's own list.
        'kinds' => ['retail', 'wholesale'],
        // After saving, open the receipt and start printing [default to confirm].
        'auto_print' => true,
        // M14.02 receipt: paper sizes; the outlet picks one, the receipt page may switch.
        'papers' => ['thermal80', 'thermal58', 'a5', 'a4'], // 58 mm: batch 46
        'default_paper' => 'thermal80',
        // M14.02 barcode labels (Code 128, drawn as SVG on the server, no package).
        'labels' => [
            'max_total' => 500,
            'max_copies' => 100,
            'rows' => 10,
            // Label size in millimetres and the bar height; sheet = A4 grid, roll = one label per row.
            'width_mm' => 50,
            'height_mm' => 30,
            'bar_height' => 40,
            'module_px' => 1.4,
            'layouts' => ['sheet', 'roll'],
            'default_layout' => 'sheet',
            'show_price' => true,
            'show_business' => true,
        ],
        // Outlets per page.
        'per_page' => 25,

        // M14.05 shift / daily closing (batch 10). The owner's own choice of 'required', 'tolerance_paisa'
        // is kept in businesses.settings (pos_shift_required, pos_shift_tolerance_paisa).
        'shift_required' => false,         // a bill needs an open shift [default to confirm]
        'shift_tolerance_paisa' => 1000,   // a difference above ৳10.00 needs a written reason [default to confirm]
        'shift' => [
            // The highest tolerance the owner may set.
            'tolerance_max_paisa' => 1000000,
            // Post the difference through a cash count (M13.02); false = only write it on the shift.
            'post_difference' => true,
            // Tell the people who may reopen a shift when a difference is above the tolerance.
            'notify_difference' => true,
            // The reason of a difference and of reopening (the voucher engine takes 10 to 250).
            'reason' => [10, 250],
            'note_max' => 250,
            // Number of a shift: prefix-year-running number of the business.
            'number_prefix' => 'SH',
            'number_digits' => 5,
            'per_page' => 25,
        ],

        // M14.06 selling while the internet is down (batch 10). The owner's own switch: pos_offline_enabled.
        'offline_enabled' => true,
        'offline' => [
            // Bills the browser sends in one go, and seconds between tries while bills wait.
            'batch' => 20,
            'retry_seconds' => 30,
            // Bills one browser keeps waiting at most; then it asks for the internet.
            'queue_max' => 500,
            // The counter page and the catalogue open without internet for this long after the last online use.
            'cache_hours' => 72,
            // Minutes between two readings of the catalogue (prices, stock, customers) while the page stays open.
            'catalogue_minutes' => 10,
            // Seconds the counter waits for an answer before it keeps the bill in the browser.
            'timeout_seconds' => 15,
            // A bill dated older than this, or later than now plus the minutes, gets today's date and the flag
            // clock_wrong (the device's clock is not right) [default to confirm].
            'max_age_days' => 30,
            'clock_ahead_minutes' => 10,
            // Items and price rows sent to the browser or the phone at most.
            'catalogue_max' => 5000,
            'per_page' => 25,
        ],

        // M14.06 stock shortfalls of offline bills.
        'stock_conflict' => [
            'note' => [3, 250],
            'per_page' => 25,
        ],
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.pos.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** The owner's own POS choice (businesses.settings "pos_<key>"), else the default. */
    public static function forBusiness(Business $business, string $key): mixed
    {
        $own = ($business->settings ?? [])['pos_'.$key] ?? null;

        return $own ?? self::get($key);
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return array_values((array) self::get('kinds'));
    }

    /** @return list<string> */
    public static function papers(): array
    {
        return array_values((array) self::get('papers'));
    }

    /** Today in Asia/Dhaka, YYYY-MM-DD. */
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
