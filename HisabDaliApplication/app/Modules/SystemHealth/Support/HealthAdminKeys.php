<?php

namespace App\Modules\SystemHealth\Support;

/**
 * Admin permission keys of the system health pages (M26.02, M26.03), in
 * one place. Added by hand.
 *
 * The SRS keys (admin.monitoring.view/update, admin.backup.view/update/
 * approve) are not in App\Support\Access\PlatformRoles yet, so the nearest
 * existing keys stand in (same roles where possible):
 *
 *  - admin.monitoring.view (Super, Operations, Support, Rollout, Finance) → admin.report.view
 *    (Super, Operations, Rollout, Finance: Support cannot see the page until the new key exists);
 *  - admin.monitoring.update (Super, Operations) → admin.user.update (Super, Operations);
 *  - admin.backup.view (Super, Operations) → admin.audit.view (Super, Operations);
 *  - admin.backup.update (Super, Operations) → admin.user.update (Super, Operations);
 *  - admin.backup.approve (Super, step-up) → admin.settings.update (Super only);
 *  - monitor.* settings: admin.setting.update with step-up (SRS) → admin.settings.update (Super only).
 *
 * When the lead adds the new keys (see the batch report), only the
 * constants below change; routes and views read them from here.
 */
final class HealthAdminKeys
{
    public const MONITORING_VIEW = 'admin.report.view';

    public const MONITORING_UPDATE = 'admin.user.update';

    public const BACKUP_VIEW = 'admin.audit.view';

    public const BACKUP_UPDATE = 'admin.user.update';

    public const BACKUP_APPROVE = 'admin.settings.update';

    public const SETTINGS_UPDATE = 'admin.settings.update';
}
