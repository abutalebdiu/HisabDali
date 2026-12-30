<?php

namespace App\Modules\GarageReminders\Support;

use App\Modules\CarePlans\Support\CareWords;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\GarageVehicles\Support\Vehicles;
use Illuminate\Support\Facades\DB;

/** M84.05 What the meters said last, of many vehicles at once, and the day on which a vehicle may have driven so far. Read only (garage_vehicle_readings is written by GarageVehicles). Added by hand (batch 47). */
final class Meters
{
    /** Further ahead a guess is worth nothing. */
    private const DAYS_MAX = 3650;

    /** @param list<string> $vehicleIds @return array<string, array{km: int, day: string}> only those that were read once */
    public static function last(array $vehicleIds): array
    {
        return $vehicleIds === [] ? [] : DB::table('garage_vehicle_readings')->whereIn('vehicle_id', array_values(array_unique($vehicleIds)))->selectRaw('DISTINCT ON (vehicle_id) vehicle_id, km, read_on')->orderBy('vehicle_id')->orderByDesc('read_on')->orderByDesc('created_at')->orderByDesc('id')->get()
            ->mapWithKeys(fn ($r) => [(string) $r->vehicle_id => ['km' => (int) $r->km, 'day' => substr((string) $r->read_on, 0, 10)]])->all();
    }

    /** The day on which it may come to so many km, by the km a day it drove so far: a guess, or null when there are too few readings. Reached already: the day of the last reading. */
    public static function likely(GarageVehicle $vehicle, int $km): ?string
    {
        $last = self::last([(string) $vehicle->getKey()])[(string) $vehicle->getKey()] ?? null;

        if ($last === null) {
            return null;
        }
        if ($last['km'] >= $km) {
            return $last['day'];
        }

        $perDay = Vehicles::perDay($vehicle);
        $days = $perDay === null || $perDay <= 0 ? null : ($km - $last['km']) / $perDay;

        return $days === null || $days > self::DAYS_MAX ? null : CareWords::after($last['day'], (int) ceil($days), 'day');
    }
}
