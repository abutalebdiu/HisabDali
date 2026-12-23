<?php

namespace App\Modules\Rentals\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M39.01 What a business sets for renting out its vehicles
 * (/panel/rentals/settings), kept as businesses.settings "rentals" over the
 * starting values of config('hisabdali.rentals'), and the fixed limits that
 * are config only. The rates are in rental_rates (Rates). Added by hand
 * (batch 24).
 */
final class RentalSettings
{
    public const PAPERS = ['a4', 'thermal80'];

    public const FUEL_BY = ['customer', 'owner'];

    /** Starting values of what the business changes. */
    public const EDITABLE = [
        // Between two rentals of a vehicle, for cleaning and fuel.
        'gap_minutes' => 60,
        // Up to so many hours the rate of half a day holds.
        'half_hours' => 6,
        // Proposed advance in percent of the rent; 0 = none is proposed.
        'advance_percent' => 0,
        'fuel_by' => 'customer',
        'paper' => 'a4',
        // One line of the business under the bill.
        'bill_note' => null,
        // Notices in the app: what goes out tomorrow, what is late.
        'notice' => 1,
    ];

    /** Config only. */
    private const FIXED = [
        'per_page' => 25,
        'gap_max' => 1440,
        'half_hours_max' => 23,
        // How far back a rental can still be written, how far ahead, and how long one can be, in days.
        'back_days' => 31,
        'ahead_days' => 365,
        'longest_days' => 365,
        'km_max' => 100000,
        // Days on the page of free vehicles.
        'calendar_days' => 7,
        // Vehicles are looked at one by one for warnings: days of a long rental that are looked at.
        'warn_days' => 31,
        // The notice about tomorrow goes from this hour on; a late vehicle is told after so many minutes, by day only.
        'news_hour' => 18,
        'late_minutes' => 30,
        'day_from' => 7,
        'day_to' => 22,
        'print_max' => 500,
    ];

    /** @return array{gap_minutes: int, half_hours: int, advance_percent: int, fuel_by: string, paper: string, bill_note: ?string, notice: int} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['rentals'] ?? []);

        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.rentals'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE));
    }

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.rentals.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $settings = (array) ($row->settings ?? []);
            // Other keys under "rentals" (the handover, M39.02) stay.
            $row->forceFill(['settings' => ['rentals' => $new + (array) ($settings['rentals'] ?? [])] + $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('transport.rental.settings.updated', $row, summary: __('rentals.audit.settings', ['count' => (string) count($changes)], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
