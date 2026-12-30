<?php

namespace App\Modules\PlatformPay\Support;

use App\Modules\AiCredits\Support\AiCreditOrders;
use App\Modules\BigListings\Support\BigFees;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\Commission\Support\SellerPayments;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\SmsPurchases\Support\SmsOrders;

/**
 * M32.05 One transaction ID pays for one thing, typed by hand or told by the
 * payment company. Somebody who paid online and never came back could else
 * send the same ID by hand for another bill. Added by hand (batch 16).
 */
final class Txns
{
    /** Hand-typed IDs are capitals without spaces (SmsOrders::cleanTxn). */
    public static function clean(?string $txn): string
    {
        return SmsOrders::cleanTxn((string) $txn);
    }

    /** The online payment that has this ID, whatever became of it. */
    public static function online(string $txn, ?string $exceptId = null): ?OnlinePayment
    {
        return OnlinePayment::query()->whereRaw('upper(txn_id) = ?', [mb_strtoupper($txn)])->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->first();
    }

    public static function usedByHand(string $gateway, string $txn): bool
    {
        // Money of a card can have been claimed as a bank transfer.
        foreach ($gateway === 'card' ? ['card', 'bank'] : [$gateway] as $method) {
            if (InvoicePayments::usedHere($method, $txn) || SmsOrders::usedHere($method, $txn) || AiCreditOrders::usedHere($method, $txn) || SellerPayments::usedHere($method, $txn) || BigFees::usedHere($method, $txn) || \App\Modules\Featured\Support\FeaturedListings::usedHere($method, $txn) || \App\Modules\AdBoosts\Support\AdOrders::usedHere($method, $txn) || \App\Modules\AdPackages\Support\AdPackageOrders::usedHere($method, $txn) || \App\Modules\ServiceMembers\Support\MemberOrders::usedHere($method, $txn)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Before the money of an online payment counts. An admin who has looked
     * and accepted it is believed.
     *
     * @throws TxnUsed
     */
    public static function guard(OnlinePayment $payment): void
    {
        if ($payment->decided_by === null && self::usedByHand($payment->gateway, self::clean($payment->txn_id))) {
            throw new TxnUsed((string) $payment->number);
        }
    }
}
