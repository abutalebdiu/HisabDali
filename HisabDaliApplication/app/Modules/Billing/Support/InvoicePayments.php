<?php

namespace App\Modules\Billing\Support;

use App\Models\Business;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\Billing\Models\PlatformInvoiceLine;
use App\Modules\Notifications\Support\Notify;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\PlatformPay\Support\Txns;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M32.03 Payments of platform invoices, checked by hand like the SMS
 * payments (M32.04): the only place that makes or decides invoice_payments
 * rows. Added by hand.
 *
 *  - submit():  the owner says how the invoice was paid; one waiting payment
 *               per invoice; a transaction ID is used once per method on the
 *               whole platform, SMS payments included;
 *  - record():  the admin writes down money already received (cash, bank);
 *               approved at once;
 *  - approve(): payment approved, invoice paid and every business on it
 *               active in ONE transaction, with the rows locked, so a limited
 *               business works again at once (M32.06);
 *  - reject():  with a reason the owner sees; the invoice waits for another.
 *
 * No payment API is called and no money moves here; paying online is
 * PlatformPay (M32.05), which makes its row with online().
 */
final class InvoicePayments
{
    /** @param  array{method: string, sender_account: ?string, txn_id: string, amount_paid_paisa: int, paid_on: string}  $data */
    public static function submit(PlatformInvoice $invoice, array $data, ?UploadedFile $screenshot, ?string $userId): ?InvoicePayment
    {
        $path = $screenshot ? self::storeScreenshot($screenshot, (string) $invoice->owner_id) : null;

        try {
            return DB::transaction(function () use ($invoice, $data, $path, $userId) {
                $payment = self::make($invoice, $data, $userId, 'owner', $path);

                if ($payment !== null) {
                    Audit::record('core.billing.invoice_payment.sent', $payment,
                        summary: __('invoice_payments.audit.sent', ['number' => $invoice->number, 'method' => $payment->methodLabel()]),
                        meta: ['txn_id' => $payment->txn_id, 'amount_paid_paisa' => $payment->amount_paid_paisa]);
                }

                return $payment;
            });
        } catch (\Throwable $e) {
            if ($path) {
                self::disk()->delete($path);
            }

            throw $e;
        }
    }

    /** The admin records money already received; false when the invoice no longer takes a payment. */
    public static function record(PlatformInvoice $invoice, array $data, ?string $note, ?string $adminId): bool
    {
        return DB::transaction(function () use ($invoice, $data, $note, $adminId) {
            $payment = self::make($invoice, $data, $adminId, 'admin', null);

            return $payment !== null
                && self::approve($payment, (int) $data['amount_paid_paisa'], (int) $data['amount_paid_paisa'] !== (int) $invoice->total_paisa, $note, null, $adminId);
        });
    }

    /** False when the payment or the invoice was already decided, or a corrected ID is in use. */
    public static function approve(InvoicePayment $payment, int $receivedPaisa, bool $mismatch, ?string $note, ?string $txnCorrected, ?string $adminId): bool
    {
        return DB::transaction(function () use ($payment, $receivedPaisa, $mismatch, $note, $txnCorrected, $adminId) {
            $row = InvoicePayment::query()->lockForUpdate()->find($payment->getKey());
            $invoice = $row ? PlatformInvoice::query()->lockForUpdate()->find($row->invoice_id) : null;

            if (! $row || ! $row->isPending() || ! $invoice || ! $invoice->isOpen()) {
                return false;
            }

            // M32.05: money that came through a payment company pays for one thing.
            if (Txns::online((string) ($txnCorrected ?: $row->txn_id), $row->online_payment_id) !== null) {
                return false;
            }

            $txnCorrected = $txnCorrected !== null && $txnCorrected !== '' && $txnCorrected !== $row->txn_id ? $txnCorrected : null;

            if ($txnCorrected !== null && self::txnUsed($row->method, $txnCorrected, $row->getKey())) {
                return false;
            }

            $row->forceFill([
                'status' => InvoicePayment::APPROVED,
                'amount_received_paisa' => $receivedPaisa,
                'amount_mismatch' => $mismatch,
                'mismatch_note' => $mismatch ? $note : null,
                'decided_by' => $adminId,
                'decided_at' => now(),
                ...($txnCorrected !== null ? ['txn_id_claimed' => $row->txn_id, 'txn_id' => $txnCorrected] : []),
            ])->save();

            $invoice->forceFill(['status' => PlatformInvoice::PAID, 'paid_at' => now(), 'received_paisa' => $receivedPaisa])->save();
            $until = self::activate($invoice);

            Audit::record('platform.billing.invoice.paid', $invoice,
                summary: __('platform_invoices.audit.paid', ['number' => $invoice->number, 'total' => $invoice->totalText()]),
                meta: array_filter([
                    'amount_received_paisa' => $receivedPaisa,
                    'total_paisa' => $invoice->total_paisa,
                    'mismatch_note' => $mismatch ? $note : null,
                    'txn_id_claimed' => $txnCorrected !== null ? $row->txn_id_claimed : null,
                    'active_until' => $until,
                ], fn ($v) => $v !== null && $v !== []),
                business: $invoice->business_id ? (string) $invoice->business_id : false);

            self::tell($invoice, 'billing.invoice_paid', 'paid', []);

            return true;
        });
    }

