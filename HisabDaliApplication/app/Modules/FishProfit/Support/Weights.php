<?php

namespace App\Modules\FishProfit\Support;

use App\Modules\FishCycles\Models\FishMove;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishDaily\Support\Feed;
use App\Modules\Livestock\Models\LivestockBatch;
use Illuminate\Support\Collection;

/**
 * M85.06 Kilos of one cycle out of its records: fed, stocked, moved, caught
 * without a weight. Nothing is guessed but what can be counted from a sample
 * (pieces × weight), and that is said. Reads only. Added by hand (batch 48).
 */
final class Weights
{
    /** Why fish leave as a catch. */
    private const CAUGHT = ['sold', 'home', 'given'];

    /**
     * @param  Collection<int, object>  $rows  records of the cycle
     * @return array{kg: float, unknown: int} unknown: entries of feed whose kilos nobody can tell
     */
    public static function fed(Collection $rows, ?float $bag): array
    {
        $kilos = $rows->where('kind', 'feed')->map(fn (object $r) => Feed::kilos($r, $bag));

        return ['kg' => round((float) $kilos->sum(), 3), 'unknown' => $kilos->filter(fn (?float $kg) => $kg === null)->count()];
    }

    /**
     * What came into the pond other than from another pond: kilos typed, pieces by "so many in a kilo", or a weighing of the same day.
     *
     * @param  Collection<int, object>  $rows
     * @param  array<string, object>  $stocked  rows of fish_stocking_rows by record
     * @return array{kg: float, heads: int, fry_unknown: int, big_unknown: int} pieces without a weight: fry that came (light), and fish that were in the pond already (may be heavy)
     */
    public static function stocked(LivestockBatch $batch, Collection $rows, array $stocked): array
    {
        $out = ['kg' => 0.0, 'heads' => 0, 'fry_unknown' => 0, 'big_unknown' => 0];

        foreach ($rows->where('kind', 'in')->where('why', '<>', 'moved') as $r) {
            $row = $stocked[(string) $r->id] ?? null;
            $perKg = (float) ($row->per_kg ?? 0);
            $one = $perKg > 0 ? 1 / $perKg : (self::samples($rows, $r->day, $r->day)[self::kind($batch, $r->livestock_batch_kind_id)] ?? null);
            $kg = (float) $r->qty > 0 ? (float) $r->qty : ($one === null ? null : $r->heads * $one);
            $out['heads'] += (int) $r->heads;
            $kg !== null ? $out['kg'] += $kg : $out[($row->origin ?? $r->why) === 'had' ? 'big_unknown' : 'fry_unknown'] += (int) $r->heads;
        }

        return ['kg' => round($out['kg'], 3)] + $out;
    }

    /** Catches of which nobody wrote the kilos. @param Collection<int, object> $rows */
    public static function caughtWithout(Collection $rows): int
    {
        return $rows->where('kind', 'out')->whereIn('why', self::CAUGHT)->filter(fn (object $r) => (float) $r->qty <= 0)->count();
    }

    /** Eaten at home or given: kilos without money. @param Collection<int, object> $rows */
    public static function own(Collection $rows): float
    {
        return round((float) $rows->where('kind', 'out')->whereIn('why', ['home', 'given'])->sum(fn (object $r) => (float) $r->qty), 3);
    }

    /**
     * Kilos of a move: typed, else pieces × the last sample of the pond they left.
     *
     * @param  Collection<int, object>  $rows  of the giving cycle
     * @return array{kg: ?float, typed: bool} kg null: nobody knows
     */
    public static function moved(LivestockBatch $from, FishMove $move, Collection $rows): array
    {
        $samples = self::samples($rows, null, $move->done_on->toDateString());
        $kinds = $rows->pluck('livestock_batch_kind_id', 'id');
        $kg = 0.0;
        $typed = true;

        foreach ($move->rows as $r) {
            $one = $samples[self::kind($from, $kinds[(string) $r->out_record_id] ?? null)] ?? $samples[''] ?? null;

            if ($r->kg !== null) {
                $kg += $r->kg;
            } elseif ($one !== null) {
                $kg += $r->heads * $one;
                $typed = false;
            } else {
                return ['kg' => null, 'typed' => false];
            }
        }

        return ['kg' => round($kg, 3), 'typed' => $typed];
    }

    /**
     * The part of all fish of the giving cycle that goes with a move, as two
     * whole numbers: grams when the moved ones, the rest and what was caught
     * before were all weighed, else pieces. Fish caught before keep their part.
     *
     * @param  Collection<int, object>  $rows  of the giving cycle
     * @param  list<FishMove>  $later  moves of the same day out of the same cycle that come after this one
     * @param  array{kg: ?float, typed: bool}  $kilos  moved()
     * @return array{0: int, 1: int, 2: string} part, whole, "kg" or "heads"
     */
    public static function share(LivestockBatch $from, FishMove $move, Collection $rows, array $later, array $kilos): array
    {
        $day = $move->done_on->toDateString();
        $until = $rows->filter(fn (object $r) => $r->day <= $day);
        $caught = $until->where('kind', 'out')->whereIn('why', self::CAUGHT);
        $alive = $until->groupBy(fn (object $r) => (string) $r->livestock_batch_kind_id)->map(fn (Collection $g) => (int) $g->sum('heads'))->all();
        $mine = (int) $move->rows->sum('heads');
        $laterHeads = (int) collect($later)->sum(fn (FishMove $m) => $m->rows->sum('heads'));

        if ($kilos['typed'] && $kilos['kg'] > 0 && $later === [] && ! $caught->contains(fn (object $r) => (float) $r->qty <= 0)) {
            $samples = self::samples($rows, null, $day);
            $water = Cycles::water($from, $alive, array_map(fn (float $kg) => ['kg' => $kg, 'day' => $day], $samples));

            if (! in_array(null, $water, true)) {
                $part = (int) round($kilos['kg'] * 1000);

                return [$part, $part + (int) round((array_sum($water) + (float) $caught->sum('qty')) * 1000), 'kg'];
            }
        }

        return [$mine, $mine + max(0, array_sum($alive)) + $laterHeads + abs((int) $caught->sum('heads')), 'heads'];
    }

    // ------------------------------------------------------------------ steps

    /**
     * The last average weights between two days, the way Cycles::lastWeights() counts them.
     *
     * @param  Collection<int, object>  $rows
     * @return array<string, float> by id of the kind, "" weighed together, "any" the last one
     */
    private static function samples(Collection $rows, ?string $from, string $to): array
    {
        $out = [];

        foreach ($rows->where('kind', 'weight')->filter(fn (object $r) => (float) $r->qty > 0 && $r->day <= $to && ($from === null || $r->day >= $from))->groupBy(fn (object $r) => $r->day.'|'.$r->livestock_batch_kind_id)->sortKeys() as $key => $group) {
            $many = fn (object $r) => max(1.0, (float) (json_decode((string) $r->details, true)['sample'] ?? 1));
            $out[explode('|', (string) $key)[1]] = $out['any'] = $group->sum(fn (object $r) => (float) $r->qty * $many($r)) / $group->sum($many);
        }

        return $out;
    }

    /** The key a weight of this kind stands under: with one kind in the pond any weighing is of it. */
    private static function kind(LivestockBatch $batch, mixed $kindId): string
    {
        return $batch->kinds->count() <= 1 ? 'any' : (string) $kindId;
    }
}
