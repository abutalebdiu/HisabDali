<?php

namespace App\Modules\ServiceMembers\Purposes;

use App\Modules\Classifieds\Support\AdNotices;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\PlatformPay\Purposes\BillPurpose;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\ServiceMembers\Models\MembershipPayment;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Modules\ServiceMembers\Support\MemberException;
use App\Modules\ServiceMembers\Support\MemberOrders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** M81.16 A membership paid online by a person, who needs no business: it starts at once. Added by hand (batch 48). */
final class MemberPurpose extends BillPurpose
{
    /** The owner first: every step of MemberOrders takes it before the row. */
    public function lock(OnlinePayment $payment): void
    {
        ServiceMembership::query()->whereKey($payment->about_id)->exists() && MemberOrders::lockOwnerOf((string) $payment->about_id);
        parent::lock($payment);
    }

    protected function bills(): Builder
    {
        return ServiceMembership::query();
    }

    protected function rows(Model $bill): Builder
    {
        return MembershipPayment::query()->where('membership_id', $bill->getKey());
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
        return MemberOrders::online($bill, $payment, $txn);
    }

    protected function approve(Model $row, int $paisa): bool
    {
        try {
            MemberOrders::approve($row, $paisa, null, null, null);
        } catch (MemberException) {
            return false;
        }

        return true;
    }

    protected function rowUrl(Model $row, bool $absolute = true): string
    {
        return route('admin.service_members.show', $row->membership_id, $absolute);
    }

    protected function adminKey(): string
    {
        return 'admin.service_member.update';
    }

    protected function backPath(OnlinePayment $payment, bool $absolute = false): string
    {
        return route('account.service_membership.show', $payment->about_id, $absolute);
    }

    /** The payer may have no business, so not the notice of business bills. */
    public function tellRefund(PaymentRefund $refund, string $what): void
    {
        $payment = $refund->payment;

        if ($payment->user_id !== null) {
            // The Bangla words take :amount, the English ones :amount_en.
            AdNotices::tell((string) $payment->user_id, 'service_members.notice.'.$what, ['number' => $this->about($payment), 'amount' => OwnPayments::money((int) $refund->amount_paisa, 'bn'), 'amount_en' => OwnPayments::money((int) $refund->amount_paisa, 'en')],
                $what.':'.$refund->getKey(), $this->backPath($payment), 'service.for_buyer');
        }
    }
}
