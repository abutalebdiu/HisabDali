<?php

namespace App\Modules\Billing\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\Billing\Models\PlatformInvoiceLine;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use Illuminate\Support\Facades\DB;

/**
 * M32.03 A paid fee in the business's own accounts: the owner writes this
 * business's part of the invoice, VAT included, as an expense ("software
 * খরচ", Plan/01 M32) with one press. Added by hand; the entry is an ordinary
 * expense voucher (M13.03), so it is seen, printed and reversed there.
 */
final class InvoiceExpense
{
    /** This business's part of the total, in paisa. */
    public static function share(PlatformInvoice $invoice, string $businessId): int
    {
        return InvoiceMath::shares($invoice->netByBusiness(), (int) $invoice->total_paisa)[$businessId] ?? 0;
    }

    /** The expense already written for this business, unless it was reversed. */
    public static function voucher(PlatformInvoice $invoice, string $businessId): ?Voucher
    {
        $id = $invoice->lines->where('business_id', $businessId)->pluck('expense_voucher_id')->filter()->first();
        $voucher = $id ? Voucher::query()->find($id) : null;

        return $voucher && ! $voucher->isReversed() ? $voucher : null;
    }

    /** Post the expense in the open business. Null when the invoice is unpaid, has no part of it, or it is written already. */
    public static function post(PlatformInvoice $invoice, Business $business, string $categoryId, string $paymentAccountId, ?string $userId): ?Voucher
    {
        $id = (string) $business->getKey();

        return DB::transaction(function () use ($invoice, $business, $id, $categoryId, $paymentAccountId, $userId) {
            $invoice = PlatformInvoice::query()->with('lines')->lockForUpdate()->findOrFail($invoice->getKey());
            $share = self::share($invoice, $id);

            if (! $invoice->isPaid() || $share <= 0 || self::voucher($invoice, $id)) {
                return null;
            }

            $voucher = CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $invoice->paid_at->copy()->timezone('Asia/Dhaka')->toDateString(),
                'receipt_no' => $invoice->number,
                'lines' => [['account_id' => $categoryId, 'amount_paisa' => $share, 'description' => __('platform_invoices.expense.line', ['number' => $invoice->number], 'bn')]],
                'payments' => [['account_id' => $paymentAccountId, 'amount_paisa' => $share]],
            ], $userId);

            PlatformInvoiceLine::query()->where('invoice_id', $invoice->getKey())->where('business_id', $id)->update(['expense_voucher_id' => $voucher->getKey()]);

            return $voucher;
        });
    }
}
