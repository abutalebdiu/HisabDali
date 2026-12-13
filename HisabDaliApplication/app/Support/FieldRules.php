<?php

namespace App\Support;

use App\Rules\BdMobile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Standard rules for each kind of field, taken from SRS Part 1 §3.0.7 to §3.0.9.
 * Every form uses these so the same kind of field is checked the same way:
 *
 *     'amount'   => ['required', ...FieldRules::money()],
 *     'qty'      => ['required', ...FieldRules::quantity()],
 *     'mobile'   => ['required', ...FieldRules::mobile()],
 *     'name'     => ['required', ...FieldRules::personName()],
 *     'sold_on'  => ['required', ...FieldRules::businessDate()],
 *
 * "required" or "nullable" is always added by the form, because only the
 * form knows whether the field must be filled in.
 */
class FieldRules
{
    /** Money that must be above zero: 0.01 to 999,999,999,999.99, 2 decimals (BR-NUM-03). */
    public static function money(): array
    {
        return ['numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'];
    }

    /** Money that may be zero, such as a discount or an opening balance. */
    public static function moneyOrZero(): array
    {
        return ['numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'];
    }

    /** Quantity: 0.001 to 99,999,999,999.999, 3 decimals (BR-NUM-03). */
    public static function quantity(): array
    {
        return ['numeric', 'decimal:0,3', 'min:0.001', 'max:99999999999.999'];
    }

    /** Rate or unit cost: up to 4 decimals (§3.0.7). */
    public static function rate(): array
    {
        return ['numeric', 'decimal:0,4', 'min:0', 'max:9999999999.9999'];
    }

    /** Percentage: 0 to 100, 2 decimals (§3.0.7). */
    public static function percent(): array
    {
        return ['numeric', 'decimal:0,2', 'min:0', 'max:100'];
    }

    /** Whole number count, such as people or months. */
    public static function count(int $min = 0, int $max = 2147483647): array
    {
        return ['integer', "min:{$min}", "max:{$max}"];
    }

    /**
     * Business date: the day a thing happened, YYYY-MM-DD, not later than
     * today in Asia/Dhaka (BR-DATE-01). The app clock is UTC, so "today" is
     * worked out in Dhaka here.
     */
    public static function businessDate(): array
    {
        $today = Carbon::now('Asia/Dhaka')->toDateString();

        return ['date_format:Y-m-d', "before_or_equal:{$today}", 'after_or_equal:2000-01-01'];
    }

    /** Plan date: due dates, schedules, lease ends. May be in the future. */
    public static function planDate(): array
    {
        return ['date_format:Y-m-d', 'after_or_equal:2000-01-01'];
    }

    /** Bangladeshi mobile number (BR-TXT-04). */
    public static function mobile(): array
    {
        return ['string', new BdMobile];
    }

    /**
     * Person or party name: 2 to 100 characters, Bangla or Latin letters,
     * spaces, ".", "-", "'" (BR-TXT-06), no digits. ZWJ and ZWNJ are allowed because
     * some Bangla spellings need them.
     */
    public static function personName(): array
    {
        // Each character is a Bangla or Latin letter or sign, or one of the allowed marks.
        // Digits (০-৯, 0-9) and symbols such as ৳ are refused.
        return ['string', 'min:2', 'max:100', "regex:/^(?:(?=[\\p{Bengali}\\p{Latin}])[\\p{L}\\p{M}]|[ .\\-'\\x{200C}\\x{200D}])+$/u"];
    }

    /** Short free text such as a title or reference. */
    public static function shortText(int $max = 255): array
    {
        return ['string', "max:{$max}"];
    }

    /** Long free text such as a note or an address. */
    public static function longText(int $max = 2000): array
    {
        return ['string', "max:{$max}"];
    }

    /** Email address. */
    public static function email(): array
    {
        return ['string', 'email', 'max:255'];
    }

    /** One value from a fixed list, for example a status or a payment method. */
    public static function oneOf(array $allowed): array
    {
        return ['string', Rule::in($allowed)];
    }
}
