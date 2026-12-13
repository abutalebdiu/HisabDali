<?php

namespace App\Modules\SystemHealth\Support;

use App\Modules\SystemHealth\Models\SystemAlert;
use Illuminate\Support\Facades\Cache;

/**
 * M26.03 the status cards of PG-D23 "অবস্থা" and the "system status" box
 * of the admin dashboard (replacing its sample figures; the snippet for the
 * shared DashboardController is in the batch report). Counts, durations
 * and states only (FR-M26.03-15). Added by hand.
 */
final class SystemStatus
{
    /**
     * Cards for the status page.
     *
     * @return array{ready: array, errors_hour: array, alerts: array{critical: int, warning: int}, failed_jobs: ?int, last_eval: ?array}
     */
    public static function page(): array
    {
        return [
            'ready' => HealthCheck::ready(),
            'errors_hour' => RequestMetrics::window(60),
            'alerts' => self::openAlerts(),
            'failed_jobs' => JobRunLog::failedCount(24),
            'last_eval' => Cache::get('monitor:last_eval'),
        ];
    }

    /** @return array{critical: int, warning: int} */
    public static function openAlerts(): array
    {
        try {
            $counts = SystemAlert::query()->open()->selectRaw('severity, count(*) as n')->groupBy('severity')->pluck('n', 'severity');
        } catch (\Throwable) {
            return ['critical' => 0, 'warning' => 0];
        }

        return ['critical' => (int) ($counts['critical'] ?? 0), 'warning' => (int) ($counts['warning'] ?? 0)];
    }

    /**
     * Four rows for the admin dashboard's "সিস্টেমের অবস্থা" box, each with a state
     * ok / warn / down that the dashboard's colours already know.
     * Labels: system_health.dashboard.items.<key>, states: admin.dashboard.health_state.<state>.
     *
     * @return list<array{key: string, state: string}>
     */
    public static function dashboard(): array
    {
        try {
            $ready = HealthCheck::ready();
        } catch (\Throwable) {
            return [['key' => 'database', 'state' => 'down']];
        }

        $c = $ready['checks'];
        $queueAge = $c['queue_oldest_s'] === [] ? 0 : max($c['queue_oldest_s']);
        $queueWarn = (float) MonitorSettings::get('queue_oldest_age_warn');
        $queueCrit = (float) MonitorSettings::get('queue_oldest_age_critical');
        $evaluator = $c['evaluator_heartbeat_s'];
        $baseAge = $c['backup']['last_base_age_h'];
        $alerts = self::openAlerts();

        return [
            ['key' => 'database', 'state' => $c['database']['ok'] && $c['cache']['ok'] ? 'ok' : 'down'],
            ['key' => 'queue', 'state' => $queueAge >= $queueCrit || $evaluator === null || $evaluator > (int) HealthSettings::get('evaluator_stale_seconds') ? 'down' : ($queueAge >= $queueWarn ? 'warn' : 'ok')],
            ['key' => 'backup', 'state' => $baseAge === null || $baseAge >= (float) MonitorSettings::get('backup_base_max_age_hours') ? 'down' : 'ok'],
            ['key' => 'alerts', 'state' => $alerts['critical'] > 0 ? 'down' : ($alerts['warning'] > 0 ? 'warn' : 'ok')],
        ];
    }
}
