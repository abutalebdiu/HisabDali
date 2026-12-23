<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Vehicles\Models\VehicleDetail;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M40.02 What a business sets for its fuel (/panel/fuel_logs/settings), kept
 * as businesses.settings "fuel" over the starting values, and the fixed
 * values from config('hisabdali.fuel_logs.*'). Added by hand (batch 25).
 */
final class FuelSettings
{
    /** kind => tank it goes into. Octane and petrol go into the same one. */
    public const KINDS = ['diesel' => 'diesel', 'petrol' => 'petrol', 'octane' => 'petrol', 'cng' => 'cng', 'lpg' => 'lpg', 'electric' => 'electric'];

    /** tank => unit of its quantity. */
    public const UNITS = ['diesel' => 'litre', 'petrol' => 'litre', 'cng' => 'm3', 'lpg' => 'litre', 'electric' => 'kwh'];

    private const EDITABLE = [
        // A round that goes so many percent less far than usual is worth a look; half of it, when it comes twice in a row.
        'warn_percent' => 20,
        'notice' => 1,
        'notice_hour' => 20,
    ];

    private const FIXED = [
        // "Usual" of a vehicle is the middle of its last rounds, once there are so many.
        'usual_rounds' => 5,
        'usual_least' => 3,
        // Rounds begin at a fill so many days before the days asked for at most.
        'look_back_days' => 120,
        // Two fills of the same tank within so many minutes.
        'close_minutes' => 60,
        // More than the tank holds, with so many percent for the pipe and the pump.
        'tank_over_percent' => 5,
        // An expense written before is offered from so many days before or after the fill; the same sum within so few days is asked about.
        'link_days' => 15,
        'link_shown' => 30,
        'double_days' => 3,
        // Three numbers typed that do not agree to the taka, or to so many thousandths of a litre at that rate.
        'agree_paisa' => 100,
        'agree_milli' => 10,
        // Things to look at stay on the page so many days.
        'watch_days' => 30,
        // A fill is told in a notice only while it was written within so many hours.
        'news_hours' => 48,
        // Fewer km than this say nothing about the cost of a km.
        'km_least' => 100,
        // Trips and rentals to choose from.
        'trip_days' => 45,
        'trips_shown' => 20,
        'qty_max' => 20000,
        'items_max' => 200,
        'per_page' => 25,
        'rounds_shown' => 60,
        'chart_points' => 40,
        'export_max' => 5000,
        // A line of an expense with one of these words on a vehicle is offered as fuel, whatever its heading.
        'words' => ['জ্বালানি', 'ডিজেল', 'পেট্রল', 'পেট্রোল', 'অকটেন', 'তেল', 'গ্যাস', 'সিএনজি', 'চার্জ', 'fuel', 'diesel', 'petrol', 'octane', 'cng', 'lpg', 'charging'],
    ];

    /** @return array{warn_percent: int, notice: int, notice_hour: int} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['fuel'] ?? []);

        return array_map(intval(...), array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.fuel_logs'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.fuel_logs.'.$key) ?? self::FIXED[$key] ?? null;
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function tankOf(string $kind): string
    {
        return self::KINDS[$kind];
    }

    /** "লিটার", "ঘনমিটার", "ইউনিট" of a kind or a tank. */
    public static function unit(string $kindOrTank, bool $one = false): string
    {
        return (string) __('fuel_logs.'.($one ? 'one.' : 'units.').self::UNITS[self::KINDS[$kindOrTank] ?? $kindOrTank]);
    }

    /** "২০ লিটার" */
    public static function qty(float|string $qty, string $kindOrTank): string
    {
        return Display::quantity($qty).' '.self::unit($kindOrTank);
    }

    /** "কিমি প্রতি লিটারে" as "৮.৫ কিমি/লিটার" */
    public static function per(?float $per, string $kindOrTank): string
    {
        return $per === null ? '—' : __('fuel_logs.per', ['km' => Display::quantity(round($per, 1)), 'unit' => self::unit($kindOrTank, true)]);
    }

    /** The kind a vehicle takes by its facts (M37.01), or null. */
    public static function kindOf(Asset $vehicle): ?string
    {
        return match (VehicleDetail::query()->withoutGlobalScope('business')->whereKey($vehicle->getKey())->value('fuel')) {
            'cng' => 'cng', 'petrol' => 'petrol', 'octane', 'hybrid' => 'octane', 'diesel' => 'diesel', 'battery' => 'electric', default => null,
        };
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_map(intval(...), array_replace($old, array_intersect_key($values, self::EDITABLE)));
            $row->forceFill(['settings' => ['fuel' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('transport.fleet.settings.updated', $row, summary: __('fuel_logs.audit.settings', [], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
