<?php

namespace App\Modules\AiCredits\Support;

/**
 * Permission keys of the AI credit pages (M32.07), in one place. Added by hand.
 *
 * Admin: the fee keys of batch 10. Looking: Super, Operations, Rollout,
 * Finance; packs, prices, settings, free credit and corrections: Super,
 * Finance; payments: Super, Finance.
 *
 * Business: core.billing.ai_credit.view and .create, owner only to buy (as
 * for SMS, BR-M32.08-03).
 */
final class AiCreditKeys
{
    public const ADMIN_VIEW = 'admin.billing.view';

    public const ADMIN_UPDATE = 'admin.billing.update';

    public const ADMIN_PAYMENT = 'admin.billing.invoice';

    public const VIEW = 'core.billing.ai_credit.view';

    public const BUY = 'core.billing.ai_credit.create';
}
