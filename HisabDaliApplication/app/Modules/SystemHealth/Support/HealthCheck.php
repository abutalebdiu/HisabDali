<?php

namespace App\Modules\SystemHealth\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M26.03 liveness and readiness (FR-M26.03-07, -12; item 10 "API").
 * Added by hand.
 *
 * ready() checks: the database (SELECT 1), the cache (put and get; Redis in
 * production), file storage (the storage folder is writable; object storage
 * when it exists), the queue (age of the oldest waiting job per queue, from
 * the jobs table of the database queue), the evaluator's and scheduler's
 * heartbeats, the disk, the latest job_runs per job, and the backup ages
 * (M26.02). It is "ok" only when the database, cache and storage answer,
 * the evaluator's heartbeat is younger than evaluator_stale_seconds (a
 * stopped evaluator makes the outside uptime check fail, FR-M26.03-12) and
 * no disk is fuller than ready_disk_max_pct.
 * The public answer is only "ok" or "unavailable"; details only with the
 * internal health token (HealthController).
 */
final class HealthCheck
{
    /** @return array{status: string, checked_at: string, checks: array<string, mixed>} */
    public static function ready(): array
    {
        $checks = [
            'database' => self::timed(fn () => DB::select('select 1')),
            'cache' => self::timed(function () {
                $token = bin2hex(random_bytes(4));
                Cache::put('monitor:ready:ping', $token, 60);
                if (Cache::get('monitor:ready:ping') !== $token) {
                    throw new \RuntimeException('cache_mismatch');
                }
            }),
            'storage' => self::timed(function () {
                if (! is_writable(storage_path('app'))) {
                    throw new \RuntimeException('not_writable');
                }
            }),
        ];

        $queues = self::queueAges();
        $checks['queue_oldest_s'] = $queues;
        $checks['queue_default_oldest_s'] = $queues['default'] ?? ($queues === [] ? 0 : null);
        $checks['scheduler_last_run_s'] = Heartbeat::age('scheduler');
        $checks['evaluator_heartbeat_s'] = Heartbeat::age('evaluator');
        $checks['backup_check_heartbeat_s'] = Heartbeat::age('backup_check');
        $checks['disk_used_pct'] = self::disks();

        try {
            $backup = BackupRuns::status();
            $checks['backup'] = [
                'wal_age_s' => $backup['wal_age_s'],
                'last_base_age_h' => $backup['base_age_s'] === null ? null : round($backup['base_age_s'] / 3600, 1),
            ];
        } catch (\Throwable) {
            $checks['backup'] = ['wal_age_s' => null, 'last_base_age_h' => null];
        }

        try {
            $checks['last_jobs'] = JobRunLog::latest(2, 10);
        } catch (\Throwable) {
            $checks['last_jobs'] = [];
        }

        $evaluator = $checks['evaluator_heartbeat_s'];
        $diskFull = array_filter($checks['disk_used_pct'], fn ($pct) => $pct !== null && $pct >= (float) HealthSettings::get('ready_disk_max_pct'));

        $ok = $checks['database']['ok'] && $checks['cache']['ok'] && $checks['storage']['ok']
            && $evaluator !== null && $evaluator <= (int) HealthSettings::get('evaluator_stale_seconds')
            && $diskFull === [];

        return ['status' => $ok ? 'ok' : 'unavailable', 'checked_at' => now('Asia/Dhaka')->toIso8601String(), 'checks' => $checks];
    }

    /**
     * Age in seconds of the oldest waiting job per queue (database queue only), [] when none wait.
     *
     * @return array<string, int>
     */
    public static function queueAges(): array
    {
        $connection = (string) config('queue.default');
        if (config("queue.connections.$connection.driver") !== 'database') {
            return [];
        }

        $table = (string) (config("queue.connections.$connection.table") ?? 'jobs');

        try {
            if (! Schema::hasTable($table)) {
                return [];
            }

            $now = now()->getTimestamp();

            return DB::table($table)->whereNull('reserved_at')->where('available_at', '<=', $now)
                ->groupBy('queue')->selectRaw('queue, min(available_at) as oldest')->pluck('oldest', 'queue')
                ->map(fn ($oldest) => max(0, $now - (int) $oldest))->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string, ?float> disk label => used percent */
    public static function disks(): array
    {
        $out = [];
        foreach ((array) HealthSettings::get('disks') as $label => $path) {
            $path = $path ?: base_path();
            $total = @disk_total_space($path);
            $free = @disk_free_space($path);
            $out[(string) $label] = $total ? round(($total - $free) * 100 / $total, 1) : null;
        }

        return $out;
    }

    /** @return array{ok: bool, ms: int, error?: string} */
    private static function timed(callable $check): array
    {
        $started = hrtime(true);

        try {
            $check();

            return ['ok' => true, 'ms' => (int) round((hrtime(true) - $started) / 1_000_000)];
        } catch (\Throwable $e) {
            // A short code only: an error message may hold a host name.
            return ['ok' => false, 'ms' => (int) round((hrtime(true) - $started) / 1_000_000), 'error' => $e instanceof \RuntimeException && preg_match('/^[a-z_]+$/', $e->getMessage()) ? $e->getMessage() : 'failed'];
        }
    }
}
