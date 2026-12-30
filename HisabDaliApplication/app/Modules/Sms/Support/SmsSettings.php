<?php

namespace App\Modules\Sms\Support;

/**
 * Limits and defaults of business SMS (M22.06, M22.07). Each value is read
 * as config('hisabdali.sms_business.<key>') first and falls back to
 * DEFAULTS, so the lead can copy DEFAULTS into config/hisabdali.php
 * ("sms_business" block, see the batch-5 report). The low-balance limit is
 * the owner's own choice and lives in businesses.settings
 * (sms.low_balance_alert, read by SmsWallet::lowLimit).
 */
final class SmsSettings
{
    public const DEFAULTS = [
        // M22.07 "কত SMS বাকি থাকলে জানাবে": starting value and allowed range (0 = no alert).
        'low_balance_alert' => 50,
        'low_balance_alert_max' => 100000,
        // M22.06 field rules: body 1 to 1,000 characters, 1 to 15 segments.
        'max_body' => 1000,
        'max_segments' => 15,
        // BR-M22.06-02: a failure reported within this many hours gives the segments back.
        'refund_hours' => 24,
        // Most segments one credit may add (20 packs of the largest pack, M32.08 / M24.12).
        'max_credit' => 20000000,
        // Rows per page on the SMS log and on the balance page.
        'per_page' => 25,
        'entries_per_page' => 25,
        // Purposes the log knows by name; a sending module may use others
        // (lower-case letters, digits and _, up to 30), shown as "অন্য".
        'purposes' => ['statement', 'dues_reminder', 'receipt', 'manual', 'document_expiry', 'order_update', 'door_code', 'payslip', 'daily_deposit', 'crop_alert', 'salon_reminder', 'laundry_ready', 'tailor_ready', 'repair_ready', 'travel_reminder', 'coop_statement', 'meeting_notice', 'flat_notice', 'flat_dues', 'mess_account', 'rent_account', 'fee_dues', 'fee_receipt', 'class_absent', 'chamber_serial', 'diag_ready', 'vet_vaccine', 'garage_ready', 'garage_service'],
        // Gateway for business SMS: log (writes to the log, sends nothing) or
        // bulksmsbd (Bulk SMS BD; its API key is read from the environment,
        // BULKSMSBD_API_KEY, never from here). Tests always use log.
        'gateway' => 'log',
        // Approved sender ID (masking, M24.12); null = the provider's non-masking number.
        'sender_id' => null,
        'bulksmsbd' => [
            'url' => 'https://bulksmsbd.net/api/smsapi',
            'timeout' => 8,
        ],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.sms_business.'.$key, data_get(self::DEFAULTS, $key));
    }
}
