<?php

namespace App\Modules\FishSales\Support;

use App\Models\Business;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Heads;
use Illuminate\Support\Collection;

/** M85.04 What can be caught: the cycles that run now, their kinds, and how heavy a fish was at the last sample. Reads only. Added by hand (batch 47). */
final class Water
{
    /** Cycles with fish now, by the name of the pond. @return Collection<string, LivestockBatch> by id, with operation, unit.asset and kinds */
    public static function running(Business $business): Collection
    {
        return Cycles::running($business)->keyBy(fn (LivestockBatch $b) => (string) $b->getKey());
    }

    /**
     * For the form: "বড় পুকুর: রুই (আনুমানিক ২৯৫)", one choice for each kind of
     * each cycle, a mixed lot, and another fish nobody stocked.
     *
     * @param  Collection<string, LivestockBatch>  $batches
     * @return array<string, array{label: string, options: array<string, array{label: string, alive: ?int, avg: ?float}>}> by batch id; a choice is "batch|kind", "batch|mixed" or "batch|other"
     */
    public static function choices(Collection $batches): array
    {
        $heads = Heads::many('livestock_batch_id', $batches->keys()->map(fn ($id) => (string) $id)->all());
        $weights = Cycles::lastWeights($batches->keys()->map(fn ($id) => (string) $id)->all());
        $out = [];

        foreach ($batches as $id => $batch) {
            $now = $heads[(string) $id] ?? null;
            $options = [];

            foreach ($batch->kinds as $kind) {
                $alive = min(max(0, $now?->kinds[(string) $kind->getKey()] ?? 0), max(0, $now?->alive ?? 0));
                $options[$id.'|'.$kind->getKey()] = ['label' => $kind->name, 'alive' => $alive, 'avg' => self::average($batch, (string) $kind->getKey(), $weights[(string) $id] ?? [])];
            }

            if ($batch->kinds->count() !== 1) {
                $options[$id.'|mixed'] = ['label' => (string) __('fish_sales.mixed'), 'alive' => max(0, $now?->alive ?? 0), 'avg' => self::average($batch, null, $weights[(string) $id] ?? [])];
            }

            $options[$id.'|other'] = ['label' => (string) __('fish_sales.other_fish'), 'alive' => null, 'avg' => null];
            $out[(string) $id] = ['label' => self::name($batch), 'options' => $options];
        }

        return $out;
    }

    /** Kilos of one fish at the last sample; null when nobody weighed yet. */
    public static function weight(LivestockBatch $batch, ?string $kindId): ?float
    {
        return self::average($batch, $kindId, Cycles::lastWeights([(string) $batch->getKey()])[(string) $batch->getKey()] ?? []);
    }

    /** "বড় পুকুর". One pond has one cycle at a time, so its name is enough. */
    public static function name(LivestockBatch $batch): string
    {
        return (string) $batch->unit->asset->name;
    }

    /** Of this kind, else of all fish of the pond weighed together. @param array<string, array{kg: float, day: string}> $weights as Cycles::lastWeights() has them */
    private static function average(LivestockBatch $batch, ?string $kindId, array $weights): ?float
    {
        $kg = (float) (($batch->kinds->count() === 1 ? ($weights['any'] ?? null) : ($weights[(string) $kindId] ?? $weights[''] ?? null))['kg'] ?? 0);

        return $kg > 0 ? $kg : null;
    }
}
