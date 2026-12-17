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
        'papers' => ['thermal80', 'a5', 'a4'],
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
