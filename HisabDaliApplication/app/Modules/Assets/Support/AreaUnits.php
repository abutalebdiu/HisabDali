<?php

namespace App\Modules\Assets\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Support\Display;
use Carbon\Carbon;

/**
 * Land area in the farmer's own unit, kept in শতাংশ (SRS R1 Part 3b
 * M05.02, BR-M33.01-06, FR-M05.02-02/-03/-12). Added by hand.
 *
 *  - factor(): শতাংশ in one unit, in force for the business on a date
 *    (UnitConversion::resolve: business → upazila → district → country);
 *    1 for the base unit শতাংশ; null when no value is set (the unit is then
 *    refused with MSG-M04.03-03);
 *  - options(): area units for the plot form, those without a value marked
 *    so the form can disable them;
 *  - show(): "১.২১ বিঘা (৪০ শতাংশ)" in the business's area_display_unit,
 *    falling back to শতাংশ when that unit has no value (MSG-M05.01-06).
 */
class AreaUnits
{
    /** @var array<string, ?float> factor per business, unit and date, for this request */
    private static array $cache = [];

    public static function base(): string
    {
        return (string) (Unit::query()->where('dimension', 'area')->where('is_base', true)->value('key') ?? 'decimal');
    }

    public static function factor(string $unitKey, ?Business $business, ?string $date = null): ?float
    {
        $date ??= Carbon::now('Asia/Dhaka')->toDateString();
        $cacheKey = ($business?->getKey() ?? '-').'|'.$unitKey.'|'.$date;

        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        $unit = Unit::query()->where('key', $unitKey)->where('dimension', 'area')->first();

        if (! $unit) {
            return self::$cache[$cacheKey] = null;
        }

        if ($unit->is_base) {
            return self::$cache[$cacheKey] = 1.0;
        }

        $row = UnitConversion::resolve($unit, $business, null, $date);

        return self::$cache[$cacheKey] = $row ? (float) $row->factor : null;
    }

    /**
     * Area units in picker order: key => [label, enabled].
     *
     * @return array<string, array{label: string, enabled: bool, factor: ?float}>
     */
    public static function options(?Business $business): array
    {
        $en = app()->getLocale() === 'en';
        $out = [];

        foreach (Unit::query()->where('dimension', 'area')->orderBy('sort')->get() as $unit) {
            $factor = self::factor($unit->key, $business);
            $out[$unit->key] = ['label' => $en ? $unit->name_en : $unit->name_bn, 'enabled' => $factor !== null, 'factor' => $factor];
        }

        return $out;
    }

    /** round₄(value × factor) (FR-M05.02-03). */
    public static function toDecimal(float $value, float $factor): float
    {
        return round($value * $factor, 4);
    }

    /** The business's display unit (area_display_unit) when it has a value, else শতাংশ. */
    public static function displayUnit(?Business $business): string
    {
        $unit = (string) ($business?->setting('area_display_unit') ?: self::base());

        return self::factor($unit, $business) !== null ? $unit : self::base();
    }

    /** True when the business picked a display unit that has no value now (MSG-M05.01-06). */
    public static function displayUnitMissing(?Business $business): bool
    {
        $unit = (string) ($business?->setting('area_display_unit') ?: self::base());

        return self::factor($unit, $business) === null;
    }

    /** "১.২১ বিঘা (৪০ শতাংশ)" or "৪০ শতাংশ" (BR-M05.02-05). */
    public static function show(?float $decimals, ?Business $business): string
    {
        if ($decimals === null) {
            return '—';
        }

        $base = self::base();
        $unit = self::displayUnit($business);
        $baseText = Display::quantity(round($decimals, 4)).' '.self::name($base);

        if ($unit === $base) {
            return $baseText;
        }

        $factor = (float) self::factor($unit, $business);

        return Display::quantity(round($decimals / $factor, 2)).' '.self::name($unit).' ('.$baseText.')';
    }

    /** Short name of an area unit in the page language. */
    public static function name(string $unitKey): string
    {
        $unit = Unit::query()->where('key', $unitKey)->first();

        if (! $unit) {
            return $unitKey;
        }

        return app()->getLocale() === 'en' ? (string) ($unit->symbol_en ?: $unit->name_en) : (string) ($unit->name_bn ?: $unit->symbol_bn);
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
