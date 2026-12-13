<?php

namespace App\Modules\SystemHealth\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reads and writes job_runs (Operations module's table, the platform job
 * log) only when it exists, so this module works before and without it.
 * Frequent jobs write a row only when they fail or find a problem
 * (FR-M26.03-11). Added by hand.
 */
final class JobRunLog
{
    private static ?bool $ready = null;

    public static function ready(): bool
    {
        try {
            return self::$ready ??= Schema::hasTable('job_runs');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function flush(): void
    {
        self::$ready = null;
    }

    /** One finished row: status "done" (with the problems found) or "failed". */
    public static function write(string $job, string $status, array $counts = [], ?string $error = null): void
    {
        if (! self::ready()) {
            return;
        }

        $now = now();
        DB::table('job_runs')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'job' => mb_substr($job, 0, 60),
            'run_for' => $now->copy()->setTimezone('Asia/Dhaka')->toDateString(),
            'status' => $status,
            'counts' => json_encode($counts),
            'error' => $error === null ? null : mb_substr(LogContext::scrub($error), 0, 2000),
            'started_at' => $now,
            'finished_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * The latest run of each job in the last $days days (status page).
     *
     * @return list<array{job: string, status: string, finished_at: ?string, started_at: string}>
     */
    public static function latest(int $days = 7, int $limit = 20): array
    {
        if (! self::ready()) {
            return [];
        }

        $rows = DB::table('job_runs')
            ->where('started_at', '>=', now()->subDays($days))
            ->orderByDesc('started_at')
            ->limit(500)
            ->get(['job', 'status', 'started_at', 'finished_at']);

        $out = [];
        foreach ($rows as $row) {
            if (! isset($out[$row->job])) {
                $out[$row->job] = ['job' => (string) $row->job, 'status' => (string) $row->status, 'started_at' => (string) $row->started_at, 'finished_at' => $row->finished_at === null ? null : (string) $row->finished_at];
            }
        }

        return array_slice(array_values($out), 0, $limit);
    }

    /** Failed runs in the last $hours hours (jobs.failed stays NTF-10, FR-M26.03-18; shown as a count). */
    public static function failedCount(int $hours = 24): ?int
    {
        if (! self::ready()) {
            return null;
        }

        return DB::table('job_runs')->where('status', 'failed')->where('started_at', '>=', now()->subHours($hours))->count();
    }
}
