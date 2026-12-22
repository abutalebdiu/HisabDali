<?php

namespace App\Modules\PlatformPay\Purposes;

use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\Billing\Support\BillingAdminKeys;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** M32.05 The fee invoice of an owner (M32.03): paid, and every business on it active, at once. Added by hand (batch 16). */
final class InvoicePurpose extends BillPurpose
{
    protected function bills(): Builder
    {
        return PlatformInvoice::query();
    }

    protected function rows(Model $bill): Builder
    {
        return InvoicePayment::query()->where('invoice_id', $bill->getKey());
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
        return InvoicePayments::online($bill, $payment, $txn);
    }

    protected function approve(Model $row, int $paisa): bool
    {
        return InvoicePayments::approve($row, $paisa, false, null, null, null);
    }

    protected function rowUrl(Model $row, bool $absolute = true): string
    {
        return route('admin.invoice_payments.show', $row, $absolute);
    }

    protected function adminKey(): string
    {
        return BillingAdminKeys::INVOICE;
    }

    protected function backPath(OnlinePayment $payment, bool $absolute = false): string
    {
        return route('panel.subscription.invoices.show', array_filter(['platformInvoice' => $payment->about_id, 'business' => $payment->business_id]), $absolute);
    }
}
