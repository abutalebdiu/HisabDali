<?php

namespace App\Modules\PoultryDaily\Support;

use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\StockPick;
use App\Modules\LivestockBooks\Support\Facts;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M57.02 The book of a flock by day, out of its records: age, feed, water,
 * dead, weight, and how many were there. It only reads and compares with the
 * farm's own numbers: no table of what would be normal. Added by hand
 * (batch 35).
 */
final class FlockDays
{
    /**
     * Every day from the first (or $from) until today, the end or $to.
     *
     * @return array<string, array{day: string, age: ?int, there: int, alive: int, feed: ?float, feed_other: array<string, float>, per_bird: ?float, water: ?float, water_bird: ?float, dead: int, lost: int, dead_sum: int, weight: ?float, eggs: ?int, note: ?string, written: bool}> by day; "there" is who was there in the morning with those who came
     */
    public static function of(LivestockBatch $batch, ?string $from = null, ?string $to = null): array
    {
        return self::many(collect([$batch]), $from, $to)[(string) $batch->getKey()];
    }

    /**
     * The same for many flocks in one query.
     *
     * @param  Collection<int, LivestockBatch>  $batches  with operation
     * @return array<string, array<string, array<string, mixed>>> by batch, then by day
     */
    public static function many(Collection $batches, ?string $from = null, ?string $to = null): array
    {
        $today = PoultrySettings::today();
        $rows = $batches->isEmpty() ? collect() : DB::table('livestock_records')->whereIn('livestock_batch_id', $batches->map(fn (LivestockBatch $b) => (string) $b->getKey())->all())->whereNull('cancelled_at')->where('done_on', '<=', $to ?? $today)
            ->whereIn('kind', ['in', 'out', 'count', 'death', 'birth', 'feed', 'drink', 'weight', 'eggs', 'note'])->orderBy('created_at')
            ->get(['livestock_batch_id', 'done_on', 'kind', 'why', 'heads', 'qty', 'unit', 'details'])->groupBy('livestock_batch_id');
        $out = [];

        foreach ($batches as $batch) {
            $mine = ($rows[(string) $batch->getKey()] ?? collect())->groupBy(fn (object $r) => substr((string) $r->done_on, 0, 10));
            $start = $batch->operation->starts_on->toDateString();
            $end = min($to ?? $today, $batch->isRunning() ? $today : ($batch->operation->ends_on?->toDateString() ?? $today));
            $alive = $deadSum = 0;
            $days = [];

            for ($at = CarbonImmutable::parse($start); ($day = $at->toDateString()) <= $end; $at = $at->addDay()) {
                $line = self::day($mine[$day] ?? collect(), $alive, $deadSum);
                [$alive, $deadSum] = [$line['alive'], $line['dead_sum']];
                ($from === null || $day >= $from) && $days[$day] = ['day' => $day, 'age' => Flocks::age($batch, $day)] + $line;
            }

            $out[(string) $batch->getKey()] = $days;
        }

        return $out;
    }

    /**
     * What a day says against the day before: only the farm's own two numbers.
     *
     * @param  array<string, mixed>|null  $day
     * @param  array<string, mixed>|null  $before
     * @return list<array{what: string, now: float, was: float}> feed or water much lower
     */
    public static function drops(?array $day, ?array $before): array
    {
        $out = [];

        foreach (['feed', 'water'] as $what) {
            $now = $day[$what] ?? null;
            $was = $before[$what] ?? null;

            // By bird: after a sale the whole flock eats less, and that is no news.
            if ($now !== null && $was !== null && $day['there'] > 0 && $before['there'] > 0 && $was > 0 && ($now / $day['there']) < ($was / $before['there']) * (1 - (float) PoultrySettings::get('drop_pct') / 100)) {
                $out[] = ['what' => $what, 'now' => $now, 'was' => $was];
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $line "৫২ কেজি", "২ বস্তা" or both; "" when nothing is written */
    public static function feedText(array $line): string
    {
        $parts = $line['feed'] === null ? [] : [StockPick::amount($line['feed'], 'kg')];

        foreach ($line['feed_other'] as $unit => $qty) {
            $parts[] = StockPick::amount($qty, (string) $unit);
        }

        return implode(' + ', $parts);
    }

    /** "১১৮": gram or ml of one bird. */
    public static function small(?float $n): string
    {
        return $n === null ? '' : Display::number((int) round($n));
    }

    // ------------------------------------------------------------------ steps

    /** @param Collection<int, object> $rows @return array<string, mixed> */
    private static function day(Collection $rows, int $before, int $deadSum): array
    {
        $kind = fn (string $k) => $rows->where('kind', $k);
        $there = $before + (int) $rows->whereIn('kind', ['in', 'birth'])->sum('heads');
        $deaths = $kind('death');
        $dead = -(int) $deaths->where('why', '!=', 'lost')->sum('heads');
        $feed = null;
        $other = [];

        foreach ($kind('feed') as $r) {
            if ($r->qty === null) {
                continue;
            }

            // The same units as the profit of the flock (Facts) can add up.
            ($kg = Facts::kilos($r->unit ?? 'kg', $r->qty)) !== null ? $feed = ($feed ?? 0) + $kg : $other[(string) $r->unit] = ($other[(string) $r->unit] ?? 0) + (float) $r->qty;
        }

        $water = $kind('drink')->isEmpty() ? null : round((float) $kind('drink')->sum('qty'), 3);
        $weights = $kind('weight');
        $weighed = $weights->sum(fn (object $r) => self::sample($r));
        $feed = $feed === null ? null : round($feed, 3);

        return [
            'there' => $there, 'alive' => $before + (int) $rows->sum('heads'), 'feed' => $feed, 'feed_other' => $other, 'per_bird' => $feed !== null && $there > 0 ? $feed * 1000 / $there : null, 'water' => $water, 'water_bird' => $water !== null && $there > 0 ? $water * 1000 / $there : null,
            'dead' => $dead, 'lost' => -(int) $deaths->where('why', 'lost')->sum('heads'), 'dead_sum' => $deadSum + $dead,
            // Weighed twice that day: more birds on the scale count more.
            'weight' => $weights->isEmpty() ? null : round($weights->sum(fn (object $r) => (float) $r->qty * self::sample($r)) / $weighed, 3),
            'eggs' => $kind('eggs')->isEmpty() ? null : (int) $kind('eggs')->sum('qty'), 'note' => $kind('note')->map(fn (object $r) => (string) (json_decode((string) $r->details, true)['note'] ?? ''))->filter()->implode('. ') ?: null,
            'written' => $rows->whereIn('kind', ['feed', 'drink', 'death', 'weight', 'eggs', 'note'])->isNotEmpty(),
        ];
    }

    private static function sample(object $row): int
    {
        return max(1, (int) (json_decode((string) $row->details, true)['sample'] ?? 1));
    }
}
