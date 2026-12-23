<?php

namespace App\Modules\Trips\Support;

use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Models\TripLoad;
use Illuminate\Support\Collection;

/**
 * M39.04 Is this trip a good one: its profit per km and per ton, next to
 * the average of the last trips of the same vehicle and of the same route
 * (both ways count as two routes). Reads only. Added by hand (batch 24).
 */
final class TripLook
{
    /**
     * @param  array{profit: int}  $money  TripMoney::of() of this trip
     * @return array{km: ?float, tons: float, per_km: ?int, per_ton: ?int, per_litre: ?float, vehicle: ?array{trips: int, profit: int, per_km: ?int}, route: ?array{trips: int, profit: int, per_km: ?int}} sums in paisa; km a litre
     */
    public static function of(Trip $trip, array $money): array
    {
        $km = $trip->km();
        $tons = self::tons($trip->loads);
        $last = fn (string $column, string $value) => Trip::query()->withoutGlobalScope('business')->where('business_id', $trip->business_id)->whereKeyNot($trip->getKey())->where('state', Trip::COMPLETED)->where($column, $value)
            ->orderByDesc('from_on')->orderByDesc('created_at')->limit((int) TripSettings::get('compare_trips'))->get();
        $vehicle = $last('asset_id', (string) $trip->asset_id);
        $route = $last('route_key', $trip->route_key);
        $sums = TripMoney::ofMany((string) $trip->business_id, $vehicle->merge($route)->map(fn (Trip $t) => (string) $t->getKey())->unique()->values()->all());

        return [
            'km' => $km, 'tons' => $tons, 'per_km' => self::per($money['profit'], $km), 'per_ton' => self::per($money['profit'], $tons),
            'per_litre' => $km !== null && $trip->fuel_litres > 0 ? round($km / $trip->fuel_litres, 1) : null,
            'vehicle' => self::average($vehicle, $sums), 'route' => self::average($route, $sums),
        ];
    }

    /** @param iterable<TripLoad> $loads */
    public static function tons(iterable $loads): float
    {
        return round(collect($loads)->sum(fn (TripLoad $l) => Freight::tons($l) ?? 0.0), 3);
    }

    /** Paisa for one, or null without anything to share by. */
    public static function per(int $paisa, ?float $by): ?int
    {
        return $by === null || $by <= 0 ? null : (int) round($paisa / $by);
    }

    /** @param Collection<int, Trip> $trips @param array<string, array<string, int>> $sums @return ?array{trips: int, profit: int, per_km: ?int} */
    private static function average(Collection $trips, array $sums): ?array
    {
        if ($trips->isEmpty()) {
            return null;
        }

        $measured = $trips->filter(fn (Trip $t) => $t->km() !== null);
        $profit = fn (Collection $of) => (int) $of->sum(fn (Trip $t) => $sums[(string) $t->getKey()]['profit']);

        return ['trips' => $trips->count(), 'profit' => (int) round($profit($trips) / $trips->count()), 'per_km' => self::per($profit($measured), (float) $measured->sum(fn (Trip $t) => $t->km()))];
    }
}
