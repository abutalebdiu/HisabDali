<?php

namespace App\Modules\Vehicles\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M37 What a business sets for its vehicles (/panel/vehicle_papers/settings),
 * kept as businesses.settings "vehicles" over the starting values of
 * config('hisabdali.vehicles'), and the fixed values that are config only.
 * Added by hand (batch 21).
 */
final class VehicleSettings
{
    public const KINDS = ['cng', 'auto', 'easybike', 'motorcycle', 'car', 'micro', 'bus', 'truck', 'pickup', 'van', 'boat', 'other'];

    public const FUELS = ['cng', 'petrol', 'octane', 'diesel', 'battery', 'hybrid', 'none'];

    /** Papers of a vehicle (document types of M34), in the order of the page. */
    public const PAPERS = ['vehicle_registration', 'fitness', 'tax_token', 'route_permit', 'insurance'];

    /** Asked for the driver, not the vehicle. */
    public const LICENCE = 'driving_license';

    private const HOURS = ['day_from' => '06:00', 'day_to' => '18:00', 'night_from' => '18:00', 'night_to' => '06:00'];

    private const FIXED = [
        'per_page' => 25,
        // Years a vehicle can be from.
        'oldest_year' => 1960,
        // A substitute drives at most this many days in one go; a duty can start at most this many days from now.
        'substitute_days' => 60,
        'ahead_days' => 365,
        'photo_kb' => 6144,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
    ];

    /** What the law or custom asks of a kind before a business says otherwise. @return array<string, list<string>> */
    private static function startingPapers(): array
    {
        $all = ['vehicle_registration', 'fitness', 'tax_token', 'route_permit', self::LICENCE];
        $start = [
            'cng' => $all, 'auto' => $all, 'bus' => $all, 'truck' => $all, 'pickup' => $all,
            'car' => ['vehicle_registration', 'fitness', 'tax_token', self::LICENCE], 'micro' => ['vehicle_registration', 'fitness', 'tax_token', self::LICENCE],
            'motorcycle' => ['vehicle_registration', 'tax_token', self::LICENCE],
            'easybike' => [], 'van' => [], 'boat' => [], 'other' => [],
        ];

        return array_replace($start, array_intersect_key((array) config('hisabdali.vehicles.papers'), $start));
    }

    /** @return array{papers: array<string, list<string>>, refuse_over: int, day_from: string, day_to: string, night_from: string, night_to: string} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['vehicles'] ?? []);
        $out = ['papers' => array_replace(self::startingPapers(), array_intersect_key((array) ($saved['papers'] ?? []), array_flip(self::KINDS))), 'refuse_over' => (int) ($saved['refuse_over'] ?? config('hisabdali.vehicles.refuse_over', 0))];

        foreach (self::HOURS as $key => $hour) {
            $out[$key] = (string) ($saved[$key] ?? config('hisabdali.vehicles.'.$key, $hour));
        }

        return $out;
    }

    /** Papers a kind of vehicle has to have in this business. @return list<string> */
    public static function needs(Business $business, ?string $kind): array
    {
        return array_values((array) (self::of($business)['papers'][$kind ?? 'other'] ?? []));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.vehicles.'.$key, self::FIXED[$key] ?? null);
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, $old));
            $row->forceFill(['settings' => ['vehicles' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $flat = fn (array $s) => ['papers' => json_encode($s['papers'])] + $s;
            $changes = Audit::compare($flat($old), $flat($new));

            if ($changes !== []) {
                Audit::record('transport.vehicle.settings.updated', $row, summary: __('vehicles.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
