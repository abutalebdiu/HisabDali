<?php

namespace App\Modules\Meters\Support;

use App\Models\Business;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Models\MeterReading;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M13.14 Utility meters (SRS R1 Part 7 §7.5). Added by hand. The one way a
 * meter is made, changed or switched off:
 *
 *     $meter = Meters::save($business, null, $data, $userId);   // new meter
 *     Meters::save($business, $meter, $data, $userId);          // edit
 *     Meters::setActive($meter, false, $userId);                // switch off (never deleted)
 *
 * $data comes from MeterRequest::serviceData (fixed charge in paisa). The
 * form rules (unit by utility, sub-meter tree, linked bill) are checked in
 * MeterRequest; the tree is checked again here inside the transaction.
 */
final class Meters
{
    /** Columns shown in the change log. */
    private const AUDITED = ['name', 'utility', 'meter_no', 'kind', 'parent_meter_id', 'unit', 'unit_price', 'fixed_charge_paisa', 'vat_percent', 'recurring_bill_id', 'active'];

    public static function save(Business $business, ?Meter $meter, array $data, ?string $userId): Meter
    {
        return DB::transaction(function () use ($business, $meter, $data, $userId) {
            $new = $meter === null;
            $meter ??= new Meter;
            $before = $new ? [] : $meter->only(self::AUDITED);

            if (! $new && self::hasEntries($meter) && ($meter->utility !== $data['utility'] || $meter->unit !== $data['unit'])) {
                // A meter with readings keeps its utility and unit, so old units stay comparable.
                throw new MeterException('meters.errors.utility_locked', [], 'utility');
            }

            $parentId = $data['parent_meter_id'] ?? null;
            if ($problem = self::treeProblem($business, $new ? null : (string) $meter->getKey(), $parentId, (string) $data['utility'])) {
                throw new MeterException($problem, [], 'parent_meter_id');
            }

            $meter->forceFill([
                'business_id' => $business->getKey(),
                'name' => $data['name'],
                'utility' => $data['utility'],
                'meter_no' => $data['meter_no'] ?? null,
                'kind' => $data['kind'],
                'parent_meter_id' => $parentId,
                'unit' => $data['unit'],
                'unit_price' => $data['unit_price'] ?? null,
                'fixed_charge_paisa' => (int) ($data['fixed_charge_paisa'] ?? 0),
                'vat_percent' => $data['vat_percent'] ?? '0',
                'recurring_bill_id' => $data['recurring_bill_id'] ?? null,
                'active' => (bool) ($data['active'] ?? true),
            ]);

            if ($new) {
                $meter->created_by = $userId;
                if (! empty($data['client_uuid'])) {
                    $meter->client_uuid = strtolower((string) $data['client_uuid']);
                }
            }

            $meter->save();

            Audit::record($new ? 'core.ledger.meter.created' : 'core.ledger.meter.updated', $meter,
                summary: __($new ? 'meters.audit.created' : 'meters.audit.updated', ['name' => $meter->name], 'bn'),
                changes: $new ? [] : ['before' => $before, 'after' => $meter->only(self::AUDITED)],
                business: $business);

            return $meter;
        });
    }

    /** Switch a meter on or off. A main meter with active sub-meters cannot be switched off. */
    public static function setActive(Meter $meter, bool $active, ?string $userId): Meter
    {
        return DB::transaction(function () use ($meter, $active) {
            if (! $active && $meter->children()->where('active', true)->exists()) {
                throw new MeterException('meters.errors.has_sub_meters', [], 'active');
            }

            if ($active && $meter->parent_meter_id && ! Meter::query()->whereKey($meter->parent_meter_id)->where('active', true)->exists()) {
                throw new MeterException('meters.errors.parent_off', [], 'active');
            }

            $meter->forceFill(['active' => $active])->save();

            Audit::record('core.ledger.meter.'.($active ? 'switched_on' : 'switched_off'), $meter,
                summary: __($active ? 'meters.audit.on' : 'meters.audit.off', ['name' => $meter->name], 'bn'),
                business: $meter->business_id);

            return $meter;
        });
    }

    /**
     * Why $parentId cannot be the main meter of meter $meterId (SRS
     * parent_meter_id; edge case "Loop" → rule meter_tree), or null when it can.
     * The main meter must be an active meter of the same business and
     * utility, not the meter itself, not a sub-meter itself, and a meter
     * that has sub-meters cannot become a sub-meter (depth at most 2).
     */
    public static function treeProblem(Business $business, ?string $meterId, ?string $parentId, string $utility): ?string
    {
        if ($parentId === null || $parentId === '') {
            return null;
        }

        if ($meterId !== null && $parentId === $meterId) {
            return 'meters.errors.meter_tree';
        }

        $parent = Meter::withoutGlobalScope('business')->where('business_id', $business->getKey())->find($parentId);

        if (! $parent || ! $parent->active) {
            return 'meters.errors.parent_missing';
        }
        if ($parent->utility !== $utility) {
            return 'meters.errors.parent_utility';
        }
        if ($parent->parent_meter_id !== null) {
            return 'meters.errors.meter_tree';
        }
        if ($meterId !== null && Meter::withoutGlobalScope('business')->where('parent_meter_id', $meterId)->exists()) {
            return 'meters.errors.meter_tree';
        }

        return null;
    }

    public static function hasEntries(Meter $meter): bool
    {
        return MeterReading::withoutGlobalScope('business')->where('meter_id', $meter->getKey())->exists();
    }
}
