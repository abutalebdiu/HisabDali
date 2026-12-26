<?php

namespace App\Modules\PoultryEggs\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M57.04, M57.05 How many birds of each flock there were on each day: those
 * of the evening before and what came that day. What died or was sold that
 * day still counts for it. One query for all flocks. Reads only.
 *
 *     HeadDays::of(['<batch id>'], '2026-12-01', '2026-12-22')['<batch id>']['2026-12-20']   // 498
 *
 * Added by hand (batch 35).
 */
final class HeadDays
{
    /** @param list<string> $batchIds @return array<string, array<string, int>> batch id => day => birds */
    public static function of(array $batchIds, string $from, string $to): array
    {
        if ($batchIds === [] || $from > $to) {
            return [];
        }

        $rows = DB::table('livestock_records')->whereIn('livestock_batch_id', $batchIds)->whereNull('cancelled_at')->where('heads', '<>', 0)->where('done_on', '<=', $to)
            ->groupBy('livestock_batch_id', 'done_on')->orderBy('done_on')
            ->selectRaw('livestock_batch_id as id, done_on, sum(greatest(heads, 0))::bigint as came, sum(least(heads, 0))::bigint as went')->get()->groupBy('id');
        $out = [];

        foreach ($batchIds as $id) {
            $alive = 0;
            $byDay = [];

            foreach ($rows[$id] ?? [] as $row) {
                $day = substr((string) $row->done_on, 0, 10);

                if ($day < $from) {
                    $alive += (int) $row->came + (int) $row->went;
                } else {
                    $byDay[$day] = $row;
                }
            }

            for ($day = CarbonImmutable::parse($from); ($key = $day->toDateString()) <= $to; $day = $day->addDay()) {
                $row = $byDay[$key] ?? null;
                $out[$id][$key] = max(0, $alive + (int) $row?->came);
                $alive += (int) $row?->came + (int) $row?->went;
            }
        }

        return $out;
    }
}
