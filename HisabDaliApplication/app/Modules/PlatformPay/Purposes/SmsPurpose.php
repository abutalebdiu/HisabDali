<?php

namespace App\Modules\PlatformPay\Purposes;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\SmsPacks\Support\SmsAdminKeys;
use App\Modules\SmsPurchases\Models\PaymentClaim;
use App\Modules\SmsPurchases\Models\SmsOrder;
use App\Modules\SmsPurchases\Support\SmsOrders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** M32.05 An order of SMS (M32.08): the SMS are in the balance at once. Added by hand (batch 16). */
final class SmsPurpose extends BillPurpose
{
    protected function bills(): Builder
    {
        return SmsOrder::query()->withoutGlobalScope('business');
    }

    protected function rows(Model $bill): Builder
    {
        return PaymentClaim::query()->where('order_id', $bill->getKey());
    }

    protected function isOpen(Model $bill): bool
    {
        return $bill->isAwaiting();
    }

    protected function isPaid(Model $bill): bool
    {
        return $bill->isPaid();
    }

    protected function make(Model $bill, OnlinePayment $payment, string $txn): Model
    {
        return SmsOrders::online($bill, $payment, $txn);
    }

    protected function approve(Model $row, int $paisa): bool
    {
        return SmsOrders::approve($row, $paisa, false, null, null, null);
    }

    protected function rowUrl(Model $row, bool $absolute = true): string
    {
        return route('admin.sms_payments.show', $row, $absolute);
    }

    protected function adminKey(): string
    {
        return SmsAdminKeys::PAYMENT_APPROVE;
    }

    protected function backPath(OnlinePayment $payment, bool $absolute = false): string
    {
        return route('panel.sms_purchases.show', array_filter(['smsOrder' => $payment->about_id, 'business' => $payment->business_id]), $absolute);
    }
}
