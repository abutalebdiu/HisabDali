<?php

namespace App\Modules\ModuleRegistry\Support;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M31.03 Settings of a module that the owner chooses (business_modules.settings).
 * The fields are in config business.module_settings: type (bool or int), where
 * the starting value comes from, limits and words. Reader for everybody:
 *
 *     ModuleSettings::get($business, 'M33', 'remind_days')
 *
 * gives the owner's choice, else the starting value. A module that is off
 * keeps its settings (FR-M31.03-04).
 *
 * Added by hand (batch 49).
 */
final class ModuleSettings
{
    /** @return array<string, array<string, mixed>> key => definition */
    public static function fields(string $code): array
    {
        return (array) config('hisabdali.business.module_settings.'.$code, []);
    }

    public static function get(?Business $business, string $code, string $key): bool|int|null
    {
        $field = self::fields($code)[$key] ?? null;

        if ($field === null) {
            return null;
        }

        return self::cast($field, self::chosen($business, $code, $key) ?? config('hisabdali.'.$field['from']));
    }

    /** What the owner chose, null when he never did. */
    public static function chosen(?Business $business, string $code, string $key): mixed
    {
        return $business === null ? null : (ModuleSwitch::settings($business)[$code][$key] ?? null);
    }

    /** @return array<string, bool|int|null> every field with its value now */
    public static function all(Business $business, string $code): array
    {
        return array_map(fn (string $key) => self::get($business, $code, $key), array_combine($keys = array_keys(self::fields($code)), $keys));
    }

    /**
     * @param  array<string, bool|int>  $values  checked against the fields already
     * @return string|null why not: suspended, version
     */
    public static function save(Business $business, string $code, array $values, ?int $version): ?string
    {
        $why = DB::transaction(function () use ($business, $code, $values, $version) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            if ($row->status !== 'active') {
                return 'suspended';
            }

            ModuleSwitch::flush();
            $old = self::all($row, $code);
            $new = array_replace($old, array_intersect_key($values, $old));

            if ($new === $old) {
                return null;
            }
            if ($version !== null && $version !== (int) $row->config_version) {
                return 'version';
            }

            $module = BusinessModule::query()->where('business_id', $row->getKey())->where('module', $code)->firstOrFail();
            $changed = array_filter($new, fn ($v, string $k) => $v !== $old[$k], ARRAY_FILTER_USE_BOTH);
            $module->forceFill(['settings' => array_replace((array) $module->settings, $changed)])->save();
            BusinessModules::raiseVersion($row);

            Audit::record('core.registry.module.settings_updated', $row,
                summary: __('business_modules.audit.settings', ['module' => ModuleCatalog::names()[$code][0] ?? $code], 'bn'),
                changes: array_map(fn (string $k) => [$old[$k], $new[$k]], array_combine($keys = array_keys($changed), $keys)), business: $row);

            return null;
        });

        ModuleSwitch::flush();

        return $why;
    }

    /** "3 days", "Yes". */
    public static function show(array $field, bool|int|null $value): string
    {
        return is_bool($value) ? __('business_modules.'.($value ? 'yes' : 'no'))
            : Display::number($value).(isset($field['unit']) ? ($field['unit'][0] === '%' ? '%' : ' '.self::word($field['unit'])) : '');
    }

    /** @param array{0: string, 1: string} $pair */
    public static function word(array $pair): string
    {
        return $pair[app()->getLocale() === 'en' ? 1 : 0];
    }

    private static function cast(array $field, mixed $value): bool|int
    {
        return $field['type'] === 'bool' ? (bool) $value : (int) $value;
    }
}
