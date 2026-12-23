<?php

namespace App\Modules\LaundryPrices\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M43 What a laundry sets for itself, kept as businesses.settings "laundry"
 * over the starting values of config('hisabdali.laundry.defaults'), and the
 * fixed limits and samples that are config only (config('hisabdali.laundry')).
 *
 * The parts of the laundry (work, trips, bills, claims, SMS) keep their own
 * keys here too: put the starting value into config laundry.defaults, read
 * of($business)['key'], write save($business, ['key' => …]) after your own
 * request has checked it. Keys without a starting value are not kept.
 *
 * Added by hand (batch 27).
 */
final class LaundrySettings
{
    private const START = [
        // Ready within so many hours costs so much more: rows of id, hours, type (percent: value in 1/100 of a percent; amount: paisa), value.
        'express_rules' => [],
        // Days of the week nobody works, 0 = Sunday; a proposed day of delivery is never one of them.
        'closed_days' => [],
        'ready_hour' => '18:00',
        // Terms on the receipt, in the owner's own words.
        'terms' => '',
        // Pictures of clothes go so many months after the clothes were given back.
        'photo_months' => 3,
        // Items of the express charge and of fetching and bringing (LaundryItems).
        'items' => [],
    ];

    private const FIXED = [
        'garment_pieces' => [1, 20],
        'work_days' => [0, 60],
        'garments_max' => 300,
        'works_max' => 12,
        'express_rules_max' => 5,
        'express_hours' => [1, 168],
        'photo_months_range' => [1, 24],
        'terms_max' => 1500,
        // One order: lines, pieces, kilos in a line, days ahead.
        'lines_max' => 40,
        'pieces_max' => 300,
        'kilo_max' => 500,
        'due_days_max' => 90,
        'photos' => 5,
        'photo_side' => 1280,
        'per_page' => 30,
        'garments' => [],
        'works' => [],
    ];

    /** Kept, but no choice of a person: not in the change log. */
    private const QUIET = ['items'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::START, (array) config('hisabdali.laundry.defaults'));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['laundry'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.laundry.'.$key, self::FIXED[$key] ?? null);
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

            $saved = array_replace((array) (($row->settings ?? [])['laundry'] ?? []), $given);
            $row->forceFill(['settings' => ['laundry' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $flat = fn (array $s) => array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, array_diff_key($s, array_flip(self::QUIET)));
            $changes = Audit::compare($flat($old), $flat(self::of($row)));

            if ($changes !== []) {
                Audit::record('service.laundry.settings.updated', $row, summary: __('laundry_prices.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
