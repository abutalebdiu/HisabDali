<?php

namespace App\Modules\AdBoosts\Purposes;

use App\Modules\AdBoosts\Models\AdOrder;
use App\Modules\AdBoosts\Models\AdOrderPayment;
use App\Modules\AdBoosts\Support\AdBoostException;
use App\Modules\AdBoosts\Support\AdOrders;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdNotices;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\PlatformPay\Purposes\BillPurpose;
use App\Modules\PlatformPay\Support\OwnPayments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** M80.11 Something bought for an ad, paid online by a person, who needs no business: it starts at once. Added by hand (batch 20). */
final class AdPurpose extends BillPurpose
{
    /** The ad's row first: approving an ad takes it before its orders too. */
    public function lock(OnlinePayment $payment): void
    {
        $adId = AdOrder::query()->whereKey($payment->about_id)->value('ad_id');
        $adId === null || Ad::query()->whereKey($adId)->lockForUpdate()->first();
        parent::lock($payment);
    }

    protected function bills(): Builder
    {
        return AdOrder::query();
    }

    protected function rows(Model $bill): Builder
    {
        return AdOrderPayment::query()->where('order_id', $bill->getKey());
    }

    protected function isOpen(Model $bill): bool
    {
        return $bill->isOpen();
    }

    protected function isPaid(Model $bill): bool
    {
        return $bill->isPaid();
    }

    protected function make(Model $bill, OnlinePayment $payment, string $txn): Model
    {
        return AdOrders::online($bill, $payment, $txn);
    }

    protected function approve(Model $row, int $paisa): bool
    {
        try {
            AdOrders::approve($row, $paisa, null, null, null);
        } catch (AdBoostException) {
            return false;
        }

        return true;
    }

    protected function rowUrl(Model $row, bool $absolute = true): string
    {
        return route('admin.ad_orders.show', $row->order_id, $absolute);
    }

    protected function adminKey(): string
    {
        return 'admin.ad_order.update';
    }

    protected function backPath(OnlinePayment $payment, bool $absolute = false): string
    {
        return route('account.ad_orders.show', $payment->about_id, $absolute);
    }

    /** The payer may have no business, so not the notice of business bills. */
    public function tellRefund(PaymentRefund $refund, string $what): void
    {
        $payment = $refund->payment;

        if ($payment->user_id !== null) {
            // The Bangla words take :amount, the English ones :amount_en.
            AdNotices::tell((string) $payment->user_id, 'ad_boosts.notice.'.$what, ['number' => $this->about($payment), 'amount' => OwnPayments::money((int) $refund->amount_paisa, 'bn'), 'amount_en' => OwnPayments::money((int) $refund->amount_paisa, 'en')],
                $what.':'.$refund->getKey(), $this->backPath($payment));
        }
    }
}
