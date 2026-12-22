<?php

namespace App\Modules\DataExports\Support;

/**
 * M26.07 Data export settings from config('hisabdali.data_exports.*'), with
 * the batch-7 defaults below used until that block is added to
 * config/hisabdali.php (see the batch report, CONFIG). Code reads them only
 * through here. Added by hand.
 */
final class ExportSettings
{
    public const DEFAULTS = [
        // FR-M26.07-06 [PROPOSED]: requests accepted per user per day (Asia/Dhaka), by scope.
        'personal_per_day' => 3,
        'business_per_day' => 3,
        // FR-M26.07-11: links per export (per part when split) and how long one link works.
        'max_downloads' => 5,
        'link_minutes' => 10,
        // FR-M26.07-12, retention.export_file_days: a ready file is kept this many days.
        'file_days' => 7,
        // Job step 5: a run longer than this is failed (timeout).
        'job_time_limit_minutes' => 120,
        // A queued row the worker has not started after this many minutes is sent to the queue again.
        'requeue_after_minutes' => 10,
        // Queue name of the job (export.build, queue "exports").
        'queue' => 'exports',
        // BR-M26.07-06: a ZIP above this is split into numbered parts.
        'part_max_mb' => 1024,
        // BR-M26.07-07: rows per Excel sheet, and the most rows a business may have for the xlsx format.
        'sheet_max_rows' => 1000000,
        'xlsx_max_total_rows' => 3000000,
        // Job step 3: rows read per batch.
        'batch_rows' => 5000,
        // BR-M26.07-06: size estimate, bytes per voucher line and ledger line.
        'bytes_per_line' => 1024,
        // Private disk and folder: <folder>/<export id>/part<n>.<ext> (a key with no names).
        'disk' => 'local',
        'folder' => 'exports',
        // BR-M26.07-03: notifications of the last year, AI requests of the last 90 days.
        'notifications_days' => 365,
        'ai_days' => 90,
        // FR-M26.07-02: verification code purpose (AccountSecurity\Support\Otp) for a business export.
        'otp_purpose' => 'data_export',
        // Job step 5: more failures than this in an hour raise an admin alert (NTF-10 stand-in: error log).
        'failure_alert_per_hour' => 3,
        // Lists: the person's and the Owner's cards show the last 5; the admin list pages by 25.
        'list_last' => 5,
        'per_page' => 25,
        // Reason an admin types to cancel or expire one (§6).
        'admin_reason' => [10, 250],
        // BR-M26.07-05 party_balances: control accounts whose ledger balance must equal the sum of party balances.
        'party_accounts' => ['1100', '1110', '1120', '2010', '2020', '2100', '2110', '2120'],
        // First sheet: balances shown besides every cash, bank and mobile money account.
        'summary_accounts' => ['1100', '1110', '1120', '1200', '1210', '1220', '2010', '2020', '2100', '2110', '2120'],
        // Business tables exported besides the 17 sheets of BR-M26.07-02, when they exist:
        // table => module key (null: always). Rows are read by business_id.
        'extra_tables' => [
            'loans' => 'core.ledger',
            'cash_counts' => 'core.ledger',
            'stock_entries' => 'core.inventory',
            'stock_entry_lines' => 'core.inventory',
            'labour_workers' => 'agri.labor',
            'labour_attendances' => 'agri.labor',
            'labour_wage_payments' => 'agri.labor',
            'machinery_uses' => 'agri.labor',
            'harvests' => 'agri.harvest',
            'meters' => 'core.party',
            'meter_readings' => 'core.party',
            'recurring_bills' => 'core.ledger',
        ],
        // BR-M26.07-04: values shown whole in each copy (table.field); every other
        // sensitive field follows config security.sensitive_fields (masked to the last 4 or left out).
        'reveal' => [
            'personal' => ['users.mobile'],
            'business' => ['parties.mobile', 'accounts.account_ref'],
        ],
        // Columns never written, in any table (BR-M26.07-04 last row: passwords, OTP hashes, tokens, secrets).
        'never_columns' => ['password', 'remember_token', 'push_token', 'session_hash', 'secret', 'recovery_codes', 'token', 'code_hash', 'otp_hash', 'device_uuid'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.data_exports.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    public static function partMaxBytes(): int
    {
        return max(1, (int) self::get('part_max_mb')) * 1024 * 1024;
    }
}
