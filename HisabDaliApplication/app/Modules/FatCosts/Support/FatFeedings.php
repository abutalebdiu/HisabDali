<?php

namespace App\Modules\FatCosts\Support;

use App\Models\Business;
use App\Modules\DairyCosts\Models\DairyFeeding;
use App\Modules\DairyCosts\Support\Feedings;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatWeights\Support\Weights;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * M59.02 Feeding the animals of a fattening farm, through Feedings of M58.04
 * (the only writer): all, one lot, or chosen ones; alike, by the last weight
 * known on that day, or by a share he gives. An animal that was never weighed counts at the average
 * of the others. Added by hand (batch 36).
 */
final class FatFeedings
{
    /**
     * $data as Feedings::write(), with who all|lot|chosen, fat_lot_id, and
     * by_weight instead of shares.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws LivestockException and those of Feedings; ValidationException when by weight and none was weighed
     */
    public static function write(Business $b, array $data, ?string $userId): DairyFeeding
    {
        $lot = $data['who'] === DairyFeeding::LOT;

        if ($lot || ! empty($data['by_weight'])) {
            $day = (string) $data['done_on'];
            $units = ($lot ? FatCattle::ofLot($b, (string) $data['fat_lot_id']) : FatCattle::all($b))->filter(fn (LivestockUnit $u) => FatFarm::there($u) && FatFarm::since($u) <= $day)->values();
            $lot && $data['units'] = $units->map(fn (LivestockUnit $u) => (string) $u->getKey())->all();

            if (! empty($data['by_weight'])) {
                $data['shares'] = self::byWeight($b, $day, $data['who'] === 'chosen' ? $units->whereIn('id', (array) $data['units'])->values() : $units);
            }
        }

        return Feedings::write($b, $data, $userId);
    }

    /** The same again on another day: the animals of the lot then, the last weights then. */
    public static function repeat(Business $b, DairyFeeding $first, string $day, string $formKey, ?string $userId): DairyFeeding
    {
        if ($first->who !== DairyFeeding::LOT && ! $first->by_weight) {
            return Feedings::repeat($b, $first, $day, $formKey, $userId);
        }
        if ($first->who === DairyFeeding::LOT && $first->fat_lot_id === null) {
            throw new LivestockException('unit', [], 'units');
        }

        return self::write($b, [
            'form_key' => $formKey, 'done_on' => $day, 'name' => $first->name, 'source' => $first->source, 'qty' => $first->qty === null ? null : (string) $first->qty, 'unit' => $first->unit, 'item_id' => $first->item_id, 'stock_location_id' => $first->stock_location_id,
            'cost_paisa' => $first->paid_paisa, 'pay' => $first->pay, 'payment_account_id' => $first->payment_account_id, 'party_id' => $first->party_id, 'who' => $first->who, 'fat_lot_id' => $first->fat_lot_id, 'units' => array_keys((array) $first->shares), 'by_weight' => $first->by_weight, 'shares' => $first->alike || $first->by_weight ? [] : (array) $first->shares,
        ], $userId);
    }

    /** @param Collection<int, LivestockUnit> $units @return array<string, int> unit id => grams */
    private static function byWeight(Business $b, string $day, Collection $units): array
    {
        $ids = $units->map(fn (LivestockUnit $u) => (string) $u->getKey())->all();
        $weights = Weights::on($b, $ids, $day);
        $known = array_filter(array_map(fn (string $id) => (int) round(1000 * ($weights[$id] ?? 0)), array_combine($ids, $ids)));

        if ($known === []) {
            throw ValidationException::withMessages(['split' => __('fat_costs.errors.no_weight')]);
        }

        $average = (int) round(array_sum($known) / count($known));

        return array_map(fn (string $id) => $known[$id] ?? $average, array_combine($ids, $ids));
    }
}
