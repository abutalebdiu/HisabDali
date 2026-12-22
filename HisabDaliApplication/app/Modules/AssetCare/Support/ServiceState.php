<?php

namespace App\Modules\AssetCare\Support;

use App\Modules\AssetCare\Models\AssetService;
use Carbon\CarbonImmutable;

/**
 * M33.03 How near a service is, by its day and by its km or hours: whatever
 * comes first. Only reads and counts. Added by hand (batch 21).
 */
final class ServiceState
{
    public const LATE = 'late';

    public const TODAY = 'today';

    public const SOON = 'soon';

    public const FINE = 'fine';

    public const STOPPED = 'stopped';

    private const RANK = [self::LATE => 0, self::TODAY => 1, self::SOON => 2, self::FINE => 3, self::STOPPED => 4];

    /**
     * @param  array<string, array{on: string, value: float, carried: float, total: float, a_day: ?float}>  $meters  of the asset, by kind
     * @return array{state: string, days: ?int, run_left: ?float, run_state: ?string, next_value: ?float, about_on: ?string, no_reading: bool, sort: string}
     *   days: to the day (minus = gone by); next_value: what the meter shows when it is due; about_on: the day that is reached at the usual speed
     */
    public static function of(AssetService $service, array $meters, ?string $today = null): array
    {
        $today ??= AssetCareSettings::today();
        $meter = $service->run_kind !== null ? ($meters[$service->run_kind] ?? null) : null;
        $out = ['state' => self::FINE, 'days' => null, 'run_left' => null, 'run_state' => null, 'next_value' => null, 'about_on' => null, 'no_reading' => $service->every_run !== null && $meter === null, 'sort' => '9999-12-31'];

        if ($service->next_on !== null) {
            $next = $service->next_on->toDateString();
            $out['days'] = (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($next), false);
            $out['sort'] = $next;
            $out['state'] = match (true) {
                $out['days'] < 0 => self::LATE,
                $out['days'] === 0 => self::TODAY,
                $out['days'] <= (int) $service->remind_days => self::SOON,
                default => self::FINE,
            };
        }

        if ($service->next_total !== null) {
            $out['next_value'] = max(0.0, round($service->next_total - ($meter['carried'] ?? 0), 1));

            if ($meter !== null) {
                $left = round($service->next_total - $meter['total'], 1);
                $out['run_left'] = $left;
                $out['run_state'] = match (true) {
                    $left <= 0 => self::LATE,
                    $left <= (float) ($service->remind_run ?? 0) => self::SOON,
                    default => self::FINE,
                };

                if ($left > 0 && $meter['a_day'] !== null) {
                    // Far away days are no news (a tractor in the shed).
                    $days = (int) ceil(min($left / $meter['a_day'], 3650));
                    $out['about_on'] = CarbonImmutable::parse($meter['on'])->addDays($days)->toDateString();
                    $out['sort'] = min($out['sort'], $out['about_on']);
                }
                if ($left <= 0) {
                    $out['sort'] = min($out['sort'], $meter['on']);
                }
                if (self::RANK[$out['run_state']] < self::RANK[$out['state']]) {
                    $out['state'] = $out['run_state'];
                }
            }
        }

        if (! $service->isActive()) {
            $out['state'] = self::STOPPED;
        }

        return $out;
    }

    /** Most urgent first. */
    public static function compare(array $a, array $b): int
    {
        return [self::RANK[$a['state']], $a['sort']] <=> [self::RANK[$b['state']], $b['sort']];
    }

    /** Is it time (late, today, or the km are there)? */
    public static function isDue(string $state): bool
    {
        return in_array($state, [self::LATE, self::TODAY], true);
    }
}
