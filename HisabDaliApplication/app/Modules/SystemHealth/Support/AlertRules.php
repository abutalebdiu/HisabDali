<?php

namespace App\Modules\SystemHealth\Support;

/**
 * M26.03 alert rules (BR-M26.03-02) and the M26.02 backup rules (NTF-31),
 * in one catalogue. Added by hand.
 *
 * Each rule: group, unit (system_alerts.unit), direction ("high" = higher
 * is worse, "low" = lower is worse), the settings that hold its warning and
 * critical thresholds (MonitorSettings, null = no such level), the least
 * number of events before it may fire (empty data never fires), the
 * allowed range of its thresholds, and whether the alert page offers
 * "ঘটনা খুলুন" (security group, M26.08).
 *
 * The SMS cap rules (sms.*, NTF-09, M22.01) and failed system jobs
 * (jobs.failed, NTF-10) keep their own routes (FR-M26.03-18); the status
 * page only shows their counts.
 */
final class AlertRules
{
    /** @var array<string, array{group: string, unit: string, direction: string, warn: ?string, critical: ?string, min_count: int, range: array{0: float, 1: float}, incident: bool, factor?: int}> */
    public const RULES = [
        'uptime.down' => ['group' => 'availability', 'unit' => 'count', 'direction' => 'high', 'warn' => null, 'critical' => 'uptime_down_count', 'min_count' => 0, 'range' => [1, 10], 'incident' => false],
        'api.error_rate' => ['group' => 'availability', 'unit' => 'pct', 'direction' => 'high', 'warn' => 'api_error_rate_warn', 'critical' => 'api_error_rate_critical', 'min_count' => 100, 'range' => [0.1, 100], 'incident' => false],
        'api.latency_p95' => ['group' => 'speed', 'unit' => 'ms', 'direction' => 'high', 'warn' => 'api_latency_p95_warn', 'critical' => 'api_latency_p95_critical', 'min_count' => 20, 'range' => [100, 60000], 'incident' => false],
        'queue.oldest_age' => ['group' => 'jobs', 'unit' => 's', 'direction' => 'high', 'warn' => 'queue_oldest_age_warn', 'critical' => 'queue_oldest_age_critical', 'min_count' => 0, 'range' => [10, 86400], 'incident' => false],
        'scheduler.heartbeat' => ['group' => 'jobs', 'unit' => 's', 'direction' => 'high', 'warn' => null, 'critical' => 'scheduler_heartbeat_critical', 'min_count' => 0, 'range' => [60, 3600], 'incident' => false],
        'db.connections' => ['group' => 'capacity', 'unit' => 'pct', 'direction' => 'high', 'warn' => 'db_connections_warn', 'critical' => 'db_connections_critical', 'min_count' => 0, 'range' => [10, 100], 'incident' => false],
        'disk.usage' => ['group' => 'capacity', 'unit' => 'pct', 'direction' => 'high', 'warn' => 'disk_usage_warn', 'critical' => 'disk_usage_critical', 'min_count' => 0, 'range' => [10, 100], 'incident' => false],
        'storage.errors' => ['group' => 'capacity', 'unit' => 'pct', 'direction' => 'high', 'warn' => 'storage_errors_warn', 'critical' => 'storage_errors_critical', 'min_count' => 20, 'range' => [0.1, 100], 'incident' => false],
        'cert.expiry' => ['group' => 'security', 'unit' => 'days', 'direction' => 'low', 'warn' => 'cert_expiry_warn', 'critical' => 'cert_expiry_critical', 'min_count' => 0, 'range' => [1, 90], 'incident' => false],
        'clock.offset' => ['group' => 'capacity', 'unit' => 's', 'direction' => 'high', 'warn' => 'clock_offset_warn', 'critical' => 'clock_offset_critical', 'min_count' => 0, 'range' => [0.1, 600], 'incident' => false],
        'sync.problem_rate' => ['group' => 'sync', 'unit' => 'pct', 'direction' => 'high', 'warn' => 'sync_problem_rate_warn', 'critical' => 'sync_problem_rate_critical', 'min_count' => 50, 'range' => [0.1, 100], 'incident' => false],
        'app.crash_free' => ['group' => 'app', 'unit' => 'pct', 'direction' => 'low', 'warn' => 'app_crash_free_warn', 'critical' => 'app_crash_free_critical', 'min_count' => 100, 'range' => [50, 100], 'incident' => false],
        'auth.login_failures' => ['group' => 'security', 'unit' => 'count', 'direction' => 'high', 'warn' => 'auth_login_failures_warn', 'critical' => 'auth_login_failures_critical', 'min_count' => 0, 'range' => [1, 100000], 'incident' => true],
        'security.cross_business' => ['group' => 'security', 'unit' => 'count', 'direction' => 'high', 'warn' => 'security_cross_business_warn', 'critical' => 'security_cross_business_critical', 'min_count' => 0, 'range' => [1, 100000], 'incident' => true],
        'security.export_burst' => ['group' => 'security', 'unit' => 'count', 'direction' => 'high', 'warn' => 'security_export_burst_warn', 'critical' => 'security_export_burst_critical', 'min_count' => 0, 'range' => [1, 100000], 'incident' => true],
        'security.admin_reveal' => ['group' => 'security', 'unit' => 'count', 'direction' => 'high', 'warn' => 'security_admin_reveal_warn', 'critical' => 'security_admin_reveal_critical', 'min_count' => 0, 'range' => [1, 100000], 'incident' => true],
        'ai.error_rate' => ['group' => 'ai', 'unit' => 'pct', 'direction' => 'high', 'warn' => 'ai_error_rate_warn', 'critical' => 'ai_error_rate_critical', 'min_count' => 20, 'range' => [0.1, 100], 'incident' => false],
        'ai.cost_daily' => ['group' => 'cost', 'unit' => 'usd', 'direction' => 'high', 'warn' => 'ai_cost_daily_warn', 'critical' => 'ai_cost_daily_critical', 'min_count' => 0, 'range' => [1, 20], 'incident' => false],
        // M26.02 (NTF-31). Thresholds in minutes, hours or days in the settings; the alert row keeps seconds or days.
        'backup.wal_age' => ['group' => 'backup', 'unit' => 's', 'direction' => 'high', 'warn' => 'backup_wal_warn_minutes', 'critical' => 'backup_wal_critical_minutes', 'min_count' => 0, 'range' => [1, 1440], 'incident' => false, 'factor' => 60],
        'backup.base_age' => ['group' => 'backup', 'unit' => 's', 'direction' => 'high', 'warn' => null, 'critical' => 'backup_base_max_age_hours', 'min_count' => 0, 'range' => [1, 240], 'incident' => false, 'factor' => 3600],
        'backup.restore_test_overdue' => ['group' => 'backup', 'unit' => 'days', 'direction' => 'high', 'warn' => 'backup_restore_test_max_age_days', 'critical' => null, 'min_count' => 0, 'range' => [1, 365], 'incident' => false],
        'backup.drill_overdue' => ['group' => 'backup', 'unit' => 'days', 'direction' => 'high', 'warn' => 'backup_dr_drill_max_age_days', 'critical' => null, 'min_count' => 0, 'range' => [1, 730], 'incident' => false],
        'backup.restore_failed' => ['group' => 'backup', 'unit' => 'count', 'direction' => 'high', 'warn' => null, 'critical' => null, 'min_count' => 0, 'range' => [0, 0], 'incident' => false],
        // Batch 49, the server's own backup: the last run failed; no copy of the files; tonight's copy did not reach the second place. No thresholds of their own.
        'backup.run_failed' => ['group' => 'backup', 'unit' => 'count', 'direction' => 'high', 'warn' => null, 'critical' => null, 'min_count' => 0, 'range' => [0, 0], 'incident' => false],
        'backup.files_late' => ['group' => 'backup', 'unit' => 's', 'direction' => 'high', 'warn' => null, 'critical' => null, 'min_count' => 0, 'range' => [0, 0], 'incident' => false],
        'backup.copy_missing' => ['group' => 'backup', 'unit' => 'count', 'direction' => 'high', 'warn' => null, 'critical' => null, 'min_count' => 0, 'range' => [0, 0], 'incident' => false],
        'backup.restore_slow' => ['group' => 'backup', 'unit' => 's', 'direction' => 'high', 'warn' => 'backup_restore_slow_minutes', 'critical' => null, 'min_count' => 0, 'range' => [10, 1440], 'incident' => false, 'factor' => 60],
    ];

