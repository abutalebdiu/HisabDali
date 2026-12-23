<?php

namespace App\Modules\Rentals\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Rentals\Models\RentalRate;
use App\Modules\Stock\Support\Num;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M39.01 Rates of vehicles and what they make for a time. A field a vehicle
 * leaves empty is the usual one of the business. Only proposals: the agreed
 * rate stands on the rental. The only writer of rental_rates. Added by hand
 * (batch 24).
 */
final class Rates
{
    /** @return array<string, array<string, ?int>> vehicle id (or '' for the usual) => fields as they were typed */
    public static function all(string $businessId): array
    {
        return RentalRate::query()->withoutGlobalScope('business')->where('business_id', $businessId)->get()
            ->mapWithKeys(fn (RentalRate $r) => [(string) $r->asset_id => $r->only(RentalRate::FIELDS)])->all();
    }

    /** What holds for one vehicle. @param ?array<string, array<string, ?int>> $all of all(), when it is read already @return array<string, ?int> */
    public static function for(string $businessId, string $assetId, ?array $all = null): array
    {
        $all ??= self::all($businessId);
        $out = [];

        foreach (RentalRate::FIELDS as $field) {
            $out[$field] = $all[$assetId][$field] ?? $all[''][$field] ?? null;
        }

        return $out;
    }

    /**
     * What a time costs by these rates: of hour, half a day and day the one
     * that comes to the least. Without a rate the person writes the sum.
     *
     * @param  array<string, ?int>  $rates
     * @param  array<string, mixed>  $settings  RentalSettings::of
     * @return array{unit: string, units: float, rate_paisa: ?int, rent_paisa: ?int, km_included: ?int, extra_km_paisa: ?int, extra_hour_paisa: ?int, advance_asked_paisa: int, deposit_asked_paisa: int}
     */
    public static function propose(array $rates, CarbonImmutable $from, CarbonImmutable $to, array $settings): array
    {
        $best = null;
        $hours = self::unitsOf('hour', $from, $to);

        foreach (['day' => $rates['day_paisa'], 'half' => $hours <= (int) $settings['half_hours'] ? $rates['half_paisa'] : null, 'hour' => $rates['hour_paisa']] as $unit => $rate) {
            if ($rate === null || $rate <= 0) {
                continue;
            }

            $units = self::unitsOf($unit, $from, $to);
            $rent = self::rent($units, $rate);

            if ($best === null || $rent < $best['rent_paisa']) {
                $best = ['unit' => $unit, 'units' => $units, 'rate_paisa' => $rate, 'rent_paisa' => $rent];
            }
        }

        $best ??= ['unit' => 'whole', 'units' => 1.0, 'rate_paisa' => null, 'rent_paisa' => null];

        return $best + [
            'km_included' => match (true) {
                $rates['day_km'] === null => null,
                $best['unit'] === 'day' => (int) round($rates['day_km'] * $best['units']),
                $best['unit'] === 'half' => (int) ceil($rates['day_km'] / 2),
                default => null,
            },
            'extra_km_paisa' => $rates['extra_km_paisa'], 'extra_hour_paisa' => $rates['extra_hour_paisa'],
            // Whole taka, up.
            'advance_asked_paisa' => $best['rent_paisa'] === null ? 0 : (int) ceil($best['rent_paisa'] * (int) $settings['advance_percent'] / 10000) * 100,
            'deposit_asked_paisa' => (int) ($rates['deposit_paisa'] ?? 0),
        ];
    }

    /** Hours and days that were begun count whole; half a day and one sum are 1. */
    public static function unitsOf(string $unit, CarbonImmutable $from, CarbonImmutable $to): float
    {
        $minutes = max(1, (int) ceil($from->diffInSeconds($to) / 60));

        return match ($unit) {
            'hour' => (float) ceil($minutes / 60),
            'day' => (float) ceil($minutes / 1440),
            default => 1.0,
        };
    }

    /** Units (two decimals) x rate, to the paisa, half up. */
    public static function rent(float $units, int $rate): int
    {
        return Num::mulDiv((int) round($units * 100), $rate, 100);
    }

    /**
     * @param  ?Asset  $vehicle  null = the usual of the business
     * @param  array<string, ?int>  $values  the FIELDS; all empty takes the row away
     */
    public static function save(Business $business, ?Asset $vehicle, array $values, ?string $userId): void
    {
        DB::transaction(function () use ($business, $vehicle, $values, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $values = array_replace(array_fill_keys(RentalRate::FIELDS, null), array_intersect_key($values, array_flip(RentalRate::FIELDS)));
            $row = RentalRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($vehicle, fn ($q) => $q->where('asset_id', $vehicle->getKey()), fn ($q) => $q->whereNull('asset_id'))->first();
            $old = $row?->only(RentalRate::FIELDS) ?? array_fill_keys(RentalRate::FIELDS, null);
            $changes = Audit::compare($old, $values);

            if ($changes === []) {
                return;
            }

            if (array_filter($values, fn ($v) => $v !== null) === []) {
                $row?->delete();
            } else {
                ($row ?? (new RentalRate)->forceFill(['business_id' => $business->getKey(), 'asset_id' => $vehicle?->getKey()]))->forceFill($values + ['updated_by' => $userId])->save();
            }

            Audit::record('transport.rental.settings.rates', $vehicle ?? $business, summary: __('rentals.audit.rates', ['name' => $vehicle ? Vehicles::label($vehicle) : __('rentals.rates.usual', [], 'bn')], 'bn'), changes: $changes, business: $business);
        });
    }
}
