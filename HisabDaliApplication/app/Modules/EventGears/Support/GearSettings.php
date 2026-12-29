<?php

namespace App\Modules\EventGears\Support;

use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M68.05 Limits of the pages of a decorator's things and their hires: config
 * hisabdali.event_gears over these. No rent, worth or deposit is proposed by
 * the software. The services a bill is made of are kept in businesses.settings
 * "event_gears". Added by hand (batch 41).
 */
final class GearSettings
{
    private const DEFAULTS = [
        'per_page' => 30,
        // Days of the strip on the page of things.
        'strip_days' => 14,
        // Things in use at most, most of one thing, most taka of one price.
        'gears_max' => 200,
        'qty_max' => 1000000,
        'rate_max' => 10000000,
        // How far ahead and back a hire can be written, and its longest time in days.
        'ahead_days' => 1100,
        'back_days' => 60,
        'days_max' => 365,
        'news_hours' => [7, 11],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.event_gears.'.$key) ?? self::DEFAULTS[$key] ?? null;
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** @return array<string, string> kind of service => item id */
    public static function items(Business $business): array
    {
        $saved = is_array($business->settings) ? (array) ($business->settings['event_gears'] ?? []) : [];

        return (array) ($saved['items'] ?? []);
    }

    /** @param array<string, string> $items */
    public static function saveItems(Business $business, array $items): void
    {
        DB::transaction(function () use ($business, $items) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['event_gears'] = ['items' => $items + self::items($row)] + (array) ($settings['event_gears'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }
}
