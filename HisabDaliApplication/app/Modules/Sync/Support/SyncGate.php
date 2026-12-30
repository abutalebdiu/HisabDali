<?php

namespace App\Modules\Sync\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Billing\Support\Entitlements;
use App\Modules\Billing\Support\Subscriptions;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Throwable;

/**
 * M31.04 Server enforcement for the sync API and background jobs
 * (SRS R1 Part 2b M31.04, BR-M31.04-01). Added by hand. One place that
 * answers, for a business and a person named by the caller (a push may
 * carry another business than the one open in the panel):
 *
 *     SyncGate::check($b, $u, 'agri.harvest', 'agri.harvest.harvest.create', write: true);
 *     // null = go on, else the first failing code, in the SRS order:
 *     // UNAUTHENTICATED → NOT_FOUND (not a member) → MODULE_DISABLED →
 *     // BUSINESS_SUSPENDED / BUSINESS_LIMITED (writes) → FORBIDDEN
 *
 * Agent D's SyncAccess::allows() answers one key the same way; this class
 * adds the module, the business state and "any of these keys".
 */
final class SyncGate
{
    /** @var array<string, list<string>|null> */
    private static array $keys = [];

    /** @var array<string, Membership|null> */
    private static array $members = [];

    public static function membership(Business $b, User $u): ?Membership
    {
        $cacheKey = $b->getKey().':'.$u->getKey();

        if (! array_key_exists($cacheKey, self::$members)) {
            self::$members[$cacheKey] = Membership::withoutGlobalScopes()
                ->where('business_id', $b->getKey())
                ->where('user_id', $u->getKey())
                ->where('status', Membership::ACTIVE)
                ->with('role')
                ->first();
        }

        return self::$members[$cacheKey];
    }

    /** The member's permission keys; null when not an active member. @return list<string>|null */
    public static function keys(Business $b, User $u): ?array
    {
        $cacheKey = $b->getKey().':'.$u->getKey();

        if (! array_key_exists($cacheKey, self::$keys)) {
            $membership = self::membership($b, $u);
            self::$keys[$cacheKey] = $membership === null ? null : ($membership->role ? array_values($membership->role->permissionKeys()) : []);
        }

        return self::$keys[$cacheKey];
    }

    public static function isOwner(Business $b, User $u): bool
    {
        return (string) $b->owner_id === (string) $u->getKey();
    }

    /** null = any member; a list = any one of them. @param  string|list<string>|null  $permission */
    public static function allows(Business $b, User $u, string|array|null $permission): bool
    {
        $keys = self::keys($b, $u);

        if ($keys === null) {
            return false;
        }

        if ($permission === null || $permission === [] || $permission === '') {
            return true;
        }

        $open = CurrentBusiness::id() === $b->getKey() && (string) auth()->id() === (string) $u->getKey();

        foreach ((array) $permission as $key) {
            if ($open ? Access::allows((string) $key) : (in_array((string) $key, $keys, true) && Entitlements::permits($b, (string) $key))) {
                return true;
            }
        }

        return false;
    }

    /** Module switched on for the business and reaching it (stage, pilot district or chosen for the pilot: M31.01, M24.10). */
    public static function moduleOn(Business $b, ?string $moduleKey): bool
    {
        if ($moduleKey === null || $moduleKey === '') {
            return true;
        }

        if (! ModuleSwitch::on($b, $moduleKey)) {
            return false;
        }

        $code = ModuleSwitch::code($moduleKey);

        try {
            return $code === null || ModuleCatalog::reachesBusiness($code, $b);
        } catch (Throwable) {
            return true;
        }
    }

    /** Free plan limit reached (M32 BR-M32.10): reads go on, the panel blocks writes. */
    public static function limited(Business $b): bool
    {
        try {
            return class_exists(Subscriptions::class) && Subscriptions::limited($b);
        } catch (Throwable) {
            return false;
        }
    }

    /** Code that stops a write for the business state, or null. */
    public static function writeBlock(Business $b): ?string
    {
        if (in_array($b->status, ['suspended', 'closed'], true)) {
            return SyncErrors::BUSINESS_SUSPENDED;
        }

        // FR-M31.04-11 hook: a limited business keeps syncing what it typed
        // offline unless the platform says otherwise (sync.block_push_when_limited).
        if (SyncSettings::get('block_push_when_limited') && self::limited($b)) {
            return SyncErrors::BUSINESS_LIMITED;
        }

        return null;
    }

    /**
     * BR-M31.04-01, in order. $u null = not signed in.
     *
     * @param  string|list<string>|null  $permission
     */
    public static function check(Business $b, ?User $u, ?string $moduleKey, string|array|null $permission, bool $write = false): ?string
    {
        if ($u === null) {
            return SyncErrors::UNAUTHENTICATED;
        }

        // Not a member: the business does not exist for this person.
        if (self::keys($b, $u) === null) {
            return SyncErrors::NOT_FOUND;
        }

        if (! self::moduleOn($b, $moduleKey)) {
            return SyncErrors::MODULE_DISABLED;
        }

        if ($write && ($block = self::writeBlock($b)) !== null) {
            return $block;
        }

        return self::allows($b, $u, $permission) ? null : SyncErrors::FORBIDDEN;
    }

    /** Module key of a permission key: 'agri.crop_cycle.cycle.view' → 'agri.crop_cycle'. */
    public static function moduleOfKey(string $permission): string
    {
        $parts = explode('.', $permission);

        return count($parts) >= 2 ? $parts[0].'.'.$parts[1] : $permission;
    }

    public static function flush(): void
    {
        self::$keys = [];
        self::$members = [];
        SyncAccess::flush();
        Access::flush();
    }
}
