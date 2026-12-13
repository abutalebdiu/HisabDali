<?php

namespace App\Modules\SmsPacks\Support;

/**
 * Admin permission keys of the SMS pages (M24.12, M32.04), in one place.
 *
 * The SRS keys (§7.9 and §7.11) are platform.billing.price.update (Finance),
 * platform.billing.price.approve (Super), platform.billing.sms_grant.create
 * (Finance, Support), platform.billing.sender_id.approve (Verification) and
 * the payment check. They are not in App\Support\Access\PlatformRoles yet,
 * so the nearest existing keys stand in:
 *
 *  - looking at any SMS page: admin.sms.view (Super, Operations, Finance);
 *  - every change (price, cost, grant, sender ID, payment decision):
 *    admin.settings.update (Super only), the narrowest key that exists.
 *
 * When the lead adds the admin.billing.* keys (see the batch report), only
 * the constants below change; routes and views read them from here.
 */
final class SmsAdminKeys
{
    public const VIEW = 'admin.sms.view';

    /** Stand-in for admin.billing.price.update (SRS platform.billing.price.update). */
    public const PRICE_UPDATE = 'admin.settings.update';

    /** Stand-in for admin.billing.price.approve: save a price below the gateway cost. */
    public const PRICE_APPROVE = 'admin.settings.update';

    /** Stand-in for admin.billing.sms_grant.create. */
    public const GRANT_CREATE = 'admin.settings.update';

    /** Stand-in for admin.billing.sender_id.approve. */
    public const SENDER_ID_APPROVE = 'admin.settings.update';

    /** Stand-in for admin.billing.payment.approve (M32.04). */
    public const PAYMENT_APPROVE = 'admin.settings.update';
}
