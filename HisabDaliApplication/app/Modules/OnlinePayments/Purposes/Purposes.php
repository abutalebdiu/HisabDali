<?php

namespace App\Modules\OnlinePayments\Purposes;

use App\Modules\AdBoosts\Purposes\AdPurpose;
use App\Modules\AdPackages\Purposes\AdPackagePurpose;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\PlatformPay\Purposes\AiCreditPurpose;
use App\Modules\PlatformPay\Purposes\InvoicePurpose;
use App\Modules\PlatformPay\Purposes\SmsPurpose;
use App\Modules\SafeDeals\Purposes\SafeDealPurpose;
use App\Modules\ServiceBills\Purposes\ServiceBillPurpose;
use App\Modules\ServiceMembers\Purposes\MemberPurpose;
use RuntimeException;

/** What an online payment can be for. Added by hand (batch 16). */
final class Purposes
{
    public const ORDER = 'order';

    /** @var array<string, class-string<Purpose>> */
    public const ALL = [self::ORDER => OrderPurpose::class, 'invoice' => InvoicePurpose::class, 'sms' => SmsPurpose::class, 'ai_credit' => AiCreditPurpose::class, 'ad' => AdPurpose::class, 'ad_package' => AdPackagePurpose::class,
        'service_bill' => ServiceBillPurpose::class, 'service_member' => MemberPurpose::class, 'safe_deal' => SafeDealPurpose::class];

    /** HisabDali's own income: no seller gets any of it. */
    public const OWN = ['invoice', 'sms', 'ai_credit', 'ad', 'ad_package', 'service_member'];

    /** Money of a buyer for a seller, not an order: it waits in Holds as an order's does (M81.09, batch 23). */
    public const FOR_SELLER = ['service_bill'];

    public static function of(OnlinePayment $payment): Purpose
    {
        $class = self::ALL[$payment->purpose] ?? throw new RuntimeException('No such purpose of a payment: '.$payment->purpose);

        return new $class;
    }
}
