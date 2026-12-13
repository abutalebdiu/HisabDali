<?php

namespace App\Modules\LocationReports\Support;

use App\Modules\LocationReports\Support\Metrics\BusinessesActive;
use App\Modules\LocationReports\Support\Metrics\BusinessesTotal;
use App\Modules\LocationReports\Support\Metrics\Members;
use App\Support\Modules\Modules;

/**
 * M23.04 The metrics of the platform report (BR-M23.04-02): Core's own three
 * and those other modules declare under "location_metrics" in their
 * reports.php (FR-M23.04-03; stand-in for the M31.01 manifest key). Core
 * names no vertical here: it only reads the declarations. Added by hand.
 *
 * Entry: key, module (the module that must be on for a business), label_bn,
 * label_en, unit (count, area_dec, qty_base_kg), dimension (none, crop,
 * crop_season), provider (a LocationMetric class).
 */
final class LocationMetrics
{
    public const UNITS = ['count', 'area_dec', 'qty_base_kg'];

    public const DIMENSIONS = ['none', 'crop', 'crop_season'];

    /** @var array<string, array>|null */
    private static ?array $all = null;

    /** @return array<string, array> key => entry, Core's first */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $all = [
            'businesses_total' => ['key' => 'businesses_total', 'module' => 'core.report', 'label_bn' => 'নিবন্ধিত ব্যবসা', 'label_en' => 'Registered businesses', 'unit' => 'count', 'dimension' => 'none', 'provider' => BusinessesTotal::class],
            'businesses_active' => ['key' => 'businesses_active', 'module' => 'core.report', 'label_bn' => 'সচল ব্যবসা', 'label_en' => 'Active businesses', 'unit' => 'count', 'dimension' => 'none', 'provider' => BusinessesActive::class],
            'members' => ['key' => 'members', 'module' => 'core.report', 'label_bn' => 'সদস্য', 'label_en' => 'Members', 'unit' => 'count', 'dimension' => 'none', 'provider' => Members::class],
        ];

        foreach (Modules::all() as $path) {
            $file = $path.'/reports.php';

            if (! is_file($file)) {
                continue;
            }

            $declared = (array) ((require $file)['location_metrics'] ?? []);

            foreach ($declared as $entry) {
                if (is_array($entry) && isset($entry['key'], $entry['provider']) && ! isset($all[$entry['key']])) {
                    $all[(string) $entry['key']] = $entry + ['module' => null, 'unit' => 'count', 'dimension' => 'none'];
                }
            }
        }

        return self::$all = $all;
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** Label in the page language. */
    public static function label(string $key): string
    {
        $entry = self::find($key);

        if ($entry === null) {
            return $key;
        }

        return app()->getLocale() === 'en' ? (string) $entry['label_en'] : (string) $entry['label_bn'];
    }

    /**
     * Problems of the declarations (BR-M23.06-02 style): unknown unit or
     * dimension, a provider that is not a LocationMetric, a key that does
     * not start with its module.
     *
     * @return list<string>
     */
    public static function errors(): array
    {
        $errors = [];

        foreach (self::all() as $key => $entry) {
            if (! in_array($entry['unit'], self::UNITS, true)) {
                $errors[] = "{$key}: unknown unit {$entry['unit']}";
            }
            if (! in_array($entry['dimension'], self::DIMENSIONS, true)) {
                $errors[] = "{$key}: unknown dimension {$entry['dimension']}";
            }
            if (! class_exists($entry['provider']) || ! is_subclass_of($entry['provider'], LocationMetric::class)) {
                $errors[] = "{$key}: provider is not a LocationMetric";
            }
            if ($entry['module'] !== 'core.report' && ! str_starts_with($key, (string) $entry['module'].'.')) {
                $errors[] = "{$key}: key does not start with its module {$entry['module']}";
            }
        }

        return $errors;
    }

    public static function flush(): void
    {
        self::$all = null;
    }
}
