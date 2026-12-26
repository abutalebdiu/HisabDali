<?php

namespace App\Modules\TailorMeasures\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M62.02, M62.03 What a tailor's shop sets for itself, kept as
 * businesses.settings "tailoring" over the starting values of
 * config('hisabdali.tailoring.defaults'), and the fixed limits and the
 * starting list that are config only. Keys without a starting value are not
 * kept. Added by hand (batch 37).
 */
final class TailorSettings
{
    private const START = [
        // Measurements go so many months after the last order (or the last measuring).
        'measure_months' => 24,
        // Days of the week nobody works, 0 = Sunday; a proposed day of delivery is never one of them.
        'closed_days' => [],
        // Orders to be delivered on one day at most, before the next day is proposed; 0 = no limit.
        'day_orders' => 0,
        // So many days after a delivery a piece comes back for a fitting without a new charge.
        'fitting_days' => 15,
        // Words on the memo, the owner's own.
        'terms' => '',
        // Rows of the product list of the urgent charge and of work on an order that was called off (TailorItems).
        'items' => [],
    ];

    private const FIXED = [
        'measure_months_range' => [1, 60],
        'fitting_days_range' => [0, 90],
        'keep_measures' => 5,
        'garments_max' => 60,
        'fields_max' => 24,
        'inch_max' => 120,
        'terms_max' => 1000,
        // One order: kinds of clothes, pieces, days ahead.
        'lines_max' => 15,
        'pieces_max' => 100,
        'due_days_max' => 365,
        'per_page' => 30,
        'board_max' => 40,
        // Hours of the morning in which the notice of the day goes.
        'news_hours' => [8, 11],
        'garments' => [],
    ];

    /** Kept, but no choice of a person: not in the change log. */
    private const QUIET = ['items'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::START, (array) config('hisabdali.tailoring.defaults'));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['tailoring'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.tailoring.'.$key, self::FIXED[$key] ?? null);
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

            $saved = array_replace((array) (($row->settings ?? [])['tailoring'] ?? []), $given);
            $row->forceFill(['settings' => ['tailoring' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $flat = fn (array $s) => array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, array_diff_key($s, array_flip(self::QUIET)));
            $changes = Audit::compare($flat($old), $flat(self::of($row)));

            if ($changes !== []) {
                Audit::record('commerce.tailoring.settings.updated', $row, summary: __('tailor_measures.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
