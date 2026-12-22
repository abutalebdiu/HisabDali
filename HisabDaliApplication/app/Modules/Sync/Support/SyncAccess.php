<?php

namespace App\Modules\Sync\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Billing\Support\Entitlements;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;

/**
 * May this person do this in this business? For the sync code, which names
 * the business and the person itself (a push may carry another business
 * than the one open in the panel). Added by hand. Same answer as
 * App\Support\Access\Access for the open business: an active membership,
 * the Owner holds every key (FR-M02.03-03).
 */
final class SyncAccess
{
    /** @var array<string, list<string>|null> */
    private static array $cache = [];

    public static function allows(Business $b, User $u, string $key): bool
    {
        if (CurrentBusiness::id() === $b->getKey() && CurrentBusiness::membership()?->user_id === $u->getKey()) {
            return Access::allows($key);
        }

        $cacheKey = $b->getKey().':'.$u->getKey();

        if (! array_key_exists($cacheKey, self::$cache)) {
            $membership = Membership::withoutGlobalScopes()
                ->where('business_id', $b->getKey())
                ->where('user_id', $u->getKey())
                ->where('status', Membership::ACTIVE)
                ->with('role')
                ->first();

            self::$cache[$cacheKey] = $membership?->role ? $membership->role->permissionKeys() : null;
        }

        // Batch 10 (M32.01): what this business's plan opens counts here too.
        return in_array($key, self::$cache[$cacheKey] ?? [], true) && Entitlements::permits($b, $key);
    }

    /** Is this person the Owner of this business? */
    public static function isOwner(Business $b, User $u): bool
    {
        return (string) $b->owner_id === (string) $u->getKey();
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
