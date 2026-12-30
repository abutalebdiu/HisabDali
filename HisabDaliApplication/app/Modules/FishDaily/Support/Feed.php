<?php

namespace App\Modules\FishDaily\Support;

use App\Modules\Items\Models\Item;
use App\Modules\LivestockBooks\Support\Facts;

/** M85.03 Feed as it was typed (kilos or bags, out of the store, bought or only the amount) turned into what a record takes, always with its kilos. Added by hand (batch 47). */
final class Feed
{
    /** Units of the pages for feed. */
    public const UNITS = ['kg', 'bag'];

    /**
     * $r: feed (how much), unit (kg|bag), from (""|"bought"|item id), name,
     * morning (how much of it in the morning), cost_paisa, pay,
     * payment_account_id, party_id.
     *
     * @param  array<string, mixed>  $r
     * @return array<string, mixed> qty, unit, kg, source and the rest as Records::write() takes it
     *
     * @throws FishDailyException item, bag, cost, morning
     */
    public static function data(array $r, ?Item $item, ?float $bag, ?string $storeId): array
    {
        $from = (string) ($r['from'] ?? '');
        $qty = (float) $r['feed'];
        $bags = ($r['unit'] ?? 'kg') === 'bag';
        // A good that is packed in bags knows the kilos of its own bag.
        $size = $item !== null && (float) $item->pack_factor > 0 && $item->packUnit?->key === 'bag' ? Facts::kilos($item->baseUnit?->key, (float) $item->pack_factor) ?? $bag : $bag;

        if ($bags && ! $size) {
            throw new FishDailyException('bag', [], 'bag_kg');
        }
        if ((float) ($r['morning'] ?? 0) > $qty) {
            throw new FishDailyException('morning');
        }

        $kg = round($bags ? $qty * $size : $qty, 3);
        $out = ['name' => filled($r['name'] ?? null) ? trim((string) $r['name']) : null, 'kg' => $kg, 'morning' => filled($r['morning'] ?? null) && (float) $r['morning'] > 0 ? round((float) $r['morning'] * ($bags ? $size : 1), 3) : null];

        if ($from === '') {
            return ['source' => 'none', 'qty' => (string) $kg, 'unit' => 'kg'] + $out;
        }
        if ($from === 'bought') {
            if ((int) ($r['cost_paisa'] ?? 0) < 1) {
                throw new FishDailyException('cost');
            }

            return ['source' => 'bought', 'qty' => (string) $kg, 'unit' => 'kg', 'cost_paisa' => (int) $r['cost_paisa']] + $out + array_intersect_key($r, array_flip(['payment_account_id', 'party_id'])) + (filled($r['pay'] ?? null) ? ['pay' => $r['pay']] : []);
        }

        $item !== null || throw new FishDailyException('item');
        $base = $item->baseUnit?->key;

        // In the unit the store counts in: bags, or a weight.
        if ($base === 'bag') {
            $bags || $size || throw new FishDailyException('bag', [], 'bag_kg');
            $count = $bags ? $qty : $qty / $size;
        } else {
            $one = Facts::kilos($base, 1) ?? throw new FishDailyException('not_by_weight', ['item' => $item->name]);
            $count = $kg / $one;
        }

        return ['source' => 'stock', 'qty' => (string) round($count, 3), 'item_id' => (string) $item->getKey(), 'stock_location_id' => $storeId, 'name' => $item->name] + $out;
    }

    /** Kilos of a record of feed, or null when nobody can tell: bags written on another page count by $bag, the kilos in a bag of this farm. */
    public static function kilos(object $record, ?float $bag = null): ?float
    {
        $details = $record->details;
        $kg = data_get(is_string($details) ? json_decode($details, true) : $details, 'kg');

        return match (true) {
            $kg !== null => (float) $kg,
            $record->qty === null => null,
            $record->unit === 'bag' => $bag === null ? null : (float) $record->qty * $bag,
            default => Facts::kilos($record->unit ?? 'kg', $record->qty),
        };
    }
}
