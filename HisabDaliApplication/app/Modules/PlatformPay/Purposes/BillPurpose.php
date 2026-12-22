<?php

namespace App\Modules\PlatformPay\Purposes;

use App\Models\User;
use App\Modules\Notifications\Support\Notify;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Purposes\Purpose;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\PlatformPay\Support\Txns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * M32.05 A bill of HisabDali's own paid online: a fee invoice, an SMS order
 * or an AI credit order. The money becomes the payment row the module
 * already knows, and the module's own approve step does the rest, so that
 * what was bought is there at once and once. Added by hand (batch 16).
 *
 * What was sent by hand for the same bill:
 *  - waiting, with this very transaction ID: that row is approved;
 *  - waiting, with another ID: closed with a note, and the admins are told
 *    to see whether that money came too;
 *  - approved already with this ID: the same money, nothing more to do.
 * A bill that is paid or cancelled: the money goes back (double, late).
 */
abstract class BillPurpose implements Purpose
{
    abstract protected function bills(): Builder;

    /** The payment rows of one bill. */
    abstract protected function rows(Model $bill): Builder;

    abstract protected function isOpen(Model $bill): bool;

    abstract protected function isPaid(Model $bill): bool;

    /** Makes the row (status pending) under the lock of the bill. */
    abstract protected function make(Model $bill, OnlinePayment $payment, string $txn): Model;

    abstract protected function approve(Model $row, int $paisa): bool;

    /** The admin's page of one payment row. */
    abstract protected function rowUrl(Model $row, bool $absolute = true): string;

    /** The admin permission of those who check these payments. */
    abstract protected function adminKey(): string;

    public function bill(OnlinePayment $payment): ?Model
    {
        return $this->bills()->find($payment->about_id);
    }

    public function lock(OnlinePayment $payment): void
    {
        $bill = $this->bill($payment);

        if ($bill !== null) {
            // The waiting row first and then the bill, the order in which an admin's approval takes them.
            $this->rows($bill)->where('status', 'pending')->lockForUpdate()->get();
            $this->bills()->whereKey($bill->getKey())->lockForUpdate()->first();
        }
    }

    public function received(OnlinePayment $payment): int
    {
        $bill = $this->bill($payment);
        $paisa = (int) $payment->amount_paisa;

        if ($bill === null) {
            Refunds::owe($payment, null, $paisa, 'late');

            return $paisa;
        }

        $txn = Txns::clean($payment->txn_id);
        $rows = $this->rows($bill)->get();
        $same = $rows->first(fn (Model $r) => $r->online_payment_id === null && in_array($txn, [$r->txn_id, $r->txn_id_claimed], true));

        if ($same?->status === 'approved') {
            // An admin found this very money first.
            $same->forceFill(['online_payment_id' => $payment->getKey()])->save();

            return 0;
        }

        if ($same === null) {
            Txns::guard($payment);
        }

        if (! $this->isOpen($bill) || (int) $bill->total_paisa !== $paisa) {
            Refunds::owe($payment, null, $paisa, $this->isPaid($bill) ? 'double' : 'late');

            return $paisa;
        }

        if ($same?->status === 'pending') {
            $row = $same;
            $row->forceFill(['online_payment_id' => $payment->getKey()])->save();
        } else {
            foreach ($rows->where('status', 'pending') as $waiting) {
                $this->close($waiting, $payment, $bill);
            }

            // An ID that is on a refused row, or that an admin let through, is taken: our own number stands in for it.
            $row = $this->make($bill, $payment, $same !== null || Txns::usedByHand($payment->gateway, $txn) ? (string) $payment->number : $txn);
        }

        if (! $this->approve($row, $paisa)) {
            // Nothing of it is kept; the job asks again.
            throw new RuntimeException('platform_pay: not approved '.$payment->number);
        }

        return 0;
    }

    public function about(OnlinePayment $payment): string
    {
        return (string) $this->bill($payment)?->number;
    }

    public function adminUrl(OnlinePayment $payment): ?string
    {
        $bill = $this->bill($payment);
        $row = $bill === null ? null : $this->rows($bill)->where('online_payment_id', $payment->getKey())->first();

        return $row === null ? null : $this->rowUrl($row);
    }

    public function mobile(OnlinePayment $payment): string
    {
        return (string) preg_replace('/^\+88/', '', (string) $payment->user?->mobile);
    }

    public function tellRefund(PaymentRefund $refund, string $what): void
    {
        $payment = $refund->payment;

        if ($payment->user_id === null) {
            return;
        }

        $user = User::query()->find($payment->user_id);
        $locale = $user?->locale === 'en' ? 'en' : 'bn';
        Notify::send(null, [(string) $payment->user_id], 'billing.payment_rejected', [
            'title_key' => 'platform_pay.notify.'.$what.'_title', 'body_key' => 'platform_pay.notify.'.$what.'_body',
            'number' => $this->about($payment), 'amount' => OwnPayments::money((int) $refund->amount_paisa, $locale), '_dedupe' => $what.':'.$refund->getKey(),
        ], $this->backPath($payment));
    }

    /** The bill's page in the panel, without the host. */
    abstract protected function backPath(OnlinePayment $payment, bool $absolute = false): string;

    public function backUrl(OnlinePayment $payment): string
    {
        return $this->backPath($payment, true);
    }

    private function close(Model $row, OnlinePayment $payment, Model $bill): void
    {
        $row->forceFill(['status' => 'rejected', 'reject_reason' => __('platform_pay.closed_claim', ['number' => $payment->number], 'bn'), 'decided_at' => now()])->save();
        OwnPayments::tellAdmins($this->adminKey(), 'claim', ['number' => (string) $bill->number, 'txn' => (string) $row->txn_id], (string) $row->getKey(), $this->rowUrl($row, false));
    }
}
