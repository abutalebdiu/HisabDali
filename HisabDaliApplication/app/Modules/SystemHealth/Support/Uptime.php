<?php

namespace App\Modules\SystemHealth\Support;

use App\Modules\SystemHealth\Models\SystemAlert;
use Carbon\CarbonImmutable;

/**
 * M26.03 monthly uptime (FR-M26.03-14, BR-M26.03-05): up minutes ÷
 * (minutes in the month − announced maintenance minutes), against the
 * 99.5% target. Added by hand.
 *
 * STAND-IN: the outside uptime check is not connected yet (OI-140), so the
 * down minutes are the minutes of "uptime.down" alerts (first seen to
 * resolved, or now) inside the month, outside maintenance windows. With no
 * such alert ever recorded and no outside check, the page says "no data"
 * (MSG-M26.03-21) instead of claiming 100%.
 */
final class Uptime
{
    /**
     * @return array{month: string, minutes: int, maintenance_minutes: int, down_minutes: int, pct: ?float, target: float, has_data: bool}
     */
    public static function month(?string $month = null, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Dhaka');
        $start = $month ? CarbonImmutable::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', 'Asia/Dhaka') : $now->startOfMonth();
        $end = $start->endOfMonth();
        $minutes = (int) round(($end->getTimestamp() + 1 - $start->getTimestamp()) / 60);

        $maintenance = self::maintenanceRanges($start, $end);
        $maintenanceMinutes = array_sum(array_map(fn ($r) => (int) round(($r[1] - $r[0]) / 60), $maintenance));

        $down = 0;
        $alerts = SystemAlert::query()->where('rule_key', 'uptime.down')
            ->where('first_seen_at', '<=', $end->utc())
            ->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>=', $start->utc()))
            ->get(['first_seen_at', 'resolved_at']);

        foreach ($alerts as $alert) {
            $from = max($start->getTimestamp(), $alert->first_seen_at->getTimestamp());
            $to = min($end->getTimestamp() + 1, ($alert->resolved_at ?? $now)->getTimestamp());
            $seconds = max(0, $to - $from);
            foreach ($maintenance as [$mFrom, $mTo]) {
                $seconds -= max(0, min($to, $mTo) - max($from, $mFrom));
            }
            $down += (int) round(max(0, $seconds) / 60);
        }

        $counted = max(1, $minutes - $maintenanceMinutes);
        $hasData = $alerts->isNotEmpty() || SystemAlert::query()->where('rule_key', 'uptime.down')->exists();

        return [
            'month' => $start->format('Y-m'),
            'minutes' => $minutes,
            'maintenance_minutes' => $maintenanceMinutes,
            'down_minutes' => $down,
            'pct' => $hasData ? round(($counted - $down) * 100 / $counted, 2) : null,
            'target' => (float) HealthSettings::get('uptime_target_pct'),
            'has_data' => $hasData,
        ];
    }

    /** Down minutes the target allows in a month of this many counted minutes (0.5% of 44,520 = 222). */
    public static function allowedDownMinutes(int $countedMinutes): int
    {
        return (int) floor($countedMinutes * (100 - (float) HealthSettings::get('uptime_target_pct')) / 100);
    }

    /** @return list<array{0: int, 1: int}> maintenance windows inside the month, as timestamps */
    private static function maintenanceRanges(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $out = [];
        foreach ((array) HealthSettings::get('maintenance_windows') as $window) {
            try {
                $from = max($start->getTimestamp(), CarbonImmutable::parse((string) $window['from'])->getTimestamp());
                $to = min($end->getTimestamp() + 1, CarbonImmutable::parse((string) $window['to'])->getTimestamp());
            } catch (\Throwable) {
                continue;
            }
            if ($to > $from) {
                $out[] = [$from, $to];
            }
        }

        return $out;
    }
}
