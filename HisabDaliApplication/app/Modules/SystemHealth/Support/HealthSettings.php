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
        // The server's own nightly backup (batch 49, Support\Backups): pg_dump and tar, no program of a company.
        // NULL here = that built-in way. A list of program and arguments, for example
        //   ['pg_dump', '--format=custom', '--no-owner', '--file={file}']
        // makes the copy of the database with a command of one's own instead ({file} is replaced); it is then not
        // looked at with pg_restore and keeps no facts for the restore test.
        // The database host, port, name and user come from
        // config('database.connections.<connection>') and are passed as PGHOST/PGPORT/PGDATABASE/PGUSER;
        // the password only as the PGPASSWORD environment variable of that one process, never in the
        // command line, a table or a log.
        'backup_command' => null,
        'backup_connection' => 'pgsql',
        // Folder under storage/app, or a whole path (HISAB_BACKUP_DIR). No web address leads there.
        'backup_dir' => 'backups',
        'backup_timeout_seconds' => 3600,
        // A name only (never an address or key), shown on PG-D23. Where backups may be kept is [BLOCKED-G2] (OI-03).
        'backup_location_label' => 'এই সার্ভার',
        'backup' => [
            // HISAB_BACKUP: true or false; empty = on in production, off on every other machine.
            'on' => null,
            'time' => '01:10',                  // Asia/Dhaka, SRS: between 01:00 and 05:00
            'files' => true,                    // the uploaded files too
            'files_full_days' => 7,             // all files once in so many days, else only what changed since
            'files_keep_days' => 35,
            'skip_paths' => ['private/exports', 'private/tmp', 'private/livewire-tmp'],   // below storage/app: made again when somebody needs them
            'skip_rows_of' => ['cache', 'cache_locks', 'sessions'],   // tables that come back empty: after a restore everybody signs in again
            // Copies kept (BR-M26.02-03): the newest of each day for 35 days, the first of each month for 6 months; weekly 0 = none beside.
            'keep' => ['daily' => 35, 'weekly' => 0, 'monthly' => 6],
            'free_mb' => 1024,                  // so much must stay free on the disk
            'lock_hours' => 6,                  // longest night
            'key' => null,                      // HISAB_BACKUP_KEY
            'old_keys' => null,                 // HISAB_BACKUP_OLD_KEYS, commas between
            'far_disk' => null,                 // HISAB_BACKUP_DISK, a disk of config/filesystems
            'far_dir' => 'hisabdali-backup',
            'pg_dump' => null, 'pg_restore' => null, 'tar' => null,   // whole paths, when they are not found by themselves
            // The restore test: the monthly one is off until HISAB_RESTORE_TEST=true (it makes and drops a database).
            'restore_test' => null,
            'restore_time' => '04:00',
            'sample_files' => 50,
            'sample_businesses' => 20,
            'audit_days' => 7,                  // days of the audit log that are compared row by row
        ],
        // Infra values of a hosting's own backup, shown read-only on the backup page while the built-in one is off (BR-M26.02-03, OI-139).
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
        'count_tables' => ['users', 'businesses', 'memberships', 'parties', 'items', 'accounts', 'ledger_entries', 'ledger_lines', 'vouchers', 'voucher_lines', 'stock_entries', 'audit_logs'],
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
