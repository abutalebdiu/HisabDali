<?php

namespace App\Modules\PlatformPay\Purposes;

use App\Modules\AiCredits\Models\AiCreditOrder;
use App\Modules\AiCredits\Models\AiCreditPayment;
use App\Modules\AiCredits\Support\AiCreditKeys;
use App\Modules\AiCredits\Support\AiCreditOrders;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** M32.05 An order of AI credit (M32.07): the credit is there at once. Added by hand (batch 16). */
final class AiCreditPurpose extends BillPurpose
{
    protected function bills(): Builder
    {
        return AiCreditOrder::query()->withoutGlobalScope('business');
    }

    protected function rows(Model $bill): Builder
    {
        return AiCreditPayment::query()->where('order_id', $bill->getKey());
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
        return AiCreditOrders::online($bill, $payment, $txn);
    }

    protected function approve(Model $row, int $paisa): bool
    {
        return AiCreditOrders::approve($row, $paisa, false, null, null, null);
    }

    protected function rowUrl(Model $row, bool $absolute = true): string
    {
        return route('admin.ai_credit_payments.show', $row, $absolute);
    }

    protected function adminKey(): string
    {
        return AiCreditKeys::ADMIN_PAYMENT;
    }

    protected function backPath(OnlinePayment $payment, bool $absolute = false): string
    {
        return route('panel.ai_credits.show', array_filter(['aiCreditOrder' => $payment->about_id, 'business' => $payment->business_id]), $absolute);
    }
}
