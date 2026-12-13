<?php

namespace App\Modules\SystemHealth\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M26.03 The "monitor.evaluate" job, every minute (workflow "Health and
 * metrics" step 3, FR-M26.03-08, -11, -12). Added by hand. Register in
 * routes/console.php (batch report):
 *
 *     Schedule::call(fn () => \App\Modules\SystemHealth\Support\Evaluator::run())
 *         ->everyMinute()->name('monitor-evaluate')->withoutOverlapping();
 *
 * Each run: beats the evaluator and scheduler heartbeats; measures every
 * rule it has a source for and raises or clears its alert (AlertService);
 * sends the critical repeats; once an hour writes the row counts of the key
 * tables and the highest sync_changes.seq to the log store (used by the
 * restore checks of M26.02). The last value of each rule is kept in the
 * cache for the status page ("no data" where there is no source).
 *
 * Sources built here: api.error_rate and api.latency_p95 (RequestMetrics),
 * queue.oldest_age (database queue), db.connections (PostgreSQL),
 * disk.usage, security.admin_reveal (audit log "admin.user.mobile_revealed"
 * per admin per hour), security.export_burst (data_exports, when that table
 * exists), ai.error_rate (ai_calls, when that table exists).
 * NO SOURCE YET (shown as "no data", never fire): uptime.down (the outside
 * uptime service, FR-INT-12), cert.expiry, clock.offset, storage.errors
 * (object storage), sync.problem_rate (sync, M25), app.crash_free (error
 * tracking), auth.login_failures (sign-in failures are not recorded yet),
 * security.cross_business, ai.cost_daily (USD budget of M36.07).
 * job_runs gets a row only when the run fails.
 */
final class Evaluator
{
    public const NAME = 'monitor.evaluate';

    /** @return array{status: string, measured: int, firing: int} */
    public static function run(): array
    {
        $lock = Cache::lock('monitor:evaluate', 55);

        if (! $lock->get()) {
            return ['status' => 'skipped', 'measured' => 0, 'firing' => 0];
        }

        try {
            Heartbeat::beat('evaluator');
            Heartbeat::beat('scheduler');

            $snapshot = [];
            $firing = 0;

            foreach (self::measure() as $rule => $scopes) {
                foreach ($scopes as $scope => [$value, $context]) {
                    $snapshot[$rule][$scope] = $value;

                    if ($value === null) {
                        // Too little data to judge (edge case "Empty data"): never fires, and an open alert may close.
                        AlertService::clear($rule, $scope);

                        continue;
                    }

                    [$severity, $limit] = AlertRules::judge($rule, (float) $value);
                    if ($severity !== null) {
                        AlertService::raise($rule, $scope, $severity, $value, $limit, AlertRules::rule($rule)['unit'], $context);
                        $firing++;
                    } else {
                        AlertService::clear($rule, $scope);
                    }
                }
            }

            Cache::put('monitor:last_eval', ['at' => now()->getTimestamp(), 'values' => $snapshot], now()->addHour());

            AlertService::sendRepeats();
            self::hourlyCounts();

            return ['status' => 'done', 'measured' => count($snapshot), 'firing' => $firing];
        } catch (\Throwable $e) {
            JobRunLog::write(self::NAME, 'failed', [], $e->getMessage());
            HealthLog::channel((string) HealthSettings::get('log_channel'))->error('monitor.evaluate failed', ['kind' => 'job', 'job' => self::NAME, 'error_class' => $e::class]);

            return ['status' => 'failed', 'measured' => 0, 'firing' => 0];
        } finally {
            $lock->release();
        }
    }

    /**
     * Current value of every rule that has a source, per scope.
     * A null value means "not enough data" (below the rule's minimum count).
     *
     * @return array<string, array<string, array{0: float|int|null, 1: array}>>
     */
    public static function measure(): array
    {
        $out = [];

        $five = RequestMetrics::window(5);
        $out['api.error_rate']['platform'] = [
            $five['requests'] >= AlertRules::rule('api.error_rate')['min_count'] ? $five['error_rate_pct'] : null,
            ['requests' => $five['requests'], 'errors' => $five['errors_5xx']],
        ];

        $ten = RequestMetrics::window(10);
        $out['api.latency_p95']['platform'] = [
            $ten['latency_requests'] >= AlertRules::rule('api.latency_p95')['min_count'] ? $ten['p95_ms'] : null,
            ['requests' => $ten['latency_requests']],
        ];

        foreach (HealthCheck::queueAges() as $queue => $age) {
            $out['queue.oldest_age']['queue:'.$queue] = [$age, ['queue' => (string) $queue]];
        }
        // Queues with nothing waiting clear their open alerts.
        foreach (\App\Modules\SystemHealth\Models\SystemAlert::query()->open()->where('rule_key', 'queue.oldest_age')->pluck('scope_key') as $scope) {
            $out['queue.oldest_age'][$scope] ??= [0, []];
        }

        $connections = self::dbConnections();
        if ($connections !== null) {
            $out['db.connections']['platform'] = [$connections, ['resource' => 'database']];
        }

        foreach (HealthCheck::disks() as $label => $pct) {
            $out['disk.usage']['disk:'.$label] = [$pct, ['resource' => 'disk '.$label]];
        }

        foreach (self::revealsPerAdmin() as $userId => $count) {
            $out['security.admin_reveal']['user:'.$userId] = [$count, []];
        }
        foreach (\App\Modules\SystemHealth\Models\SystemAlert::query()->open()->where('rule_key', 'security.admin_reveal')->pluck('scope_key') as $scope) {
            $out['security.admin_reveal'][$scope] ??= [0, []];
        }

        $exports = self::countSince('data_exports', 'created_at', 60);
        if ($exports !== null) {
            $out['security.export_burst']['platform'] = [$exports, []];
        }

        $ai = self::aiErrorRate();
        if ($ai !== null) {
            $out['ai.error_rate']['platform'] = [$ai['total'] >= AlertRules::rule('ai.error_rate')['min_count'] ? $ai['pct'] : null, ['requests' => $ai['total']]];
        }

        return $out;
    }

    /** Used ÷ allowed database connections in percent (PostgreSQL only). */
    public static function dbConnections(): ?float
    {
        if (DB::getDriverName() !== 'pgsql') {
            return null;
        }

        try {
            $used = (int) DB::scalar('select count(*) from pg_stat_activity');
            $max = (int) DB::scalar('show max_connections');

            return $max > 0 ? round($used * 100 / $max, 1) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Full-number reveals per admin in the last hour (M24.02 audit event). @return array<string, int> */
    public static function revealsPerAdmin(): array
    {
        try {
            return DB::table('audit_logs')->where('event', 'admin.user.mobile_revealed')
                ->where('created_at', '>=', now()->subHour())->whereNotNull('actor_user_id')
                ->groupBy('actor_user_id')->selectRaw('actor_user_id, count(*) as n')->pluck('n', 'actor_user_id')
                ->map(fn ($n) => (int) $n)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Rows of a table in the last $minutes minutes, or null when the table is not there. */
    public static function countSince(string $table, string $column, int $minutes): ?int
    {
        try {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                return null;
            }

            return DB::table($table)->where($column, '>=', now()->subMinutes($minutes))->count();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * ai.error_rate: share of AI calls of the last 15 minutes that failed at the provider
     * (error provider_down, timeout or provider_error). Reads ai_calls (M36.01) when it exists.
     *
     * @return array{total: int, pct: ?float}|null
     */
    public static function aiErrorRate(): ?array
    {
        try {
            if (! Schema::hasTable('ai_calls') || ! Schema::hasColumn('ai_calls', 'error')) {
                return null;
            }

            $since = now()->subMinutes(15);
            $total = DB::table('ai_calls')->where('created_at', '>=', $since)->count();
            $failed = DB::table('ai_calls')->where('created_at', '>=', $since)->whereIn('error', ['provider_down', 'timeout', 'provider_error'])->count();

            return ['total' => $total, 'pct' => $total > 0 ? round($failed * 100 / $total, 2) : null];
        } catch (\Throwable) {
            return null;
        }
    }

    /** Once an hour: row counts of the key tables and the highest sync_changes.seq to the log store. */
    public static function hourlyCounts(bool $force = false): ?array
    {
        $hour = now()->format('YmdH');

        if (! $force && Cache::get('monitor:counts_hour') === $hour) {
            return null;
        }

        $counts = [];
        foreach ((array) HealthSettings::get('count_tables') as $table) {
            try {
                if (Schema::hasTable($table)) {
                    $counts[$table] = DB::table($table)->count();
                }
            } catch (\Throwable) {
                // Skip a table that cannot be read.
            }
        }

        $seq = null;
        try {
            if (Schema::hasTable('sync_changes')) {
                $seq = DB::table('sync_changes')->max('seq');
            }
        } catch (\Throwable) {
            $seq = null;
        }

        Cache::put('monitor:counts_hour', $hour, now()->addHours(2));
        $line = ['kind' => 'metric', 'metric' => 'table_counts', 'hour' => now('Asia/Dhaka')->format('Y-m-d H:00'), 'counts' => $counts, 'max_sync_seq' => $seq];
        HealthLog::channel((string) HealthSettings::get('log_channel'))->info('metric.table_counts', $line);

        return $line;
    }
}