    /**
     * M32.05 (batch 16): the row of a payment that came through a payment company, for approve() right after. Only
     * PlatformPay\Purposes\InvoicePurpose calls it, with the invoice locked and open.
     */
    public static function online(PlatformInvoice $invoice, OnlinePayment $online, string $txn): InvoicePayment
    {
        $payment = new InvoicePayment;
        $payment->forceFill([
            'invoice_id' => $invoice->getKey(), 'method' => $online->gateway, 'txn_id' => $txn, 'amount_paid_paisa' => (int) $online->amount_paisa,
            'paid_on' => now('Asia/Dhaka')->toDateString(), 'status' => InvoicePayment::PENDING, 'source' => 'online', 'online_payment_id' => $online->getKey(), 'created_by' => $online->user_id,
        ])->save();

        return $payment;
    }

    public static function reject(InvoicePayment $payment, string $reason, ?string $adminId): bool
    {
        return DB::transaction(function () use ($payment, $reason, $adminId) {
            $row = InvoicePayment::query()->with('invoice')->lockForUpdate()->find($payment->getKey());

            if (! $row || ! $row->isPending()) {
                return false;
            }

            $row->forceFill(['status' => InvoicePayment::REJECTED, 'reject_reason' => $reason, 'decided_by' => $adminId, 'decided_at' => now()])->save();

            Audit::record('platform.billing.invoice_payment.rejected', $row,
                summary: __('invoice_payments.audit.rejected', ['number' => $row->invoice?->number]),
                meta: ['reason' => $reason, 'txn_id' => $row->txn_id], business: false);

            if ($row->invoice) {
                self::tell($row->invoice, 'billing.payment_rejected', 'rejected', ['reason' => $reason, '_dedupe' => (string) $row->getKey()]);
            }

            return true;
        });
    }

    /** True when this transaction ID is already on another payment of this method, for a fee or for SMS (BR-M32.04-01). */
    public static function txnUsed(string $method, string $txnId, ?string $exceptId = null): bool
    {
        return self::usedHere($method, $txnId, $exceptId) || SmsOrders::txnUsed($method, $txnId);
    }

    /** The fee side of txnUsed; SmsOrders::txnUsed asks this one, so an ID cannot pay for both. */
    public static function usedHere(string $method, string $txnId, ?string $exceptId = null): bool
    {
        return InvoicePayment::query()
            ->where('method', $method)
            ->where(fn ($q) => $q->where('txn_id', $txnId)->orWhere('txn_id_claimed', $txnId))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }

    public static function disk(): Filesystem
    {
        return SmsOrders::disk();
    }

