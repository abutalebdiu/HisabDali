<?php

namespace App\Modules\Billing\Support;

/**
 * Admin permission keys of the fee pages (M32.01 to M32.03, M32.09, M32.10,
 * M24.11), in one place. Added by hand; routes and views read them from
 * here. Until batch 10 the admin.settings.* keys stood in for them.
 *
 *  - looking: Super, Operations, Rollout, Finance;
 *  - changing settings, plans, add-ons and trials: Super, Finance (SRS
 *    platform.billing.settings.update);
 *  - making and cancelling invoices, checking and recording payments: Super,
 *    Finance.
 */
final class BillingAdminKeys
{
    public const VIEW = 'admin.billing.view';

    public const SETTINGS_UPDATE = 'admin.billing.update';

    public const TRIAL_EXTEND = 'admin.billing.update';

    /** Plans and add-ons, and which plan a business is on. */
    public const PLAN_UPDATE = 'admin.billing.update';

    public const INVOICE = 'admin.billing.invoice';
}
