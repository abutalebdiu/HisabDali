<?php

namespace App\Modules\Lots\Support;

use App\Models\Business;

/**
 * Lot, expiry and low-stock settings from config('hisabdali.lots.*'), with
 * the defaults below used until that block is added to config/hisabdali.php
 * (see the batch report, CONFIG). Code reads these settings only through here.
 */
final class LotSettings
{
    public const DEFAULTS = [
        // Number of a lot made without a typed batch number (BR-M09.03-05, §3.0.10): LT-YY-SRV0-NNNN.
        'prefix' => 'LT',
        // Number of a lot split paper (stand-in for SA vouchers of kind lot_split).
        'split_prefix' => 'LA',
        // Typed batch numbers: 1–30 letters, digits, "-" and "/" (Bangla digits stored as ASCII).
        'lot_no_max' => 30,
        'lot_no_pattern' => '/^[A-Za-z0-9\-\/]{1,30}$/',
        // Expiry date at most this many years after the lot date (MSG-M09.03-04).
        'expiry_max_years' => 10,
        // Business setting fallbacks (businesses.settings wins): warn days before expiry (0–180, 0 = off)
        // and the low-stock alert switch (M09.04).
        'expiry_alert_days' => 30,
        'expiry_alert_days_max' => 180,
        'low_stock_alert' => true,
        // At most one low-stock notice per item in this many hours (inventory.low_stock_repeat_hours).
        'low_stock_repeat_hours' => 24,
        // Notification types handed to App\Modules\Notifications\Support\Notify when it exists, by alert kind
        // (the Notifications catalogue: NTF-21 stock.lot_expiring / stock.lot_expired, NTF-22 stock.low).
        'notify_types' => ['lot_expiring' => 'stock.lot_expiring', 'lot_expired' => 'stock.lot_expired', 'low_stock' => 'stock.low'],
        // Movement types that make a new lot when a lot-tracked item's in-line names none (FR-M09.03-03).
        'new_lot_types' => ['opening', 'harvest_in', 'purchase_in', 'adjust_in', 'sale_return_in', 'seed_keep_in', 'process_in'],
        // Lot source by movement type.
        'sources' => [
            'harvest_in' => 'harvest', 'purchase_in' => 'purchase', 'opening' => 'opening',
            'adjust_in' => 'adjust', 'sale_return_in' => 'return', 'seed_keep_in' => 'other', 'process_in' => 'other',
        ],
        // Lot detail: grade and moisture of a harvest lot (Part 1 §5.6).
        'grades' => ['a', 'b', 'c'],
        'moisture' => [0, 100],
        'notes_max' => 250,
        'split_notes_max' => 500,
        'reverse_reason' => [10, 250],
        // Lists.
        'per_page' => 25,
        'movements_per_page' => 50,
        'picker_max' => 50,
        // Dashboard card: rows shown.
        'card_max' => 5,
        // Recent alerts listed on the alerts page.
        'alerts_shown' => 50,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.lots.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $v = array_values((array) self::get($key));

        return [(int) ($v[0] ?? 0), (int) ($v[1] ?? 0)];
    }

    /** Warn this many days before expiry (business setting expiry_alert_days; 0 = no warning). */
    public static function expiryAlertDays(Business $business): int
    {
        $own = ($business->settings ?? [])['expiry_alert_days'] ?? null;
        $days = (int) ($own ?? config('hisabdali.business.settings.expiry_alert_days') ?? self::get('expiry_alert_days'));

        return max(0, min((int) self::get('expiry_alert_days_max'), $days));
    }

    /** Business setting low_stock_alert (M09.04, default on). */
    public static function lowStockAlert(Business $business): bool
    {
        $own = ($business->settings ?? [])['low_stock_alert'] ?? null;

        return (bool) ($own ?? config('hisabdali.business.settings.low_stock_alert') ?? self::get('low_stock_alert'));
    }
}
