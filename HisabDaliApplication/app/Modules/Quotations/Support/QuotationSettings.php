<?php

namespace App\Modules\Quotations\Support;

use App\Models\Business;
use Carbon\Carbon;

/**
 * Settings of M12.07 Quotation, estimate and sales order, from
 * config('hisabdali.quotations.*'), with the defaults below used until that
 * block is added to config/hisabdali.php (wiring B). The owner's own
 * choices (valid days, terms) are kept in businesses.settings and win over
 * the defaults: quotation_valid_days, quotation_terms. Added by hand.
 */
final class QuotationSettings
{
    public const DEFAULTS = [
        // Days a new quotation stays valid (valid_until = date + days) [default to confirm].
        'valid_days' => 15,
        // The owner may choose 1–365 days.
        'valid_days_range' => [1, 365],
        // Terms printed under a new quotation; the owner writes their own on the settings page.
        'terms' => '',
        'terms_max' => 1000,
        'notes_max' => 500,
        // Item lines on one quotation, and empty rows the form starts with.
        'max_item_lines' => 100,
        'form_item_rows' => 3,
        // Number series per business: PREFIX-YY-DEVICE-NNNN, like vouchers (fiscal year July).
        'prefixes' => ['quotation' => 'QT', 'estimate' => 'ES', 'order' => 'SO'],
        // Reason to reject or cancel.
        'reason' => [3, 200],
        // Days a shared quotation link works (signed URL), and views per minute.
        'link_days' => 15,
        'web_rate_per_minute' => 30,
        // SMS: purpose key in sms_messages, longest text the preview allows.
        'sms_purpose' => 'quotation',
        'sms_max_chars' => 480,
        // Mark draft/sent quotations past valid_until as expired when a list or page is read
        // (the daily job does the same for every business).
        'expire_on_read' => true,
        // Show the estimated VAT on a quotation when M13.18 VAT is on for the business.
        'show_vat_estimate' => true,
        'per_page' => 25,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.quotations.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** Days a new quotation stays valid: the owner's own choice, else the default. */
    public static function validDays(Business $business): int
    {
        $own = ($business->settings ?? [])['quotation_valid_days'] ?? null;
        [$min, $max] = self::range('valid_days_range');
        $days = is_numeric($own) ? (int) $own : (int) self::get('valid_days');

        return max($min, min($max, $days));
    }

    /** Terms a new quotation starts with: the owner's own text, else the default. */
    public static function terms(Business $business): string
    {
        $own = ($business->settings ?? [])['quotation_terms'] ?? null;

        return is_string($own) ? $own : (string) self::get('terms');
    }

    public static function prefix(string $kind): string
    {
        return (string) self::get('prefixes.'.$kind);
    }

    /** Today in Asia/Dhaka, YYYY-MM-DD. */
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
