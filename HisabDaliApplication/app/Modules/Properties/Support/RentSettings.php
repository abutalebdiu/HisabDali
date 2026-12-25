<?php

namespace App\Modules\Properties\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M55 What a landlord sets, kept as businesses.settings "rent" over the
 * starting values here; fixed limits are config('hisabdali.rent'). A key
 * without a starting value is not kept, so the parts to come (agreement,
 * rent, bills) write their keys into START. Added by hand (batch 33).
 */
final class RentSettings
{
    private const START = [
        // M55.01: days after a tenant left when the papers come on the list to be removed.
        'papers_days' => 90,
    ];

    private const FIXED = [
        'per_page' => 50, 'houses_max' => 100, 'units_max' => 500,
        // Tenants at a time in a unit that is shared; how many days ahead a tenant may be written.
        'shared_max' => 12, 'ahead_days' => 60,
        // Taka that can be typed as the rent asked for.
        'rent_max' => 10000000,
        // Papers: lengths of an NID number, size of a picture before and after it is drawn again.
        'nid_lengths' => [10, 13, 17], 'photo_kb' => 8192, 'photo_side' => 1600, 'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'], 'papers_days_max' => 3650,
    ];

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        return array_replace(self::START, array_intersect_key((array) (($business->settings ?? [])['rent'] ?? []), self::START));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.rent.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** One writer at a time in the houses of a landlord; inside the caller's transaction, before any other row is locked. */
    public static function lock(Business $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['home.rent:'.$business->getKey()]);
    }

    /** Only keys with a starting value are taken; the rest of the settings stays. @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::START));

            if ($new == $old) {
                return;
            }

            $row->forceFill(['settings' => ['rent' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            Audit::record('home.rent.settings.updated', $row, summary: __('rent_units.audit.settings', [], 'bn'), meta: ['fields' => array_keys(array_diff_assoc($new, $old))], business: $row);
        });
    }
}
