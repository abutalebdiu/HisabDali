<?php

namespace App\Modules\SystemHealth\Support;

/**
 * M26.02 and M26.03 settings that are config only (config/hisabdali.php
 * block "system_health", copied from DEFAULTS by the lead). Each value is
 * config('hisabdali.system_health.<key>') when set there, else the default
 * here. Thresholds the admin changes on the settings page live in
 * MonitorSettings (saved values over the "thresholds" defaults below).
 * Added by hand. Every value marked [PROPOSED] in the SRS stays proposed.
 */
final class HealthSettings
{
    public const DEFAULTS = [
        // ---- M26.02 backup ----
        // The stand-in backup command (BackupRuns::runCommand). NULL = switched off: nothing runs on this
        // server; the hosting makes the backups and reports them (BackupRuns::record / "hisab:backup-record").
        // When set, a list of program and arguments, for example
        //   ['pg_dump', '--format=custom', '--no-owner', '--file={file}']
        // {file} is replaced by the target file. The database host, port, name and user come from
        // config('database.connections.<connection>') and are passed as PGHOST/PGPORT/PGDATABASE/PGUSER;
        // the password only as the PGPASSWORD environment variable of that one process, never in the
        // command line, a table or a log.
        'backup_command' => null,
        'backup_connection' => 'pgsql',
        // Folder (under storage/app) the stand-in command writes to; the hosting copies it away.
        'backup_dir' => 'backups',
        'backup_timeout_seconds' => 3600,
        // A name only (never an address or key), shown on PG-D23. Where backups may be kept is [BLOCKED-G2] (OI-03).
        'backup_location_label' => 'local-stand-in',
        // Infra values shown read-only on the backup page (BR-M26.02-03; the backup tool reads them, OI-139).
        'infra' => [
            'base_schedule' => '0 2 * * *',
            'wal_archive_timeout_s' => 300,
            'pitr_days' => 14,
            'daily_keep_days' => 35,
            'monthly_keep_months' => 6,
            'immutable_days' => 14,
            'storage_copy' => 'replication',
        ],
        // RPO and RTO targets (BR-M26.02-01) [PROPOSED, DISC-09].
        'rpo_minutes' => 15,
        'rto_minutes' => 240,
        // Rows of backup_runs and restore_tests per page.
        'per_page' => 25,
        // restore_tests.notes and check notes.
        'notes_max' => 2000,
        'check_note_max' => 500,
        // Reason of a sign-off or a destroy mark.
        'reason_min' => 10,
        'reason_max' => 500,

        // ---- M26.03 monitoring ----
        // Header that unlocks the detailed /health/ready answer (FR-M26.03-07). The token itself comes
        // from the environment only (HISAB_HEALTH_TOKEN); with none set the details are never shown.
        'health_token_header' => 'X-Health-Token',
        // The evaluator's heartbeat older than this makes /health/ready unavailable (FR-M26.03-12).
        'evaluator_stale_seconds' => 180,
        // A disk fuller than this makes /health/ready unavailable (the alert rule warns earlier).
        'ready_disk_max_pct' => 98,
        // Disks measured for disk.usage: label => path (labels only on the page).
        'disks' => ['app' => null],
        // Request metrics (api.error_rate, api.latency_p95): kept in the cache per minute, this many minutes.
        'metrics_keep_minutes' => 70,
        // Route names left out of the latency rule (exports, uploads, sync push, AI drafts have their own targets).
        'latency_excluded_routes' => ['*.export', '*.export.*', '*.upload', '*.upload.*', 'sync.*', 'api.sync.*', '*.ai.*', 'health.*'],
        // Upper edges (ms) of the duration buckets used to estimate p95.
        'latency_buckets_ms' => [50, 100, 200, 300, 500, 750, 1000, 1500, 2000, 3000, 5000, 8000, 15000, 30000],
        // A request slower than this writes a "slow request" warning line (route name and time only).
        'slow_request_ms' => 3000,
        // Write one structured line per request (FR-M26.03-01). The middleware is always cheap; this
        // switch only stops the line (the metrics are still counted).
        'request_log' => true,
        // Log channel the request lines and the alert stand-in go to (config/logging.php "monitor"
        // channel, SHARED CHANGES); falls back to the default channel when that channel does not exist.
        'log_channel' => 'monitor',
        // STAND-IN for NTF-30 SMS to the on-call admins and the in-app admin notice: alerts are written to
        // this log channel (config/logging.php "alerts", SHARED CHANGES) until admin notices and admin SMS exist.
        'alert_channel' => 'alerts',
        // The 12 key tables counted every hour for the restore checks (FR-M26.03-08); missing ones are skipped.
        'count_tables' => ['users', 'businesses', 'memberships', 'parties', 'items', 'accounts', 'journal_entries', 'journal_lines', 'vouchers', 'voucher_lines', 'stock_entries', 'audit_logs'],
        // system_alerts rows kept (BR-M26.03-04, retention.system_alerts_days).
        'alerts_keep_days' => 365,
        // Uptime target of PG-D23 (Plan §8) [PROPOSED].
        'uptime_target_pct' => 99.5,
        // Announced maintenance windows: list of ['from' => ISO time, 'to' => ISO time, 'reason' => text] [OI-142].
        'maintenance_windows' => [],
        // Alerts per page.
        'alerts_per_page' => 25,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.system_health.'.$key) ?? data_get(self::DEFAULTS, $key);
    }
}
