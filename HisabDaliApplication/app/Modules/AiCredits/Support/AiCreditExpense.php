<?php

namespace App\Modules\AiCredits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\AiCredits\Models\AiCreditOrder;
use App\Modules\AiCredits\Models\AiCreditPayment;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use Illuminate\Support\Facades\DB;

/**
 * M32.07 Bought AI credit in the business's own accounts: the owner writes
 * the price as an expense ("software খরচ", Plan/01 M32) with one press, like
 * a paid fee invoice (InvoiceExpense, M32.03). Added by hand; the entry is
 * an ordinary expense voucher (M13.03), so it is seen, printed and reversed
 * there.
 */
final class AiCreditExpense
{
    /** What was paid for the order, in paisa: the amount the admin found, else the total. */
    public static function amount(AiCreditOrder $order): int
    {
        $received = $order->payments->firstWhere('status', AiCreditPayment::APPROVED)?->amount_received_paisa;

        return (int) ($received ?? $order->total_paisa);
    }

    /** The expense already written, unless it was reversed. */
    public static function voucher(AiCreditOrder $order): ?Voucher
    {
        $voucher = $order->expense_voucher_id ? Voucher::query()->find($order->expense_voucher_id) : null;

        return $voucher && ! $voucher->isReversed() ? $voucher : null;
    }

    /** Post the expense in the open business. Null when the order is not paid or it is written already. */
    public static function post(AiCreditOrder $order, Business $business, string $categoryId, string $paymentAccountId, ?string $userId): ?Voucher
    {
        return DB::transaction(function () use ($order, $business, $categoryId, $paymentAccountId, $userId) {
            // The business scope of the panel: only this business's own order.
            $row = AiCreditOrder::query()->with('payments')->lockForUpdate()->findOrFail($order->getKey());

            if (! $row->isPaid() || self::voucher($row)) {
                return null;
            }

            $amount = self::amount($row);
            $voucher = CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $row->paid_at->copy()->timezone('Asia/Dhaka')->toDateString(),
                'receipt_no' => $row->number,
                'lines' => [['account_id' => $categoryId, 'amount_paisa' => $amount, 'description' => __('ai_credits.expense.line', ['number' => $row->number], 'bn')]],
                'payments' => [['account_id' => $paymentAccountId, 'amount_paisa' => $amount]],
            ], $userId);

            $row->forceFill(['expense_voucher_id' => $voucher->getKey()])->save();

            return $voucher;
        });
    }
}
