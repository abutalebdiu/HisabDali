<?php

namespace App\Modules\SmsPurchases\Support;

/**
 * M32.08 Buy an SMS pack and M32.04 Manual payment check (SRS R1 Part 7
 * §7.11, §7.12) settings. Each value is config('hisabdali.sms_purchases.<key>')
 * when set, else the default here.
 */
final class SmsPurchaseSettings
{
    public const DEFAULTS = [
        // M32.08 quantity 1 to 20 packs per order.
        'quantity_max' => 20,
        // BR-M32.08-01: an order with no payment claim is cancelled after this many days.
        'cancel_after_days' => 7,
        // BR-M32.08-02: order number SO-<YY>-<SEQ> from one platform sequence.
        'number_prefix' => 'SO',
        'number_pad' => 5,
        // M32.04 ways to pay by hand (bKash API payment M32.05 stays R2).
        'methods' => ['bkash', 'nagad', 'bank'],
        // OI-182 (decided from public sample messages): checked after digit
        // conversion, spaces removed, capitals.
        'txn_patterns' => [
            'bkash' => '/^[A-Z0-9]{10}$/',
            'nagad' => '/^[A-Z0-9]{8}$/',
            'bank' => '/^[A-Z0-9-]{4,30}$/',
        ],
        // {length} in MSG-M32.04-03.
        'txn_lengths' => ['bkash' => '10', 'nagad' => '8', 'bank' => '4-30'],
        // What the admin may type when correcting an ID from the provider statement (BR-M32.04-03).
        'txn_admin_pattern' => '/^[A-Z0-9-]{4,30}$/',
        // Bank sender account: 6 to 20 digits after digit conversion.
        'bank_account_min' => 6,
        'bank_account_max' => 20,
        // paid_on: not more than this many days before the order was made.
        'paid_before_order_days' => 1,
        // Reject reason and the "less or more received" note.
        'reason_min' => 3,
        'reason_max' => 200,
        // Optional screenshot (§3.0.16: one image up to 10 MB).
        'screenshot_max_kb' => 10240,
        'screenshot_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'disk' => 'local',
        // Where the business sends the money. Empty until the owner gives
        // HisabDali's own merchant numbers; the page then says to call support.
        'pay_to' => [
            'bkash' => null,
            'nagad' => null,
            'bank' => null,
        ],
        // Support number shown on the receipt and when pay_to is empty.
        'support_mobile' => null,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.sms_purchases.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** @return list<string> */
    public static function methods(): array
    {
        return array_values((array) self::get('methods'));
    }
}
