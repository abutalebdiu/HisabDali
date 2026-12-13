<?php

namespace App\Modules\SystemHealth\Support;

use App\Models\Setting;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M26.03 and M26.02 settings the admin changes (platform_settings
 * monitor.* and backup.* of the SRS data dictionary; PG-D03 groups
 * "Monitoring" and "Backup alerts"). Kept as the settings row
 * "monitor.settings" (App\Models\Setting), like FeeSettings. With no row
 * the values of THRESHOLDS apply, which config('hisabdali.system_health
 * .thresholds.<key>') may override (block reported to the lead).
 * Added by hand. Every value is [PROPOSED] in the SRS.
 */
final class MonitorSettings
{
    public const KEY = 'monitor.settings';

    /** Setting key => default. Keys follow the SRS names without the "monitor." / "backup." prefix dot. */
    public const THRESHOLDS = [
        'uptime_down_count' => 3,
        'api_error_rate_warn' => 2,
        'api_error_rate_critical' => 10,
        // 1,000 ms once NFR-PERF-11 is approved (NFR-PERF-14).
        'api_latency_p95_warn' => 1500,
        'api_latency_p95_critical' => 5000,
        'queue_oldest_age_warn' => 300,
        'queue_oldest_age_critical' => 900,
        'scheduler_heartbeat_critical' => 300,
        'db_connections_warn' => 80,
        'db_connections_critical' => 95,
        'disk_usage_warn' => 80,
        'disk_usage_critical' => 90,
        'storage_errors_warn' => 1,
        'storage_errors_critical' => 10,
        'cert_expiry_warn' => 14,
        'cert_expiry_critical' => 3,
        'clock_offset_warn' => 1,
        'clock_offset_critical' => 10,
        'sync_problem_rate_warn' => 5,
        'sync_problem_rate_critical' => 20,
        'app_crash_free_warn' => 99,
        'app_crash_free_critical' => 97,
        'auth_login_failures_warn' => 50,
        'auth_login_failures_critical' => 200,
        'security_cross_business_warn' => 20,
        'security_cross_business_critical' => 100,
        'security_export_burst_warn' => 10,
        'security_export_burst_critical' => 30,
        'security_admin_reveal_warn' => 10,
        'security_admin_reveal_critical' => 30,
        'ai_error_rate_warn' => 10,
        'ai_error_rate_critical' => 50,
        'ai_cost_daily_warn' => 2,
        'ai_cost_daily_critical' => 4,
        // backup.* (M26.02).
        'backup_wal_warn_minutes' => 10,
        'backup_wal_critical_minutes' => 15,
        'backup_base_max_age_hours' => 26,
        'backup_restore_test_max_age_days' => 35,
        'backup_dr_drill_max_age_days' => 100,
        'backup_restore_slow_minutes' => 120,
        // Routing and housekeeping.
        'critical_repeat_minutes' => 30,
        'sms_max_per_hour' => 6,
        'auto_resolve_minutes' => 10,
        'silence_max_hours' => 24,
        'stale_device_days' => 3,
    ];

    /** Ranges of the non-rule settings (FR-M24.01-10 registry ranges). */
    public const RANGES = [
        'critical_repeat_minutes' => [10, 120],
        'sms_max_per_hour' => [1, 20],
        'auto_resolve_minutes' => [5, 60],
        'silence_max_hours' => [1, 24],
        'stale_device_days' => [1, 30],
    ];

    private static ?array $current = null;

    /** @return array<string, float|int|list<string>> */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::THRESHOLDS as $key => $default) {
            $out[$key] = config('hisabdali.system_health.thresholds.'.$key) ?? $default;
        }
        $out['oncall_admin_ids'] = (array) (config('hisabdali.system_health.oncall_admin_ids') ?? []);

        return $out;
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$current !== null) {
            return self::$current;
        }

        $saved = [];
        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No settings table yet: the defaults.
        }

        return self::$current = self::merge($saved);
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    /** @return list<string> user ids of the on-call admins (monitor.oncall_admin_ids, 1 to 4 before the pilot, OI-141). */
    public static function oncall(): array
    {
        return array_values(array_map('strval', (array) self::get('oncall_admin_ids')));
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : self::merge($values);
    }

    public static function flush(): void
    {
        self::$current = null;
    }

    /** Range of a setting: a rule threshold takes its rule's range. @return array{0: float, 1: float} */
    public static function range(string $key): array
    {
        if (isset(self::RANGES[$key])) {
            return self::RANGES[$key];
        }

        foreach (AlertRules::RULES as $rule) {
            if ($rule['warn'] === $key || $rule['critical'] === $key) {
                return $rule['range'];
            }
        }

        return [0, 0];
    }

    /** Stores the admin's values with an audit event per save (admin.setting.updated, old and new values). */
    public static function save(array $values, string $reason, ?User $admin = null): void
    {
        DB::transaction(function () use ($values, $reason) {
            $old = self::all();
            $new = self::merge($values + $old);

            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;

            $changes = self::changes($old, $new);
            Audit::record('admin.setting.updated', $setting,
                summary: __('system_health.settings.audit', ['count' => Display::number((string) count($changes))], 'bn'),
                changes: $changes,
                meta: ['reason' => $reason, 'group' => 'monitor'],
                business: false);
        });
    }

    /** @return array<string, array{0: mixed, 1: mixed}> */
    public static function changes(array $old, array $new): array
    {
        $changes = [];
        foreach ($new as $key => $value) {
            $before = $old[$key] ?? null;
            if (is_array($value)) {
                $a = array_values((array) $before);
                $b = array_values($value);
                sort($a);
                sort($b);
                if ($a !== $b) {
                    $changes[$key] = [implode(', ', $a), implode(', ', $b)];
                }
            } elseif ((string) $before !== (string) $value) {
                $changes[$key] = [$before, $value];
            }
        }

        return $changes;
    }

    /** Saved values over the defaults; unknown keys dropped; numbers as numbers. */
    /** A threshold for a form box: 1500.0 → "1500", 0.5 → "0.5". */
    public static function number(float|int $value): string
    {
        $text = rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');

        return $text === '' || $text === '-0' ? '0' : $text;
    }

    private static function merge(array $saved): array
    {
        $defaults = self::defaults();
        $out = array_replace($defaults, array_intersect_key($saved, $defaults));

        foreach (self::THRESHOLDS as $key => $default) {
            $v = $out[$key];
            $out[$key] = $v === null || $v === '' ? null : (is_int($default) && (float) $v === floor((float) $v) ? (int) $v : (float) $v);
        }
        $out['oncall_admin_ids'] = array_values(array_unique(array_map('strval', (array) $out['oncall_admin_ids'])));

        return $out;
    }
}
