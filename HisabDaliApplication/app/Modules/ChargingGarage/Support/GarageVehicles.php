<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M40.04 The vehicles of the garage and whose they are. A customer is a
 * party with the customer role: picked, found by the mobile, or new. A
 * vehicle of the business is one of its vehicles (M37); it is written down
 * for the units, never billed. The only writer of charging_vehicles. Added by
 * hand (batch 26).
 */
final class GarageVehicles
{
    private const AUDITED = ['name', 'kind', 'bill_by', 'batteries', 'regular', 'since_on', 'party_id', 'asset_id'];

    /**
     * $data: whose (customer, own), asset_id, party_id or name and mobile of
     * the customer (customer_name, mobile), same_person, name, kind, bill_by,
     * batteries, regular, since_on, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ChargingException
     */
    public static function save(Business $business, ?ChargingVehicle $vehicle, array $data, ?string $userId): ChargingVehicle
    {
        return DB::transaction(function () use ($business, $vehicle, $data, $userId) {
            // Two new customers with one mobile, or one vehicle twice, come one after the other.
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = $vehicle === null ? new ChargingVehicle : self::lock($vehicle);
            $before = $row->exists ? $row->only(self::AUDITED) : [];
            $own = $row->exists ? $row->isOwn() : ($data['whose'] ?? 'customer') === 'own';
            $written = $row->exists && ChargingLog::query()->withoutGlobalScope('business')->where('charging_vehicle_id', $row->getKey())->exists();
            [$party, $asset] = [null, null];

            if ($own) {
                $asset = $row->exists ? $row->asset : self::asset($business, (string) ($data['asset_id'] ?? ''));
            } elseif ($written) {
                // What was billed stays with who was billed; another owner is another vehicle.
                $party = $row->party;
            } else {
                $party = self::customer($business, $data, $row->exists ? (string) $row->party_id : null);
            }

            $name = trim((string) ($data['name'] ?? '')) ?: ($asset === null ? '' : mb_substr(Vehicles::label($asset), 0, 80));
            $name === '' && throw new ChargingException('vehicle_name', [], 'name');
            $twin = ChargingVehicle::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))
                ->where(fn ($q) => $own ? $q->where('asset_id', $asset->getKey()) : $q->where('party_id', $party->getKey())->whereRaw('lower(name) = ?', [mb_strtolower($name)]))->exists();
            $twin && $row->isActive() && throw new ChargingException($own ? 'own_twice' : 'name_twice', ['name' => $name], $own ? 'asset_id' : 'name');

            $row->forceFill([
                'business_id' => $business->getKey(), 'party_id' => $party?->getKey(), 'asset_id' => $asset?->getKey(), 'name' => mb_substr($name, 0, 80), 'kind' => $data['kind'], 'bill_by' => $own ? 'charge' : $data['bill_by'],
                'batteries' => $data['batteries'] ?? null, 'regular' => (bool) $data['regular'], 'since_on' => $data['since_on'] ?? $row->since_on ?? ChargingSettings::today(), 'note' => $data['note'] ?? null,
            ] + ($row->exists ? [] : ['created_by' => $userId]))->save();
            $row->setRelation('party', $party)->setRelation('asset', $asset);
            $changes = Audit::compare($before, $row->only(self::AUDITED));

            if ($before === [] || $changes !== []) {
                Audit::record('transport.charging.vehicle.'.($before === [] ? 'created' : 'updated'), $row, summary: __('charging.audit.vehicle_'.($before === [] ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $before === [] ? [] : $changes, business: $business);
            }

            return $row;
        });
    }

    /** It does not come any more, or it comes again. @throws ChargingException */
    public static function leave(ChargingVehicle $vehicle, bool $here, ?string $userId): void
    {
        DB::transaction(function () use ($vehicle, $here) {
            Business::query()->whereKey($vehicle->business_id)->lockForUpdate()->first();
            $row = self::lock($vehicle);

            if ($row->isActive() === $here) {
                return;
            }
            if ($here && ChargingVehicle::query()->withoutGlobalScope('business')->active()->where('business_id', $row->business_id)
                ->where(fn ($q) => $row->isOwn() ? $q->where('asset_id', $row->asset_id) : $q->where('party_id', $row->party_id)->whereRaw('lower(name) = ?', [mb_strtolower($row->name)]))->exists()) {
                throw new ChargingException($row->isOwn() ? 'own_twice' : 'name_twice', ['name' => $row->name], 'name');
            }

            $row->forceFill(['left_on' => $here ? null : ChargingSettings::today()])->save();
            Audit::record('transport.charging.vehicle.'.($here ? 'back' : 'left'), $row, summary: __('charging.audit.vehicle_'.($here ? 'back' : 'left'), ['name' => $row->name], 'bn'), business: (string) $row->business_id);
        });
    }

    public static function lock(ChargingVehicle $vehicle): ChargingVehicle
    {
        return ChargingVehicle::query()->withoutGlobalScope('business')->whereKey($vehicle->getKey())->lockForUpdate()->with(['party', 'asset'])->firstOrFail();
    }

    private static function asset(Business $business, string $id): Asset
    {
        return (Str::isUuid($id) ? Vehicles::query($business)->find($id) : null) ?? throw new ChargingException('own_vehicle', [], 'asset_id');
    }

    /** @param array<string, mixed> $data */
    private static function customer(Business $business, array $data, ?string $had): Party
    {
        $id = (string) ($data['party_id'] ?? '');

        if ($id !== '') {
            $party = Str::isUuid($id) ? Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($id !== $had, fn ($q) => $q->where('status', Party::ACTIVE))->find($id) : null;
            $party ?? throw new ChargingException('customer', [], 'party_id');
        } else {
            [$name, $mobile] = [trim((string) ($data['customer_name'] ?? '')), $data['mobile'] ?? null];
            $name === '' && throw new ChargingException('customer', [], 'customer_name');
            $party = Drivers::partyWith((string) $business->getKey(), $mobile);

            if ($party !== null && ! ($data['same_person'] ?? false) && self::flat($party->name) !== self::flat($name)) {
                throw new ChargingException('same_person', ['name' => $party->name], 'same_person');
            }

            if ($party === null) {
                $party = new Party(['name' => mb_substr($name, 0, 100), 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('charging.audit.party', ['name' => $party->name], 'bn'), meta: ['roles' => ['customer']], business: $business);
            }
        }

        PartyRoles::open($party, 'customer');

        return $party;
    }

    private static function flat(string $name): string
    {
        return mb_strtolower((string) preg_replace('/[\s.]+/u', '', $name));
    }
}
