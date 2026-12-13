<?php

namespace App\Modules\Notifications\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M22.02 Who gets one event (FR-M22.02-03), resolved when it is sent from
 * the current memberships, roles and module switches. Added by hand.
 *
 *  - No user ids and a business: the active members whose role holds the
 *    type's permission (the Owner holds every key); with no permission in
 *    the catalogue, the owner alone ({ "role": "owner" }).
 *  - User ids and a business: those of them who are active members now;
 *    removed members are left out — except for types marked
 *    allow_non_member (NTF-05 removed from a business, invites, replies),
 *    which reach the named person and are stored with business NULL
 *    (FR-NTF-09).
 *  - No business (platform event): the named users; nobody without ids.
 *  - Only accounts with status active.
 */
final class Audience
{
    /** @return array<string, ?string> user id => business id to store (null for platform rows) */
    public static function resolve(?Business $business, array|string|null $userIds, array $entry): array
    {
        $ids = $userIds === null ? null : array_values(array_unique(array_filter(array_map('strval', (array) $userIds), fn ($id) => Str::isUuid($id))));

        if ($business === null) {
            return $ids === null ? [] : array_fill_keys(self::activeUsers($ids), null);
        }

        $businessId = (string) $business->getKey();

        if ($ids === null) {
            $members = self::holders($business, $entry['permission']);

            return array_fill_keys(self::activeUsers($members), $businessId);
        }

        $members = Membership::withoutGlobalScopes()->where('business_id', $businessId)->where('status', Membership::ACTIVE)
            ->whereIn('user_id', $ids)->pluck('user_id')->map(fn ($id) => (string) $id)->all();

        $out = [];
        foreach (self::activeUsers($ids) as $id) {
            if (in_array($id, $members, true)) {
                $out[$id] = $businessId;
            } elseif ($entry['allow_non_member']) {
                $out[$id] = null;
            }
        }

        return $out;
    }

    /** Is the type's module on for the business (core.* that cannot be switched off always is)? */
    public static function moduleOn(Business $business, ?string $moduleKey): bool
    {
        if ($moduleKey === null || $moduleKey === '') {
            return true;
        }

        return class_exists(ModuleSwitch::class) ? ModuleSwitch::on($business, $moduleKey) : true;
    }

    /** Is this person still an active member of the business? */
    public static function isMember(string $userId, string $businessId): bool
    {
        return Membership::withoutGlobalScopes()->where('business_id', $businessId)->where('user_id', $userId)
            ->where('status', Membership::ACTIVE)->exists();
    }

    /** User ids of active members holding the key; the owner alone when the key is null. @return list<string> */
    private static function holders(Business $business, ?string $permission): array
    {
        $memberships = Membership::withoutGlobalScopes()->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)
            ->whereNotNull('user_id')->with('role')->get(['id', 'user_id', 'role_id']);

        if ($permission === null) {
            $owner = $memberships->first(fn (Membership $m) => $m->role?->key === Role::OWNER || (string) $m->user_id === (string) $business->owner_id);

            return $owner ? [(string) $owner->user_id] : [];
        }

        $allowedRoles = DB::table('role_permissions')->where('permission', $permission)
            ->whereIn('role_id', $memberships->pluck('role_id')->filter()->unique()->values())
            ->pluck('role_id')->map(fn ($id) => (string) $id)->all();

        return $memberships
            ->filter(fn (Membership $m) => $m->role?->key === Role::OWNER || in_array((string) $m->role_id, $allowedRoles, true))
            ->map(fn (Membership $m) => (string) $m->user_id)->unique()->values()->all();
    }

    /** @param list<string> $ids @return list<string> */
    private static function activeUsers(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', $ids)->where('status', 'active')->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
    }
}