    /** Null when the invoice no longer takes a payment (paid, cancelled, or one is waiting). */
    private static function make(PlatformInvoice $invoice, array $data, ?string $userId, string $source, ?string $path): ?InvoicePayment
    {
        $row = PlatformInvoice::query()->lockForUpdate()->find($invoice->getKey());

        if (! $row || ! $row->isOpen() || InvoicePayment::query()->where('invoice_id', $row->id)->where('status', InvoicePayment::PENDING)->exists()
            || OwnPayments::inReview('invoice', (string) $row->id)) {
            return null;
        }

        $account = (string) ($data['sender_account'] ?? '');
        $payment = new InvoicePayment;
        $payment->forceFill([
            'invoice_id' => $row->id,
            'method' => $data['method'],
            'sender_account' => $account !== '' ? $account : null,
            'sender_last4' => substr((string) preg_replace('/\D/', '', $account), -4) ?: null,
            'txn_id' => $data['txn_id'],
            'amount_paid_paisa' => (int) $data['amount_paid_paisa'],
            'paid_on' => $data['paid_on'],
            'screenshot_path' => $path,
            'status' => InvoicePayment::PENDING,
            'source' => $source,
            'created_by' => $userId,
        ])->save();

        return $payment;
    }

    /**
     * Every business with a plan fee on a paid invoice is active up to the
     * end of its period. Days a business was limited while the invoice waited
     * are given back at the end, because it could not work on them.
     *
     * @return array<string, string> business id => active until
     */
    private static function activate(PlatformInvoice $invoice): array
    {
        $out = [];
        $today = BillingSettings::today();

        foreach ($invoice->lines()->where('kind', PlatformInvoiceLine::PLAN)->get() as $line) {
            $business = Business::query()->find($line->business_id);

            if ($business === null || $business->status === 'closed') {
                continue;
            }

            $until = CarbonImmutable::parse($line->period_end->toDateString(), 'Asia/Dhaka');
            $row = BusinessSubscription::query()->where('business_id', $business->getKey())->first();

            // Batch 11: also the days lost before the admin gave more time (M32.06).
            $start = $line->period_start->toDateString();
            $lost = $row === null ? 0 : Subscriptions::limitedDays($row, $start)
                // Only for the bill of that unpaid time, not for one made later from another day.
                + ($row->grace_starts_on !== null && $start <= $row->grace_starts_on->toDateString() ? (int) $row->lost_days : 0);

            if ($lost > 0) {
                $until = $until->addDays($lost);
            } elseif ($row?->status === BusinessSubscription::ACTIVE && $row->paid_until === null) {
                // It stayed on the free plan until now: the paid days start today.
                $until = $until->addDays(InvoiceMath::days($line->period_start->toDateString(), $today->subDay()->toDateString()));
            }

            Subscriptions::activate($business, $until, $line->item_key, ['invoice' => $invoice->number], $line->period_start);
            $out[(string) $business->getKey()] = $until->toDateString();
        }

        return $out;
    }

    /** @param  array<string, mixed>  $data */
    private static function tell(PlatformInvoice $invoice, string $type, string $text, array $data): void
    {
        Notify::send(null, [(string) $invoice->owner_id], $type, $data + [
            'title_key' => 'platform_invoices.notify.'.$text.'_title',
            'body_key' => 'platform_invoices.notify.'.$text.'_body',
            'number' => $invoice->number,
            '_dedupe' => $invoice->getKey().':'.$text,
        ], route('panel.subscription.invoices.show', ['platformInvoice' => $invoice, 'business' => $invoice->lines()->value('business_id')], false));
    }

    /** Private disk: users/{owner}/invoice-payments/{uuid}.{ext}. */
    private static function storeScreenshot(UploadedFile $file, string $ownerId): string
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $path = self::disk()->putFileAs('users/'.$ownerId.'/invoice-payments', $file, Str::uuid7().'.'.$ext);

        if ($path === false) {
            throw new \RuntimeException('Payment screenshot could not be stored.');
        }

        return $path;
    }

    /** Where to send the money and the support number: the same as for SMS packs. @return array{pay_to: array<string, ?string>, support: ?string} */
    public static function payTo(): array
    {
        return ['pay_to' => (array) SmsPurchaseSettings::get('pay_to'), 'support' => SmsPurchaseSettings::get('support_mobile')];
    }
}
