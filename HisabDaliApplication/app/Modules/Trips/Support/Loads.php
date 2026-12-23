<?php

namespace App\Modules\Trips\Support;

use App\Models\Business;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Models\TripEntry;
use App\Modules\Trips\Models\TripLoad;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M39.04 The only writer of trip_loads: what a trip carries, for whom, on
 * which challan and at what rate; the way back is one more load. Once the
 * freight of a load is in the books it stays as it is until that voucher is
 * taken back. Added by hand (batch 24).
 */
final class Loads
{
    /**
     * A new load, or another version of one.
     *
     * @param  array<string, mixed>  $data  party_id or name and mobile; goods, from_place, to_place, challan_no, weight_unit, weight_loaded, weight_unloaded, weigh_by, rate_unit, rate (paisa), note, key
     *
     * @throws TripException state, kind_fare, posted, loads_max, weight, customer_money
     */
    public static function put(Trip $trip, ?TripLoad $load, array $data, string $userId): TripLoad
    {
        return DB::transaction(function () use ($trip, $load, $data, $userId) {
            $row = Trips::in($trip, Trip::PLANNED, Trip::ACTIVE, Trip::COMPLETED);
            $business = Business::query()->findOrFail($row->business_id);

            if ($row->kind !== Trip::LOAD) {
                throw new TripException('kind_fare', [], 'load');
            }

            if ($load === null) {
                $key = blank($data['key'] ?? null) ? null : strtolower((string) $data['key']);
                $before = $key === null ? null : TripLoad::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $key)->first();

                if ($before !== null) {
                    return $before;
                }

                if ($row->loads()->count() >= (int) TripSettings::get('loads_max')) {
                    throw new TripException('loads_max', ['count' => Display::number((int) TripSettings::get('loads_max'))], 'load');
                }

                $load = new TripLoad;
                $load->forceFill(['operation_id' => $row->getKey(), 'business_id' => $row->business_id, 'position' => 1 + (int) $row->loads()->max('position'), 'form_key' => $key, 'created_by' => $userId]);
            } else {
                $load = self::fresh($row, $load);

                if (TripMoney::ofLoads([(string) $load->getKey()])[(string) $load->getKey()]['posted']) {
                    throw new TripException('posted', [], 'load');
                }
            }

            $party = TripPeople::find($business, $data, 'customer');

            if ($load->exists && (string) $load->party_id !== (string) $party->getKey() && TripMoney::ofLoads([(string) $load->getKey()])[(string) $load->getKey()]['paid'] !== 0) {
                throw new TripException('customer_money', [], 'party_id');
            }

            $fixed = $data['rate_unit'] === 'trip';
            $weighed = ! blank($data['weight_loaded'] ?? null) || ! blank($data['weight_unloaded'] ?? null);

            if (! $fixed && blank($data['weight_loaded'] ?? null) && ($data['weigh_by'] ?? 'loaded') === 'loaded') {
                throw new TripException('weight', [], 'weight_loaded');
            }

            $text = fn (string $key) => blank($data[$key] ?? null) ? null : trim((string) $data[$key]);
            $new = ! $load->exists;
            $load->forceFill([
                'party_id' => $party->getKey(), 'goods' => $text('goods'), 'from_place' => $text('from_place') ?? $row->route_from, 'to_place' => $text('to_place') ?? $row->route_to,
                'challan_no' => $text('challan_no') ?? $load->challan_no ?? $row->operation->code.'-'.$load->position,
                'weight_unit' => $weighed || ! $fixed ? ($data['weight_unit'] ?? 'ton') : null, 'weight_loaded' => $text('weight_loaded'), 'weight_unloaded' => $text('weight_unloaded'),
                'weigh_by' => $data['weigh_by'] ?? 'loaded', 'rate_unit' => $data['rate_unit'], 'rate_paisa' => (int) $data['rate'], 'note' => $text('note'),
            ])->save();

            Audit::record('transport.trip.load.'.($new ? 'created' : 'updated'), $row->operation, summary: __('trips.audit.load', ['trip' => $row->operation->code, 'challan' => $load->challan_no, 'name' => $party->name], 'bn'),
                meta: ['load_id' => (string) $load->getKey(), 'rate_unit' => $load->rate_unit, 'rate_paisa' => $load->rate_paisa], business: $business);

            return $load->setRelation('party', $party);
        });
    }

    /** A load written by mistake; not one that ever had money. @throws TripException state, posted, load_money */
    public static function drop(Trip $trip, TripLoad $load, string $userId): void
    {
        DB::transaction(function () use ($trip, $load) {
            $row = Trips::in($trip, Trip::PLANNED, Trip::ACTIVE, Trip::COMPLETED);
            $load = self::fresh($row, $load);

            if (TripEntry::query()->withoutGlobalScope('business')->where('load_id', $load->getKey())->exists()) {
                throw new TripException('load_money', [], 'load');
            }

            Audit::record('transport.trip.load.deleted', $row->operation, summary: __('trips.audit.load_gone', ['trip' => $row->operation->code, 'challan' => $load->challan_no], 'bn'), business: (string) $row->business_id);
            $load->delete();
        });
    }

    /** Weights at unloading, for loads whose freight is not in the books. The caller holds the lock. @param array<string, string> $weights by load */
    public static function unload(Trip $row, array $weights): void
    {
        $loads = $row->loads()->get();
        $money = TripMoney::ofLoads($loads->map(fn (TripLoad $l) => (string) $l->getKey())->all());

        foreach ($loads as $load) {
            $weight = $weights[(string) $load->getKey()] ?? null;

            if (blank($weight) || $money[(string) $load->getKey()]['posted']) {
                continue;
            }

            $load->forceFill(['weight_unloaded' => $weight, 'weight_unit' => $load->weight_unit ?? 'ton'])->save();
        }
    }

    /** Fresh, of this trip. The trip is locked. */
    public static function fresh(Trip $row, TripLoad $load): TripLoad
    {
        return TripLoad::query()->withoutGlobalScope('business')->where('operation_id', $row->getKey())->with('party')->findOrFail($load->getKey());
    }
}
