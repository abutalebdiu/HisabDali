<?php

namespace App\Modules\Breaches\Support;

use App\Support\Access\Access;
use App\Support\Access\PlatformRoles;

/**
 * M26.08 Permission keys (§7, BR-M26.08-04). Added by hand.
 *
 * STAND-IN: admin.breach.* and admin.data_export.update are not in
 * PlatformRoles yet (shared file; rows given in the batch report). Until
 * they are, each logical key falls back to the existing key held by the
 * same roles today:
 *   view    admin.breach.view    → admin.audit.view       (Super, Operations)
 *   create  admin.breach.create  → admin.user.view        (Super, Operations, Support)
 *   update  admin.breach.update  → admin.user.update      (Super, Operations)
 *   approve admin.breach.approve → admin.settings.update  (Super)
 * Once the real key has roles in PlatformRoles it is used by itself.
 */
final class BreachAccess
{
    public const KEYS = [
        'view' => ['admin.breach.view', 'admin.audit.view'],
        'create' => ['admin.breach.create', 'admin.user.view'],
        'update' => ['admin.breach.update', 'admin.user.update'],
        'approve' => ['admin.breach.approve', 'admin.settings.update'],
        // Emergency actions (BR-M26.08-04); each also needs update and step-up.
        'action.sign_out_users' => ['admin.user.update', 'admin.user.update'],
        'action.sign_out_all' => ['admin.breach.approve', 'admin.settings.update'],
        'action.expire_exports' => ['admin.data_export.update', 'admin.user.update'],
        'action.suspend_business' => ['admin.business.update', 'admin.business.update'],
        'action.module_off' => ['admin.module.update', 'admin.module.update'],
        'action.manual' => ['admin.breach.update', 'admin.user.update'],
    ];

    /** The platform key in force for a logical key. */
    public static function key(string $logical): string
    {
        [$real, $standIn] = self::KEYS[$logical];

        return PlatformRoles::rolesFor($real) !== [] ? $real : $standIn;
    }

    public static function allows(string $logical): bool
    {
        return Access::allows(self::key($logical));
    }

    /** Roles that hold the logical key (for the NTF-34 in-app list). */
    public static function roles(string $logical): array
    {
        return PlatformRoles::rolesFor(self::key($logical));
    }
}