    public const GROUPS = ['availability', 'speed', 'jobs', 'capacity', 'security', 'sync', 'app', 'ai', 'cost', 'backup'];

    public static function exists(string $rule): bool
    {
        return isset(self::RULES[$rule]);
    }

    public static function rule(string $rule): array
    {
        return self::RULES[$rule] ?? ['group' => 'availability', 'unit' => 'count', 'direction' => 'high', 'warn' => null, 'critical' => null, 'min_count' => 0, 'range' => [0, 0], 'incident' => false];
    }

    /** The warning and critical thresholds now, in the alert's unit (seconds for the backup minute and hour settings). @return array{warning: ?float, critical: ?float} */
    public static function thresholds(string $rule): array
    {
        $r = self::rule($rule);
        $factor = (float) ($r['factor'] ?? 1);
        $read = fn (?string $key) => $key === null || MonitorSettings::get($key) === null ? null : (float) MonitorSettings::get($key) * $factor;

        return ['warning' => $read($r['warn']), 'critical' => $read($r['critical'])];
    }

    /**
     * The severity a measured value reaches, or null when it is within the thresholds.
     * "high" rules fire at value >= threshold, "low" rules at value <= threshold.
     *
     * @return array{0: ?string, 1: ?float} severity and the threshold it crossed
     */
    public static function judge(string $rule, float $value): array
    {
        $r = self::rule($rule);
        $t = self::thresholds($rule);
        $crossed = fn (?float $limit) => $limit !== null && ($r['direction'] === 'low' ? $value <= $limit : $value >= $limit);

        if ($crossed($t['critical'])) {
            return ['critical', $t['critical']];
        }

        if ($crossed($t['warning'])) {
            return ['warning', $t['warning']];
        }

        return [null, null];
    }

    /** Title of an alert in the page language (MSG-M26.03-09 to -24, MSG-M26.02-01 to -06, -13). */
    public static function title(string $rule, array $vars = [], ?string $locale = null): string
    {
        $key = 'system_health.alert_titles.'.str_replace('.', '_', $rule);

        return __(trans()->has($key, $locale) ? $key : 'system_health.alert_titles.generic', $vars + ['rule' => $rule], $locale);
    }
}
