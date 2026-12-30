<?php

namespace App\Modules\ModuleRegistry\Support;

use App\Models\Business;
use App\Models\Role;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Permissions;

/**
 * M31.03 A business that is older than a module has roles that do not know the
 * module's keys. When the owner switches the module on, the same page offers
 * to give the manager, data entry and viewer roles the keys a new business
 * would give them (Permissions::templates). Nothing is given without the tick,
 * nothing is ever taken away, and roles the owner made are left alone.
 *
 * Added by hand (batch 49).
 */
final class ModuleRights
{
    /**
     * @param  list<string>  $codes
     * @return array<string, array{role: Role, keys: list<string>}> template key => the role and the keys it lacks
     */
    public static function missing(Business $business, array $codes): array
    {
        $wanted = self::keysOf($codes);

        if ($wanted === []) {
            return [];
        }

        $templates = Permissions::templates();
        $out = [];

        $roles = Role::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('is_system', true)
            ->whereIn('key', Permissions::TEMPLATE_ROLES)->with('permissions')->get();

        foreach ($roles as $role) {
            $keys = array_values(array_diff(array_intersect($templates[$role->key], $wanted), $role->permissions->pluck('permission')->all()));

            if ($keys !== []) {
                $out[$role->key] = ['role' => $role, 'keys' => $keys];
            }
        }

        return $out;
    }

    /** @param list<string> $codes @return array<string, array{0: null, 1: list<string>}> what was given, for the audit row */
    public static function give(Business $business, array $codes): array
    {
        $given = [];

        foreach (self::missing($business, $codes) as $key => ['role' => $role, 'keys' => $keys]) {
            $role->permissions()->createMany(array_map(fn (string $k) => ['permission' => $k], $keys));
            $given['role_'.$key] = [null, $keys];
        }

        return $given;
    }

    /** Permission keys of these modules. @param list<string> $codes @return list<string> */
    public static function keysOf(array $codes): array
    {
        $keys = [];

        foreach (Permissions::catalogue() as $module => $group) {
            if (in_array(ModuleSwitch::code($module), $codes, true)) {
                $keys = [...$keys, ...array_keys($group['permissions'])];
            }
        }

        return $keys;
    }
}
