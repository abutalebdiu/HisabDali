<?php

namespace App\Modules\Assets\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\EntityType;
use App\Support\Fields\CustomFields;
use Illuminate\Support\Collection;

/**
 * M33.01 Asset types (SRS Part 3a M33.01, Part 1 §5.6): the active types of
 * entity_types 'asset' (land, machine, store, pond, and the batch 3 ones
 * added by AssetTypeSeeder), with their allowed ownerships, code prefix and
 * the permission keys of the screens that own them. Added by hand.
 *
 * Rights per type (FR-M33.01-01): land plots use the Farm module's keys
 * (agri.farm.plot.*), every other type the asset register's own keys
 * (core.asset.asset.*). [Stand-in: the SRS gives machines agri.labor.machine.*
 * and stores core.inventory.store.*; those screens are not part of this
 * module.]
 */
class AssetTypes
{
    /** @var array<string, EntityType>|null */
    private static ?array $types = null;

    /**
     * Active asset types in menu order, key => EntityType (or null when
     * entity_types has no row and the contract list is used).
     *
     * @return array<string, EntityType|null>
     */
    public static function all(): array
    {
        if (self::$types === null) {
            try {
                self::$types = EntityType::query()->platform()->active()
                    ->where('entity', 'asset')->orderBy('sort')->get()
                    ->keyBy('type_key')->all();
            } catch (\Throwable) {
                self::$types = [];
            }
        }

        if (self::$types === []) {
            return array_fill_keys(Asset::TYPES, null);
        }

        return self::$types;
    }

    /** Type keys a business may use: the module of the type is on (FR-M31.03), M33's own types always, with their names. @return array<string, string> key => name */
    public static function forBusiness(?Business $business): array
    {
        $on = $business ? CustomFields::modulesOn($business) : [];
        $keys = [];

        foreach (self::all() as $key => $type) {
            $module = $type?->module_key;

            // An animal is of M30, and of M57, M58 and M59, which stand on it (batches 35, 36), and M85 (batch 47).
            if ($business === null || $module === null || $module === 'M33' || in_array($module, $on, true) || ($module === 'M30' && array_intersect(['M57', 'M58', 'M59', 'M85'], $on) !== [])) {
                $keys[(string) $key] = self::label((string) $key);
            }
        }

        return $keys;
    }

    /**
     * Those a business may use and those it has already, for lists and choices of what is there: a pump stays in the
     * register when the module of machines is switched off later (batch 49).
     *
     * @return array<string, string> key => name
     */
    public static function present(?Business $business): array
    {
        $usable = self::forBusiness($business);
        $there = $business === null ? [] : Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->distinct()->pluck('asset_type')->all();

        return $usable + array_combine($more = array_values(array_diff($there, array_keys($usable))), array_map(self::label(...), $more));
    }

    public static function exists(string $type): bool
    {
        return array_key_exists($type, self::all());
    }

    public static function label(?string $type): string
    {
        if ($type === null || $type === '') {
            return '';
        }

        $row = self::all()[$type] ?? null;

        if ($row) {
            return $row->label();
        }

        $key = 'assets.types.'.$type;

        return __($key) !== $key ? __($key) : $type;
    }

    /** Ownerships allowed for a type (BR-M33.01-02): entity_types.rules.ownerships, else config. @return list<string> */
    public static function ownerships(string $type): array
    {
        // A type that is made on the page of its own module (a flat, a unit to let) has no row here.
        $fromRules = (self::all()[$type] ?? null)?->rule('ownerships');

        if (is_array($fromRules) && $fromRules !== []) {
            return array_values(array_intersect($fromRules, Asset::OWNERSHIPS));
        }

        $map = (array) config('hisabdali.assets.ownerships');

        return array_values($map[$type] ?? $map['*'] ?? ['own']);
    }

    /** Code prefix of a type: PL land, MC machine ... (BR-M33.01-01). */
    public static function prefix(string $type): string
    {
        $prefixes = (array) config('hisabdali.assets.code_prefixes');

        return (string) ($prefixes[$type] ?? $prefixes['*'] ?? 'AS');
    }

    /** Permission key of an action (view, create, update, delete, export) on a type. */
    public static function permission(string $type, string $action): string
    {
        return $type === 'land' ? 'agri.farm.plot.'.$action : 'core.asset.asset.'.$action;
    }

    /** Party role a counterparty is given for this ownership (BR-M33.01-03): landlord or supplier. */
    public static function counterpartyRole(string $ownership): ?string
    {
        return ((array) config('hisabdali.assets.counterparty_roles'))[$ownership] ?? null;
    }

    /**
     * The type fields to draw and check (M31.06). Land drops the four
     * fields kept in columns (area_value, area_unit) or worked out by the
     * server (area_dec, area_factor are system fields anyway).
     *
     * @return Collection<string, \App\Models\FieldDefinition>
     */
    public static function fields(string $type, ?Business $business): Collection
    {
        $defs = $business ? CustomFields::forBusiness('asset/'.$type, $business) : CustomFields::forType('asset/'.$type);

        return $defs->except(['area_value', 'area_unit']);
    }

    /** Forget the types kept for this request (tests, after the seeder). */
    public static function flush(): void
    {
        self::$types = null;
    }
}
