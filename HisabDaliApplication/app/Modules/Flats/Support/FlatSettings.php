<?php

namespace App\Modules\Flats\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M50 What the association of a building sets for itself, kept as
 * businesses.settings "building" over the starting values of
 * config('hisabdali.building.defaults'); fixed limits and lists are config
 * only (config('hisabdali.building')). A key without a starting value is not
 * kept, so every part writes its keys there (null = not set yet). Everything
 * that costs somebody money starts empty or off. Added by hand (batch 31).
 */
final class FlatSettings
{
    private const START = [
        // M50.02 (FlatCharges): the last day of the month to pay the charge of that month (1 to 28; null = the end of the month), words under a bill.
        'last_day' => null, 'bill_words' => null,
        // What was set last, only to fill in the form: way (equal, size, own), paisa for a flat or for a square foot, paisa for the reserve fund.
        'charge_way' => null, 'charge_paisa' => null, 'charge_rate_paisa' => null, 'reserve_paisa' => null,
        // The fine: paisa for each month that is not paid by the last day, and a most for one payment. Empty = no fine.
        'fine_paisa' => null, 'fine_most_paisa' => null,
        // M50.05 (FlatNotices): a kind word by SMS about dues, and by itself once a month. Each SMS costs the association, so both are off.
        'dues_sms' => false, 'dues_monthly' => false,
    ];

    private const FIXED = [
        'per_page' => 50,
        // Flats of one building, added in one go, owners or tenants of one flat at a time.
        'flats_max' => 300,
        'many_max' => 200,
        'people_max' => 2,
        // Taka that can be typed for one flat; how far ahead a flat may pay, in months.
        'money_max' => 10000000,
        'ahead_months' => 24,
        // M50.05: SMS in one go, the hours in which they go, the day of the month of the reminder by itself.
        'sms_max' => 500, 'sms_hours' => [9, 20], 'dues_sms_day' => 10,
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::START, (array) config('hisabdali.building.defaults'));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['building'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.building.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Only keys with a starting value are taken; the rest of the settings stays. @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $given = array_intersect_key($values, $old);

            if ($given === []) {
                return;
            }

            $saved = array_replace((array) (($row->settings ?? [])['building'] ?? []), $given);
            $row->forceFill(['settings' => ['building' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, self::of($row));

            if ($changes !== []) {
                Audit::record('community.building.settings.updated', $row, summary: __('flats.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
