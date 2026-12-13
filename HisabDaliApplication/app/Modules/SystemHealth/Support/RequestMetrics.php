<?php

namespace App\Modules\SystemHealth\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * M26.03 request counts for api.error_rate and api.latency_p95 (and the
 * error counts on PG-D23), kept in the cache per minute (the SRS keeps them
 * in Redis; the cache store is Redis in production, the database or the
 * array store elsewhere). Per minute: requests, 5xx answers, 4xx answers,
 * slow requests and a histogram of durations (buckets of
 * latency_buckets_ms) for the routes the latency rule counts. No route
 * values, user or business: counts only. Added by hand.
 *
 * Counting is best effort: a cache that fails never fails the request.
 */
final class RequestMetrics
{
    private const PREFIX = 'monitor:req:';

    public static function record(int $status, float $durationMs, ?string $routeName): void
    {
        try {
            $minute = now()->format('YmdHi');
            $ttl = now()->addMinutes((int) HealthSettings::get('metrics_keep_minutes'));

            self::bump($minute, 'n', $ttl);

            if ($status >= 500) {
                self::bump($minute, '5xx', $ttl);
            } elseif ($status >= 400) {
                self::bump($minute, '4xx', $ttl);
            }

            if ($durationMs >= (int) HealthSettings::get('slow_request_ms')) {
                self::bump($minute, 'slow', $ttl);
            }

            if (! self::latencyExcluded($routeName)) {
                self::bump($minute, 'lat_n', $ttl);
                self::bump($minute, 'b'.self::bucket($durationMs), $ttl);
            }
        } catch (\Throwable) {
            // Metrics never break a request.
        }
    }

    /**
     * Totals of the last $minutes whole minutes, the current one included.
     *
     * @return array{requests: int, errors_5xx: int, errors_4xx: int, slow: int, latency_requests: int, p95_ms: ?int, error_rate_pct: ?float}
     */
    public static function window(int $minutes): array
    {
        $buckets = (array) HealthSettings::get('latency_buckets_ms');
        $sum = ['n' => 0, '5xx' => 0, '4xx' => 0, 'slow' => 0, 'lat_n' => 0];
        $hist = array_fill(0, count($buckets) + 1, 0);

        for ($i = 0; $i < $minutes; $i++) {
            $minute = now()->subMinutes($i)->format('YmdHi');

            foreach (array_keys($sum) as $k) {
                $sum[$k] += (int) Cache::get(self::PREFIX.$minute.':'.$k, 0);
            }

            foreach (array_keys($hist) as $b) {
                $hist[$b] += (int) Cache::get(self::PREFIX.$minute.':b'.$b, 0);
            }
        }

        return [
            'requests' => $sum['n'],
            'errors_5xx' => $sum['5xx'],
            'errors_4xx' => $sum['4xx'],
            'slow' => $sum['slow'],
            'latency_requests' => $sum['lat_n'],
            'p95_ms' => self::percentile($hist, $buckets, 0.95),
            'error_rate_pct' => $sum['n'] > 0 ? round($sum['5xx'] * 100 / $sum['n'], 2) : null,
        ];
    }

    /** True when the route is left out of the latency rule (exports, uploads, sync push, AI drafts). */
    public static function latencyExcluded(?string $routeName): bool
    {
        if ($routeName === null || $routeName === '') {
            return false;
        }

        foreach ((array) HealthSettings::get('latency_excluded_routes') as $pattern) {
            if (Str::is($pattern, $routeName)) {
                return true;
            }
        }

        return false;
    }

    /** Index of the bucket a duration falls in (the last index is "above every edge"). */
    public static function bucket(float $durationMs): int
    {
        foreach (array_values((array) HealthSettings::get('latency_buckets_ms')) as $i => $edge) {
            if ($durationMs <= $edge) {
                return $i;
            }
        }

        return count((array) HealthSettings::get('latency_buckets_ms'));
    }

    /**
     * The upper edge of the bucket that holds the p-th request: an upper
     * estimate of the percentile, which is the safe side for an alert.
     */
    public static function percentile(array $hist, array $edges, float $p): ?int
    {
        $total = array_sum($hist);

        if ($total === 0) {
            return null;
        }

        $target = (int) ceil($total * $p);
        $seen = 0;

        foreach ($hist as $i => $count) {
            $seen += $count;
            if ($seen >= $target) {
                return (int) ($edges[$i] ?? (end($edges) * 2));
            }
        }

        return (int) (end($edges) * 2);
    }

    private static function bump(string $minute, string $name, $ttl): void
    {
        $key = self::PREFIX.$minute.':'.$name;

        if (! Cache::add($key, 1, $ttl)) {
            Cache::increment($key);
        }
    }
}
