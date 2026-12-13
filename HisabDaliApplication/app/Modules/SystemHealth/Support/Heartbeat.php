<?php

namespace App\Modules\SystemHealth\Support;

use Illuminate\Support\Facades\Cache;

/**
 * M26.03 heartbeats of the frequent jobs (FR-M26.03-11): the time each one
 * last ran, kept in the cache (Redis in production), not in job_runs.
 * /health/ready is unavailable when the evaluator's heartbeat is older than
 * evaluator_stale_seconds (FR-M26.03-12). Added by hand.
 *
 * "scheduler" is beaten by the evaluator too: the evaluator is itself a
 * scheduled job that runs every minute, so its run proves the scheduler
 * runs. A separate beat from a schedule hook can replace it later.
 */
final class Heartbeat
{
    public const NAMES = ['evaluator', 'scheduler', 'backup_check'];

    public static function beat(string $name): void
    {
        try {
            Cache::put('monitor:beat:'.$name, now()->getTimestamp(), now()->addDay());
        } catch (\Throwable) {
            // A cache that fails shows up in /health/ready itself.
        }
    }

    /** Seconds since the job last ran, or null when it never ran (or the cache lost it). */
    public static function age(string $name): ?int
    {
        try {
            $at = Cache::get('monitor:beat:'.$name);
        } catch (\Throwable) {
            return null;
        }

        return $at === null ? null : max(0, now()->getTimestamp() - (int) $at);
    }
}
