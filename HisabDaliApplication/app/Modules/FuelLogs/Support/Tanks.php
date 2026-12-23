<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Asset;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Models\FuelTank;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M40.02 The only writer of fuel_tanks: how much a vehicle holds and how far it should go. Added by hand (batch 25). */
final class Tanks
{
    /** @param list<string> $vehicleIds @return array<string, array<string, FuelTank>> vehicle => tank => row */
    public static function of(array $vehicleIds): array
    {
        $out = [];

        foreach ($vehicleIds === [] ? [] : FuelTank::query()->withoutGlobalScope('business')->whereIn('asset_id', $vehicleIds)->get() as $tank) {
            $out[(string) $tank->asset_id][$tank->tank] = $tank;
        }

        return $out;
    }

    /** Tanks to ask about: what it was filled with, what is set, and what its facts say. @return list<string> */
    public static function used(Asset $vehicle): array
    {
        $kind = FuelSettings::kindOf($vehicle);
        $used = [...FuelFill::query()->withoutGlobalScope('business')->standing()->where('asset_id', $vehicle->getKey())->distinct()->pluck('tank')->all(), ...array_keys(self::of([(string) $vehicle->getKey()])[(string) $vehicle->getKey()] ?? []),
            ...($kind === null ? [] : [FuelSettings::tankOf($kind)])];

        return array_values(array_filter(array_keys(FuelSettings::UNITS), fn (string $t) => in_array($t, $used, true)));
    }

    /** @param array<string, array{size: ?string, expected: ?string}> $rows by tank; both empty takes the row away */
    public static function save(Asset $vehicle, array $rows, ?string $userId): void
    {
        DB::transaction(function () use ($vehicle, $rows, $userId) {
            Asset::withoutGlobalScope('business')->whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();
            $have = self::of([(string) $vehicle->getKey()])[(string) $vehicle->getKey()] ?? [];
            [$old, $new] = [[], []];

            foreach (array_intersect_key($rows, FuelSettings::UNITS) as $tank => $row) {
                $values = ['size' => blank($row['size'] ?? null) ? null : round((float) $row['size'], 1), 'expected' => blank($row['expected'] ?? null) ? null : round((float) $row['expected'], 2)];
                $one = $have[$tank] ?? null;
                $old += [$tank.'_size' => $one?->size, $tank.'_expected' => $one?->expected];
                $new += [$tank.'_size' => $values['size'], $tank.'_expected' => $values['expected']];

                if (array_filter($values) === []) {
                    $one?->delete();

                    continue;
                }

                ($one ?? (new FuelTank)->forceFill(['business_id' => $vehicle->business_id, 'asset_id' => $vehicle->getKey(), 'tank' => $tank]))->forceFill($values + ['updated_by' => $userId])->save();
            }

            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('transport.fleet.tank.updated', $vehicle, summary: __('fuel_logs.audit.tank', ['vehicle' => $vehicle->label()], 'bn'), changes: $changes, business: (string) $vehicle->business_id);
            }
        });
    }
}
