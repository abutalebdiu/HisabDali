<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Business;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M40.04 The prices of the garage. The most exact one counts: that of the
 * vehicle, then of its kind, then the one for all; each from its day on until
 * a later one takes its place. An empty price ends one of its own. A night
 * that is written keeps the price it had. The only writer of charging_rates.
 * Added by hand (batch 26).
 */
final class Rates
{
    /** The prices of a day. @return array<string, int> "what|kind|vehicle" => paisa */
    public static function book(Business $business, string $day): array
    {
        $book = [];

        foreach (self::on($business, $day) as $rate) {
            $rate->price_paisa === null || $book[self::key($rate->what, $rate->kind, $rate->charging_vehicle_id)] = $rate->price_paisa;
        }

        return $book;
    }

    /** @param array<string, int> $book */
    public static function pick(array $book, string $what, string $kind, ?string $vehicleId = null): ?int
    {
        return ($vehicleId === null ? null : $book[self::key($what, null, $vehicleId)] ?? null) ?? $book[self::key($what, $kind, null)] ?? $book[self::key($what, null, null)] ?? null;
    }

    /** The price of a month for a vehicle: the one of its first day, or the first that began within it. */
    public static function ofMonth(Business $business, ChargingVehicle $vehicle, string $first, string $last): ?int
    {
        return self::pick(self::book($business, $first), ChargingRate::MONTH, $vehicle->kind, (string) $vehicle->getKey())
            ?? self::pick(self::book($business, $last), ChargingRate::MONTH, $vehicle->kind, (string) $vehicle->getKey());
    }

    /** The row that counts on a day for each price, with empty ones. @return Collection<int, ChargingRate> */
    public static function on(Business $business, string $day): Collection
    {
        return ChargingRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('from_on', '<=', $day)
            ->selectRaw("distinct on (what, coalesce(kind, ''), coalesce(charging_vehicle_id::text, '')) *")->orderByRaw("what, coalesce(kind, ''), coalesce(charging_vehicle_id::text, '')")->orderByDesc('from_on')->with('vehicle.party')->get();
    }

    /** Prices that begin later. @return Collection<int, ChargingRate> */
    public static function later(Business $business, string $day): Collection
    {
        return ChargingRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('from_on', '>', $day)->orderBy('from_on')->with('vehicle.party')->get();
    }

    /**
     * A price from a day on; the same day again writes over it.
     *
     * @throws ChargingException vehicle
     */
    public static function set(Business $business, string $what, ?string $kind, ?string $vehicleId, string $from, ?int $paisa, ?string $userId): ChargingRate
    {
        return DB::transaction(function () use ($business, $what, $kind, $vehicleId, $from, $paisa, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $vehicle = $vehicleId === null ? null : ChargingVehicle::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('party_id')->find($vehicleId) ?? throw new ChargingException('vehicle', [], 'charging_vehicle_id');
            $kind = $vehicle === null ? $kind : null;
            $row = ChargingRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('what', $what)->where('kind', $kind)->where('charging_vehicle_id', $vehicleId)->where('from_on', $from)->first() ?? new ChargingRate;
            $old = $row->exists ? $row->price_paisa : null;
            $row->forceFill(['business_id' => $business->getKey(), 'what' => $what, 'kind' => $kind, 'charging_vehicle_id' => $vehicleId, 'from_on' => $from, 'price_paisa' => $paisa, 'created_by' => $userId])->save();
            $row->setRelation('vehicle', $vehicle);
            Audit::record('transport.charging.rate.set', $row, summary: __('charging.audit.rate', ['what' => __('charging.what.'.$what, [], 'bn').' ('.self::whose($row, 'bn').')', 'price' => $paisa === null ? '—' : Money::show($paisa), 'day' => Display::date(CarbonImmutable::parse($from))], 'bn'),
                changes: ['price_paisa' => [$old, $paisa]], business: $business);

            return $row;
        });
    }

    /** For whom a price is, in words. */
    public static function whose(ChargingRate $rate, ?string $locale = null): string
    {
        return match (true) {
            $rate->charging_vehicle_id !== null => (string) $rate->vehicle?->optionLabel(),
            $rate->kind !== null => (string) __('charging_vehicles.options.kind.'.$rate->kind, [], $locale),
            default => (string) __('charging.rates.all', [], $locale),
        };
    }

    private static function key(string $what, ?string $kind, ?string $vehicleId): string
    {
        return $what.'|'.$kind.'|'.$vehicleId;
    }
}
