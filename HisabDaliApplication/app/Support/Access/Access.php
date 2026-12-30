<?php

namespace App\Support\Access;

use App\Models\User;
use App\Modules\Billing\Support\Entitlements;
use App\Modules\ModuleRegistry\Support\BusinessModules;
use Illuminate\Support\Facades\Auth;

/**
 * One question for the whole app: may the signed-in person do this here?
 *
 *  - admin.* keys: the person signed in to the admin panel (guard "admin")
 *    and the keys of their platform roles (PlatformRoles). Admin rights
 *    never apply in the business panel (FR-M24.01-14).
 *  - every other key: the person's membership in the business open in the
 *    panel. The Owner holds every key (FR-M02.03-03); other roles hold the
 *    keys ticked in the role editor.
 *
 * Used by the "permission" route middleware and @allowed in Blade. Hiding a
 * button is only a convenience; the route check is the protection
 * (FR-M02.03-R07).
 */
class Access
{
    /** @var array<string, list<string>> keys per membership or admin, for this request */
    private static array $cache = [];

    public static function allows(string $key): bool
    {
        return str_starts_with($key, 'admin.') ? self::adminAllows($key) : self::businessAllows($key);
    }

    /** True when every key is allowed. */
    public static function allowsAll(array $keys): bool
    {
        foreach ($keys as $key) {
            if (! self::allows($key)) {
                return false;
            }
        }

        return true;
    }

    /** True when any key is allowed, for menu groups. */
    public static function allowsAny(array $keys): bool
    {
        foreach ($keys as $key) {
            if (self::allows($key)) {
                return true;
            }
        }

        return false;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    private static function adminAllows(string $key): bool
    {
        /** @var User|null $user */
        $user = Auth::guard('admin')->user();

        if (! $user || ! $user->isPlatformAdmin()) {
            return false;
        }

        $cacheKey = 'admin:'.$user->getKey();
        self::$cache[$cacheKey] ??= $user->platformAdmin->permissionKeys();

        return in_array($key, self::$cache[$cacheKey], true);
    }

    /**
     * The person's right to what is written already (the vouchers and papers in the books): the role and the plan, and
     * not whether the module that wrote it is on now. Switching a module off takes its own pages away, never a figure
     * out of the books (M31.03, batch 49).
     */
    public static function holds(string $key): bool
    {
        $membership = CurrentBusiness::membership();

        if (! $membership || $membership->status !== 'active' || ! $membership->role) {
            return false;
        }

        $cacheKey = 'member:'.$membership->getKey();
        self::$cache[$cacheKey] ??= $membership->role->permissionKeys();

        // Batch 10 (M32.01): the role first, then what the business's plan opens. Always true while the fee system is off.
        return in_array($key, self::$cache[$cacheKey], true) && Entitlements::permits(CurrentBusiness::get(), $key);
    }

    /** Batch 49 (M31.03): and the module behind the key must not be off here; that is what takes its links and menu lines away. */
    private static function businessAllows(string $key): bool
    {
        return self::holds($key) && BusinessModules::closedBy(CurrentBusiness::get(), $key) === null;
    }

    /** The person's role allows it but the business's plan does not (for the message on the refused page). */
    public static function blockedByPlan(string $key): bool
    {
        return ! str_starts_with($key, 'admin.')
            && ! self::businessAllows($key)
            && ! Entitlements::permits(CurrentBusiness::get(), $key)
            && in_array($key, CurrentBusiness::membership()?->role?->permissionKeys() ?? [], true);
    }
}
