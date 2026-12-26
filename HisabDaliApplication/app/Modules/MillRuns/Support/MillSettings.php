<?php

namespace App\Modules\MillRuns\Support;

use App\Models\Business;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M61.01 Settings of a rice mill: kept as businesses.settings "rice_mill"
 * (with "does", which MillKinds reads), and limits that are config only
 * (hisabdali.rice_mill). Added by hand (batch 37).
 */
final class MillSettings
{
    private const FIXED = [
        // Above it is a slip of the finger: kilos at one time, sacks of one purchase, percent of moisture, days in the yard.
        'kg_max' => 10000000,
        'sacks_max' => 100000,
        'moisture_max' => 60,
        'days_max' => 60,
        // Kinds of by-products on one form, and earlier runs his average is made of.
        'beside_max' => 12,
        'average_of' => 50,
        // Days ahead that a run can be planned.
        'plan_days' => 60,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.rice_mill.'.$key) ?? self::FIXED[$key];
    }

    /** Kilos he usually takes off a maund (thousandths), to stand in the form; null: nothing stands there. */
    public static function usualOff(Business $b): ?int
    {
        $v = data_get($b->settings, 'rice_mill.off_per_maund');

        return $v === null || $v === '' ? null : Num::parse((string) $v, Num::QTY);
    }

    /** @param list<string> $does @param string|null $off kilos of a maund */
    public static function save(Business $business, array $does, ?string $off): void
    {
        DB::transaction(function () use ($business, $does, $off) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['rice_mill'] = ['does' => array_values(array_intersect(MillKinds::ALL, $does)), 'off_per_maund' => $off] + (array) ($settings['rice_mill'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
