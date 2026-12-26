<?php

namespace App\Modules\TailorWages\Support;

use App\Models\Business;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorWages\Models\TailorWageLine;
use App\Modules\TailorWages\Models\TailorWageRate;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;

/**
 * M62.04 What the shop pays for a piece: the only writer of
 * tailor_wage_rates. The newest rate that has begun counts. A tailor's own
 * rate comes before the common one, and for an urgent order the urgent rate
 * before the ordinary one of the same person. ৳0 ends a rate from that day. A
 * rate that was reckoned with is not changed any more: a new one from a new
 * day takes its place. No sum goes into the change log. Added by hand (batch
 * 38).
 */
final class Rates
{
    /** @return Collection<int, TailorWageRate> newest first within a garment and part */
    public static function of(Business $business): Collection
    {
        return TailorWageRate::query()->withoutGlobalScope('business')->where('tailor_wage_rates.business_id', $business->getKey())->with(['garment', 'party:id,name'])->orderByDesc('starts_on')->orderByDesc('created_at')->get()
            ->sortBy([fn ($a, $b) => [$a->garment?->sort, $a->garment?->name_bn, $a->part, (string) $a->party?->name, $a->urgent, $b->starts_on->toDateString()] <=> [$b->garment?->sort, $b->garment?->name_bn, $b->part, (string) $b->party?->name, $b->urgent, $a->starts_on->toDateString()]])->values();
    }

    /** All rates ready to be asked. @return array<string, list<array{from: string, paisa: int, id: string}>> newest first */
    public static function table(Business $business): array
    {
        $out = [];

        foreach (TailorWageRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderByDesc('starts_on')->get() as $r) {
            $out[self::key((string) $r->garment_id, $r->part, (string) $r->party_id, $r->urgent)][] = ['from' => $r->starts_on->toDateString(), 'paisa' => $r->rate_paisa, 'id' => (string) $r->getKey()];
        }

        return $out;
    }

    /** @param array<string, list<array{from: string, paisa: int, id: string}>> $table @return array{paisa: int, id: string}|null */
    public static function find(array $table, string $garmentId, string $part, ?string $partyId, bool $urgent, string $day): ?array
    {
        foreach ([(string) $partyId, ''] as $who) {
            foreach ($urgent ? [true, false] : [false] as $fast) {
                foreach ($table[self::key($garmentId, $part, $who, $fast)] ?? [] as $rate) {
                    if ($rate['from'] <= $day) {
                        if ($rate['paisa'] > 0) {
                            return ['paisa' => $rate['paisa'], 'id' => $rate['id']];
                        }

                        break; // ended: the next one that is less particular
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  array{garment_id: string, part: string, party_id: ?string, urgent: bool, rate_paisa: int, starts_on: string, note: ?string}  $data
     *
     * @throws WageException garment, person, rate_there, rate_used
     */
    public static function save(Business $business, ?TailorWageRate $rate, array $data, string $userId): TailorWageRate
    {
        return WageBook::locked($business, function () use ($business, $rate, $data, $userId) {
            $row = $rate === null ? new TailorWageRate : TailorWageRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($rate->getKey());
            $row->exists && self::mustBeFree($row);
            TailorGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($data['garment_id'])->exists() || throw new WageException('garment', [], 'garment_id');
            blank($data['party_id']) || WagePeople::find($business, (string) $data['party_id']) !== null || throw new WageException('person', [], 'party_id');
            $facts = ['garment_id' => $data['garment_id'], 'part' => $data['part'], 'party_id' => $data['party_id'] ?: null, 'urgent' => $data['urgent'], 'starts_on' => $data['starts_on']];
            $there = TailorWageRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()));

            foreach ($facts as $column => $value) {
                $value === null ? $there->whereNull($column) : $there->where($column, $value);
            }

            $there->exists() && throw new WageException('rate_there', [], 'starts_on');
            $new = ! $row->exists;
            $row->forceFill($facts + ['business_id' => $business->getKey(), 'rate_paisa' => $data['rate_paisa'], 'note' => $data['note'] ?? null] + ($new ? ['created_by' => $userId] : []))->save();
            $row->load('garment');
            Audit::record('commerce.tailoring.wage.rate_'.($new ? 'created' : 'updated'), $row, summary: __('tailor_wages.audit.rate_'.($new ? 'created' : 'updated'), ['what' => $row->auditLabel()], 'bn'), business: $business);

            return $row;
        });
    }

    /** @throws WageException rate_used */
    public static function delete(TailorWageRate $rate): void
    {
        $business = Business::query()->findOrFail($rate->business_id);
        WageBook::locked($business, function () use ($business, $rate) {
            self::mustBeFree($rate);
            Audit::record('commerce.tailoring.wage.rate_deleted', $rate, summary: __('tailor_wages.audit.rate_deleted', ['what' => $rate->load('garment')->auditLabel()], 'bn'), business: $business);
            $rate->delete();
        });
    }

    public static function used(TailorWageRate $rate): bool
    {
        return TailorWageLine::query()->withoutGlobalScope('business')->where('rate_id', $rate->getKey())->exists();
    }

    private static function mustBeFree(TailorWageRate $rate): void
    {
        self::used($rate) && throw new WageException('rate_used', [], 'form');
    }

    private static function key(string $garmentId, string $part, string $partyId, bool $urgent): string
    {
        return $garmentId.'|'.$part.'|'.$partyId.'|'.($urgent ? 1 : 0);
    }
}
