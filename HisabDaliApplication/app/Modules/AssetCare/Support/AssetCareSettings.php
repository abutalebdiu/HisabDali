<?php

namespace App\Modules\AssetCare\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\Assets\Support\AssetTypes;
use App\Modules\Ledger\Support\ChartTemplates;
use Illuminate\Support\Carbon;

/** M33.03, M33.04 Settings from config('hisabdali.asset_care.*'), with these values when one is not there. Added by hand (batch 21). */
final class AssetCareSettings
{
    private const DEFAULTS = [
        'service_types' => ['vehicle', 'machine', 'equipment', 'building', 'store', 'pond', 'other'],
        'holder_types' => ['vehicle', 'machine', 'equipment', 'building', 'store', 'animal_group', 'pond', 'other'],
        'meter' => ['vehicle' => 'km', 'machine' => 'hour', 'equipment' => 'hour'],
        'suggest' => [],
        'remind_days' => 3,
        'remind_days_max' => 60,
        'every_max' => ['day' => 730, 'week' => 104, 'month' => 120],
        'run_max' => 1000000,
        'value_max' => 99999999,
        'most_a_day' => ['km' => 1500, 'hour' => 24],
        'average_days' => 90,
        'average_least_days' => 7,
        'repair_accounts' => ['farm' => '5190', '*' => '5160'],
        'plans_max' => 30,
        'give_ahead_hours' => 24,
        'back_years' => 10,
        'people_max' => 300,
        'reason' => [3, 200],
        'job_time' => '07:05',
        'per_page' => 25,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.asset_care.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    public static function takesService(Asset $asset): bool
    {
        return in_array($asset->asset_type, (array) self::get('service_types'), true);
    }

    public static function takesHolder(Asset $asset): bool
    {
        return in_array($asset->asset_type, (array) self::get('holder_types'), true);
    }

    /** Asset types of the setting that the business uses or has: key => name. @return array<string, string> */
    public static function types(string $key, ?Business $business): array
    {
        return array_intersect_key(AssetTypes::present($business), array_flip((array) self::get($key)));
    }

    /** What the meter of this asset counts when nobody wrote anything yet: km, hour or null. */
    public static function meterOf(Asset $asset): ?string
    {
        $kind = ((array) self::get('meter'))[$asset->asset_type] ?? null;

        return in_array($kind, AssetReading::KINDS, true) ? $kind : null;
    }

    /** Code of the expense heading for repairs in this business's chart. */
    public static function repairCode(Business $business): string
    {
        $codes = (array) self::get('repair_accounts');

        return (string) ($codes[ChartTemplates::templateFor($business->type)] ?? $codes['*'] ?? '5160');
    }

    /**
     * Usual services of a type, to start a plan from: key => [name, every_n, every_unit, every_run, run_kind].
     *
     * @return array<string, array{name: string, every_n: ?int, every_unit: ?string, every_run: ?int, run_kind: ?string}>
     */
    public static function suggestions(string $type): array
    {
        $out = [];

        foreach ((array) (((array) self::get('suggest'))[$type] ?? []) as $key => [$n, $unit, $run, $kind]) {
            $out[(string) $key] = ['name' => (string) __('asset_care.suggest.'.$key), 'every_n' => $n, 'every_unit' => $unit, 'every_run' => $run, 'run_kind' => $kind];
        }

        return $out;
    }
}
