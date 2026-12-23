<?php

namespace App\Modules\Commission\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Commission\Models\SellerPayment;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Support\Audit\Audit;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M18.09 How a seller pays their commission: they say how, the admin looks
 * at the provider's statement and approves or refuses. The only place that
 * makes or decides seller_payments; works like InvoicePayments (M32.03). One
 * payment waits at a time, and a transaction ID is used once on the whole
 * platform (monthly fee, SMS and AI credit too). No payment API is called
 * and no money moves here. Added by hand (batch 14).
 */
final class SellerPayments
{
    /** Null when one is already waiting. @param array{method: string, sender_account: ?string, txn_id: string, amount_paid_paisa: int, paid_on: string} $data */
    public static function submit(Business $business, array $data, ?UploadedFile $screenshot, ?string $userId): ?SellerPayment
    {
        $path = $screenshot ? self::store($screenshot, (string) $business->getKey()) : null;

        try {
            $payment = self::make($business, $data, $userId, 'seller', $path);
        } catch (\Throwable $e) {
            $path === null || self::disk()->delete($path);

            throw $e;
        }

        if ($payment === null && $path !== null) {
            self::disk()->delete($path);
        }

        return $payment;
    }

    /** The admin writes down money already received; approved at once. */
    public static function record(Business $business, array $data, ?string $note, ?string $adminId): bool
    {
        return DB::transaction(function () use ($business, $data, $note, $adminId) {
            $payment = self::make($business, $data, $adminId, 'admin', null);

            return $payment !== null && self::approve($payment, (int) $data['amount_paid_paisa'], $note, null, $adminId);
        });
    }

    /** False when it was decided meanwhile, or a corrected ID is in use. */
    public static function approve(SellerPayment $payment, int $receivedPaisa, ?string $note, ?string $txnCorrected, ?string $adminId): bool
    {
        return DB::transaction(function () use ($payment, $receivedPaisa, $note, $txnCorrected, $adminId) {
            $row = SellerPayment::query()->lockForUpdate()->find($payment->getKey());

            if ($row === null || ! $row->isPending()) {
                return false;
            }

            $txnCorrected = filled($txnCorrected) && $txnCorrected !== $row->txn_id ? $txnCorrected : null;

            if ($txnCorrected !== null && self::txnUsed($row->method, $txnCorrected)) {
                return false;
            }

            $row->forceFill([
                'status' => SellerPayment::APPROVED, 'amount_received_paisa' => $receivedPaisa, 'decision_note' => $note, 'decided_by' => $adminId, 'decided_at' => now(),
            ] + ($txnCorrected === null ? [] : ['txn_id_claimed' => $row->txn_id, 'txn_id' => $txnCorrected]))->save();
            SellerLedger::paid($row, $adminId);
            Audit::record('platform.commission.payment.approved', $row,
                summary: __('seller_dues.audit.approved', ['seller' => $row->business?->name, 'amount' => Money::toTaka($receivedPaisa)], 'bn'),
                meta: array_filter(['amount_received_paisa' => $receivedPaisa, 'amount_paid_paisa' => $row->amount_paid_paisa, 'note' => $note, 'txn_id_claimed' => $row->txn_id_claimed]), business: (string) $row->business_id);

            if ($row->business !== null) {
                CommissionNotices::tell($row->business, 'approved', (string) $row->getKey(), ['amount' => $receivedPaisa]);
            }

            return true;
        });
    }

    public static function reject(SellerPayment $payment, string $reason, ?string $adminId): bool
    {
        return DB::transaction(function () use ($payment, $reason, $adminId) {
            $row = SellerPayment::query()->lockForUpdate()->find($payment->getKey());

            if ($row === null || ! $row->isPending()) {
                return false;
            }

            $row->forceFill(['status' => SellerPayment::REJECTED, 'decision_note' => $reason, 'decided_by' => $adminId, 'decided_at' => now()])->save();
            Audit::record('platform.commission.payment.rejected', $row,
                summary: __('seller_dues.audit.rejected', ['seller' => $row->business?->name], 'bn'), meta: ['reason' => $reason, 'txn_id' => $row->txn_id], business: (string) $row->business_id);

            if ($row->business !== null) {
                CommissionNotices::tell($row->business, 'rejected', (string) $row->getKey(), ['amount' => (int) $row->amount_paid_paisa, 'reason' => $reason]);
            }

            return true;
        });
    }

