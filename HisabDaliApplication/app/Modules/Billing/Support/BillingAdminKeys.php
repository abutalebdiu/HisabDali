<?php

namespace App\Modules\Billing\Support;

/**
 * Admin permission keys of the fee pages (M32.09, M32.10), in one place.
 * Added by hand.
 *
 * The SRS key is platform.billing.settings.update (Super, Finance). The
 * admin.billing.* keys are not in App\Support\Access\PlatformRoles yet, so
 * the nearest existing keys stand in:
 *
 *  - looking: admin.settings.view (Super, Operations, Rollout, Finance);
 *  - changing settings and extending a trial: admin.settings.update (Super only).
 *
 * When the lead adds the new keys (see the batch report), only the
 * constants below change; routes and views read them from here.
 */
final class BillingAdminKeys
{
    /** Stand-in for admin.billing.view. */
    public const VIEW = 'admin.settings.view';

    /** Stand-in for admin.billing.settings.update (SRS platform.billing.settings.update, Super and Finance). */
    public const SETTINGS_UPDATE = 'admin.settings.update';

    /** Stand-in for admin.billing.trial.extend (Super and Finance). */
    public const TRIAL_EXTEND = 'admin.settings.update';
}
