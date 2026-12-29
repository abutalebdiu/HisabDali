<?php

namespace App\Modules\BakerWages\Support;

use App\Models\Business;
use App\Modules\BakerWages\Models\BakerWageLine;
use App\Modules\BakerWages\Models\BakerWageRate;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;

/**
 * M67.05 What the shop pays a maker: the only writer of baker_wage_rates. By
 * quantity, by batch or by day he worked, for one good or for all. One rate
 * counts for a batch: a maker's own before the common one, one for the good
 * before one for all goods, the newest that has begun. ৳0 ends a rate from
 * that day. A rate that was reckoned with is not changed any more: a new one
 * from a new day takes its place. No sum goes into the change log. Added by
 * hand (batch 40).
 */
final class Rates
{
    /** @return Collection<int, BakerWageRate> by good and maker, the newest first */
    public static function of(Business $business): Collection
    {
        return BakerWageRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['item.baseUnit', 'party:id,name'])->get()
            ->sort(fn ($a, $b) => [$a->item !== null, (string) $a->item?->name, (string) $a->party?->name, $b->starts_on->toDateString()] <=> [$b->item !== null, (string) $b->item?->name, (string) $b->party?->name, $a->starts_on->toDateString()])->values();
    }

    /** All rates ready to be asked. @return array<string, list<BakerWageRate>> newest first */
    public static function table(Business $business): array
    {
        $out = [];

        foreach (BakerWageRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderByDesc('starts_on')->get() as $r) {
            $out[$r->item_id.'|'.$r->party_id][] = $r;
        }

        return $out;
    }

    /** @param array<string, list<BakerWageRate>> $table */
    public static function find(array $table, string $itemId, ?string $partyId, string $day): ?BakerWageRate
    {
        foreach (array_unique([$itemId.'|'.$partyId, '|'.$partyId, $itemId.'|', '|']) as $key) {
            foreach ($table[$key] ?? [] as $rate) {
                if ($rate->starts_on->toDateString() <= $day) {
                    if ($rate->rate_paisa > 0) {
                        return $rate;
                    }

                    break; // ended: the next one that is less particular
                }
            }
        }

        return null;
    }

    /**
     * What one maker earns with his part of a batch; paid by the day a batch is worth nothing by itself.
     *
     * @param  int  $upTo  shares of those before him and his own, so that the parts of a batch at one rate add up to the paisa
     */
    public static function worth(BakerWageRate $rate, string $qty, int $share, int $upTo, int $shares): int
    {
        $whole = match ($rate->basis) {
            BakerWageRate::QTY => Num::mulDiv($rate->rate_paisa, Num::parse($qty, Num::QTY), Num::parse((string) $rate->per_qty, Num::QTY)),
            BakerWageRate::BATCH => $rate->rate_paisa,
            default => 0,
        };

        return Num::mulDiv($whole, $upTo, $shares) - Num::mulDiv($whole, $upTo - $share, $shares);
    }

    /**
     * @param  array{item_id: ?string, party_id: ?string, basis: string, per_qty: ?string, rate_paisa: int, starts_on: string, note: ?string}  $data
     *
     * @throws WageException good, person, per_qty, day_all, rate_there, rate_used
     */
    public static function save(Business $business, ?BakerWageRate $rate, array $data, string $userId): BakerWageRate
    {
        return WageBook::locked($business, function () use ($business, $rate, $data, $userId) {
            $row = $rate === null ? new BakerWageRate : BakerWageRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($rate->getKey());
            $row->exists && self::mustBeFree($row);
            $qty = $data['basis'] === BakerWageRate::QTY;
            $facts = ['item_id' => $data['item_id'] ?: null, 'party_id' => $data['party_id'] ?: null, 'starts_on' => $data['starts_on']];
            $facts['item_id'] === null || Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($facts['item_id'])->exists() || throw new WageException('good', [], 'item_id');
            // One of the staff, or who stood there before: without HR no new person gets a rate (the owner's rule of 29 Dec 2026).
            $facts['party_id'] === null || ($row->exists && (string) $row->party_id === strtolower($facts['party_id'])) || Makers::pick($business, $facts['party_id'], 'party_id');
            $qty && Num::parse((string) ($data['per_qty'] ?? ''), Num::QTY) <= 0 && throw new WageException('per_qty', [], 'per_qty');
            $data['basis'] === BakerWageRate::DAY && $facts['item_id'] !== null && throw new WageException('day_all', [], 'item_id');
            $there = BakerWageRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()));

            foreach ($facts as $column => $value) {
                $value === null ? $there->whereNull($column) : $there->where($column, $value);
            }

            $there->exists() && throw new WageException('rate_there', [], 'starts_on');
            $new = ! $row->exists;
            $row->forceFill($facts + ['business_id' => $business->getKey(), 'basis' => $data['basis'], 'per_qty' => $qty ? $data['per_qty'] : null, 'rate_paisa' => $data['rate_paisa'], 'note' => $data['note'] ?? null] + ($new ? ['created_by' => $userId] : []))->save();
            $row->load('item');
            Audit::record('commerce.bakery.wage.rate_'.($new ? 'created' : 'updated'), $row, summary: __('baker_wages.audit.rate_'.($new ? 'created' : 'updated'), ['what' => $row->auditLabel()], 'bn'), business: $business);

            return $row;
        });
    }

    /** @throws WageException rate_used */
    public static function delete(BakerWageRate $rate): void
    {
        $business = Business::query()->findOrFail($rate->business_id);
        WageBook::locked($business, function () use ($business, $rate) {
            self::mustBeFree($rate);
            Audit::record('commerce.bakery.wage.rate_deleted', $rate, summary: __('baker_wages.audit.rate_deleted', ['what' => $rate->load('item')->auditLabel()], 'bn'), business: $business);
            $rate->delete();
        });
    }

    public static function used(BakerWageRate $rate): bool
    {
        return BakerWageLine::query()->withoutGlobalScope('business')->where('rate_id', $rate->getKey())->exists();
    }

    private static function mustBeFree(BakerWageRate $rate): void
    {
        self::used($rate) && throw new WageException('rate_used', [], 'form');
    }
}