    /**
     * An approved payment as an expense in the open business's own books,
     * with one press (like InvoiceExpense). Null when it is written already.
     */
    public static function writeExpense(SellerPayment $payment, Business $business, string $categoryId, string $accountId, ?string $userId): ?Voucher
    {
        return DB::transaction(function () use ($payment, $business, $categoryId, $accountId, $userId) {
            $row = SellerPayment::query()->where('business_id', $business->getKey())->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($row->status !== SellerPayment::APPROVED || self::voucher($row) !== null) {
                return null;
            }

            $voucher = CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $row->paid_on->toDateString(),
                'receipt_no' => $row->txn_id,
                'lines' => [['account_id' => $categoryId, 'amount_paisa' => (int) $row->amount_received_paisa, 'description' => __('seller_dues.expense.line', [], 'bn')]],
                'payments' => [['account_id' => $accountId, 'amount_paisa' => (int) $row->amount_received_paisa]],
            ], $userId);
            $row->forceFill(['expense_voucher_id' => $voucher->getKey()])->save();
            // Batch 23 (M81.11): of it the fee that buyers of services paid for HisabDali is no cost of the business.
            \App\Modules\ServiceBooks\Support\ServiceFees::handedOn($business, $voucher, $userId);

            return $voucher;
        });
    }

    /** The expense already written, unless it was reversed. */
    public static function voucher(SellerPayment $payment): ?Voucher
    {
        $voucher = $payment->expense_voucher_id === null ? null : Voucher::query()->withoutGlobalScope('business')->find($payment->expense_voucher_id);

        return $voucher !== null && ! $voucher->isReversed() ? $voucher : null;
    }

    public static function waiting(Business $business): ?SellerPayment
    {
        return SellerPayment::query()->where('business_id', $business->getKey())->where('status', SellerPayment::PENDING)->first();
    }

    /** Used anywhere on the platform with this method. */
    public static function txnUsed(string $method, string $txnId): bool
    {
        return SmsOrders::txnUsed($method, $txnId);
    }

    /** This module's side; SmsOrders::txnUsed asks it with the others. */
    public static function usedHere(string $method, string $txnId): bool
    {
        return SellerPayment::query()->where('method', $method)->where(fn ($q) => $q->where('txn_id', $txnId)->orWhere('txn_id_claimed', $txnId))->exists();
    }

    public static function disk(): Filesystem
    {
        return SmsOrders::disk();
    }

    private static function make(Business $business, array $data, ?string $userId, string $source, ?string $path): ?SellerPayment
    {
        return DB::transaction(function () use ($business, $data, $userId, $source, $path) {
            SellerLedger::locked((string) $business->getKey());

            if (self::waiting($business) !== null) {
                return null;
            }

            $account = (string) ($data['sender_account'] ?? '');
            $payment = new SellerPayment;
            $payment->forceFill([
                'business_id' => $business->getKey(), 'method' => $data['method'],
                'sender_account' => $account !== '' ? $account : null, 'sender_last4' => substr((string) preg_replace('/\D/', '', $account), -4) ?: null,
                'txn_id' => $data['txn_id'], 'amount_paid_paisa' => (int) $data['amount_paid_paisa'], 'paid_on' => $data['paid_on'],
                'screenshot_path' => $path, 'status' => SellerPayment::PENDING, 'source' => $source, 'created_by' => $userId,
            ])->save();

            if ($source === 'seller') {
                Audit::record('commerce.seller.dues.payment_sent', $payment, summary: __('seller_dues.audit.sent', ['amount' => Money::toTaka((int) $data['amount_paid_paisa'])], 'bn'),
                    meta: ['txn_id' => $payment->txn_id, 'amount_paid_paisa' => $payment->amount_paid_paisa], business: $business);
            }

            return $payment;
        });
    }

    /** Private disk: businesses/{id}/commission-payments/{uuid}.{ext}. */
    private static function store(UploadedFile $file, string $businessId): string
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $path = self::disk()->putFileAs('businesses/'.$businessId.'/commission-payments', $file, Str::uuid7().'.'.$ext);

        return $path === false ? throw new \RuntimeException('Payment screenshot could not be stored.') : $path;
    }
}
