<?php

namespace App\Modules\OnlinePayments\Support;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\OrderNotices;
use App\Modules\Settings\ShopRules;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M18.04 Money that must go back to a buyer who paid online. It is written
 * down as due at once; an admin has the provider send it and writes the
 * provider's reference here. Sending it through the gateway by itself is
 * M18.06. Added by hand (batch 15).
 */
final class Refunds
{
    /**
     * Inside the step that made it necessary.
     *
     * @param  string  $reason  called_off, came_back, less, returned, late (paid after the order was called off), double, refused (an admin did not accept it)
     */
    public static function owe(OnlinePayment $payment, ?SellerOrder $order, int $paisa, string $reason): ?PaymentRefund
    {
        if ($paisa < 1) {
            return null;
        }

        $refund = new PaymentRefund;
        $refund->forceFill([
            'online_payment_id' => $payment->getKey(), 'seller_order_id' => $order?->getKey(), 'amount_paisa' => $paisa, 'reason' => $reason,
            'due_by' => now()->addHours((int) ShopRules::get('refund_hours')),
        ])->save();

        if ($order !== null) {
            DB::afterCommit(fn () => OrderNotices::toBuyer($order, 'refund_due', (string) $refund->getKey()));
        }

        return $refund;
    }

    /** @throws OnlinePaymentException refund_done */
    public static function done(PaymentRefund $refund, string $reference, string $sentOn, ?string $adminId): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $reference, $sentOn, $adminId) {
            $row = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->getKey());

            if ($row->state === PaymentRefund::DONE) {
                throw new OnlinePaymentException('refund_done');
            }

            $row->forceFill(['state' => PaymentRefund::DONE, 'reference' => $reference, 'sent_on' => $sentOn, 'done_at' => now(), 'done_by' => $adminId])->save();
            Audit::record('platform.online_payment.refunded', $row, summary: __('online_payment.audit.refunded', ['number' => $row->auditLabel()], 'bn'),
                meta: ['amount_paisa' => $row->amount_paisa, 'reference' => $reference], business: $row->order?->business_id === null ? false : (string) $row->order->business_id);

            if ($row->order !== null) {
                DB::afterCommit(fn () => OrderNotices::toBuyer($row->order, 'refunded', (string) $row->getKey()));
            }

            return $row;
        });
    }
}
