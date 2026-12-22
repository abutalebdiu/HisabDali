<?php

namespace App\Modules\OnlinePayments\Purposes;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Modules\PlatformPay\Support\Txns;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\OrderNotices;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Models\ShopOrder;

/** M18.03 A buyer pays an order: each part that waited for the money goes to its seller. Moved out of OnlinePayments in batch 16. Added by hand. */
final class OrderPurpose implements Purpose
{
    public function lock(OnlinePayment $payment): void
    {
        // The whole order first, so that two payments of one order wait for each other.
        ShopOrder::query()->whereKey($payment->shop_order_id)->lockForUpdate()->first();
    }

    public function received(OnlinePayment $payment): int
    {
        // Not money that somebody claimed by hand for a bill of HisabDali's (M32.05).
        Txns::guard($payment);
        $lost = 0;

        foreach (collect($payment->parts)->sortKeys() as $id => $paisa) {
            $part = SellerOrder::query()->withoutGlobalScope('business')->with('business')->whereKey($id)->lockForUpdate()->first();

            if ($part !== null && $part->business !== null && $part->state === SellerOrder::UNPAID && (int) $part->total_paisa === (int) $paisa) {
                Holds::make($part, $payment);
                SellerOrders::paidOnline($part->business, $part);
            } else {
                $lost += (int) $paisa;
                Refunds::owe($payment, $part, (int) $paisa, $part?->paid_at !== null ? 'double' : 'late');
            }
        }

        return $lost;
    }

    public function about(OnlinePayment $payment): string
    {
        return (string) $payment->shopOrder?->number;
    }

    public function backUrl(OnlinePayment $payment): string
    {
        return route('shop.order', $payment->shopOrder->number);
    }

    public function adminUrl(OnlinePayment $payment): ?string
    {
        // One order can have several sellers; the search shows them all.
        return $payment->shopOrder === null ? null : route('admin.shop_orders.index', ['q' => $payment->shopOrder->number]);
    }

    public function mobile(OnlinePayment $payment): string
    {
        return (string) preg_replace('/^\+88/', '', (string) $payment->shopOrder?->buyer_mobile);
    }

    public function tellRefund(PaymentRefund $refund, string $what): void
    {
        if ($refund->order !== null) {
            OrderNotices::toBuyer($refund->order, $what, (string) $refund->getKey());
        }
    }
}
