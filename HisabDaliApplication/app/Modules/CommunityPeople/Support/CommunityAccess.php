<?php

namespace App\Modules\CommunityPeople\Support;

use App\Models\Business;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;

/**
 * Pages that a mosque (M48), an association (M49), a building (M50) and a
 * club (M51) share: committees, meetings, funds, projects. Each module has
 * its own permissions of the same ending, and only the one of a module that
 * is on in the open business counts.
 *
 *     Route::middleware(CommunityAccess::gate('committee.manage'))   // module:... and permission:...
 *     CommunityAccess::allows('committee.manage')
 *
 * Added by hand (batch 31).
 */
final class CommunityAccess
{
    /** module => where its permissions begin */
    public const MODULES = ['M48' => 'community.mosque', 'M49' => 'community.association', 'M50' => 'community.building', 'M51' => 'community.club'];

    /** Modules that share one of the parts and must be named by it: a school or madrasa (M73) has funds (Funds::MODULES), but no committees, meetings, people or works (batch 43). */
    public const NAMED = ['M73' => 'education.school'];

    /** The middleware of a route. @param list<string>|null $modules only some of them @return list<string> */
    public static function gate(string $ending, ?array $modules = null): array
    {
        $modules ??= array_keys(self::MODULES);

        return ['module:'.implode(',', $modules), 'community:'.$ending.','.implode(',', $modules)];
    }

    public static function allows(string $ending, ?array $modules = null): bool
    {
        return Access::allowsAny(self::keys($ending, $modules));
    }

    /** The permission that counts here (the first one held, else the first of a module that is on); for menus and links. */
    public static function key(string $ending, ?array $modules = null): string
    {
        $keys = self::keys($ending, $modules);

        return array_values(array_filter($keys, Access::allows(...)))[0] ?? $keys[0] ?? 'community.none';
    }

    /** @return list<string> permissions of the modules that are on in the open business */
    public static function keys(string $ending, ?array $modules = null): array
    {
        $business = CurrentBusiness::get();
        $of = $modules === null ? self::MODULES : array_intersect_key(self::MODULES + self::NAMED, array_flip($modules));
        $on = $business === null ? [] : array_intersect_key($of, array_flip($business->enabledModules()));

        return array_values(array_map(fn (string $start) => $start.'.'.$ending, $on));
    }

    /** Where the permissions, audit keys and notices of a business begin ("community.association"): of the first of the modules that is on; also without an open business (M49.06). */
    public static function start(Business $business, ?array $modules = null): string
    {
        $on = array_intersect_key(self::MODULES, array_flip($modules ?? array_keys(self::MODULES)), array_flip($business->enabledModules()));

        return array_values($on)[0] ?? 'community.association';
    }

    /** One of the four modules is on. */
    public static function on(Business $business, ?array $modules = null): bool
    {
        return array_intersect($modules ?? array_keys(self::MODULES), $business->enabledModules()) !== [];
    }
}
