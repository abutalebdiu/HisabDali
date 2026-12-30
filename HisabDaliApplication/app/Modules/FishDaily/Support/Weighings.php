<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Business;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M85.03 Sample weights: so many fish weighed together so many kilos, and what they grew since the last time. Only what was weighed, no table of what would be normal. Added by hand (batch 47). */
final class Weighings
{
    /**
     * $data: form_key, done_on, batch (id), kind_id, pieces, kilos.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FishDailyException cycle, and those of Records
     */
    public static function write(Business $business, array $data, string $userId): LivestockRecord
    {
        $batch = Ponds::running($business)->firstWhere('id', $data['batch']) ?? throw new FishDailyException('cycle', [], 'batch');

        return Records::write($batch->unit, $batch, 'weight', ['form_key' => $data['form_key'], 'done_on' => $data['done_on'], 'kind_id' => $data['kind_id'] ?? null, 'sample' => (int) $data['pieces'], 'qty' => self::average((int) $data['pieces'], (float) $data['kilos'])], $userId);
    }

    /** Kilos of one, to a thousandth of a gram. */
    public static function average(int $pieces, float $kilos): string
    {
        return number_format($kilos / max(1, $pieces), 6, '.', '');
    }

    /**
     * By cycle and kind of fish, the oldest first; several of a day count by how many were weighed.
     *
     * @param  Collection<int, LivestockBatch>  $batches
     * @return array<string, list<array{kind: string, points: list<array{day: string, kg: float}>, last: array{day: string, kg: float}, growth: ?array{grams: float, days: int, since: string}}>>
     */
    public static function of(Collection $batches): array
    {
        $rows = $batches->isEmpty() ? collect() : DB::table('livestock_records as r')->leftJoin('livestock_batch_kinds as k', 'k.id', '=', 'r.livestock_batch_kind_id')->whereIn('r.livestock_batch_id', $batches->map(fn (LivestockBatch $b) => (string) $b->getKey()))->whereNull('r.cancelled_at')->where('r.kind', 'weight')
            ->groupBy('r.livestock_batch_id', 'k.name', 'k.sort', 'r.done_on')->orderBy('k.sort')->orderBy('k.name')->orderBy('r.done_on')->selectRaw("r.livestock_batch_id as batch, coalesce(k.name, '') as kind, r.done_on, sum(r.qty * coalesce((r.details->>'sample')::numeric, 1)) / sum(coalesce((r.details->>'sample')::numeric, 1)) as kg")->get();
        $out = [];

        foreach ($rows->groupBy('batch') as $id => $mine) {
            foreach ($mine->groupBy('kind') as $kind => $list) {
                $points = $list->map(fn (object $r) => ['day' => substr((string) $r->done_on, 0, 10), 'kg' => (float) $r->kg])->values()->all();
                $last = end($points);
                $before = count($points) > 1 ? $points[count($points) - 2] : null;
                $days = $before === null ? 0 : (int) CarbonImmutable::parse($before['day'])->diffInDays(CarbonImmutable::parse($last['day']));
                $out[(string) $id][] = ['kind' => (string) $kind, 'points' => array_slice($points, -(int) LivestockSettings::get('line_points')), 'last' => $last, 'growth' => $before === null ? null : ['grams' => ($last['kg'] - $before['kg']) * 1000 / $days, 'days' => $days, 'since' => $before['day']]];
            }
        }

        return $out;
    }

    /** What may lie in the water, in kilos; null when nothing was weighed. */
    public static function inWater(LivestockBatch $batch): ?float
    {
        return class_exists(Cycles::class) ? Cycles::inWater($batch) : null;
    }

    /** "৮৫০ গ্রাম", "১.২ কেজি", "০.৫ গ্রাম". */
    public static function text(?float $kg): string
    {
        return match (true) {
            $kg === null => '',
            $kg >= 1 => (string) __('livestock.now.kg', ['n' => Display::quantity(round($kg, 3))]),
            default => (string) __('fish_daily.grams', ['n' => Display::quantity(round($kg * 1000, $kg < 0.01 ? 2 : ($kg < 0.1 ? 1 : 0)))]),
        };
    }
}
