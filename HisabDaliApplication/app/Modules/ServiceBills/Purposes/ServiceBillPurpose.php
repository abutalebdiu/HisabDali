<?php

namespace App\Modules\ServiceBills\Purposes;

use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Purposes\Purpose;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Modules\PlatformPay\Support\Txns;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingNotices;
use App\Support\Display;
use Illuminate\Support\Facades\Route;

/**
 * M81.09 A service bill paid online: the bill gets the payment, and the money
 * waits at the payment company for the provider (Holds). Money for a bill
 * that was paid by hand meanwhile, let off, or has less left than was paid
 * goes back to the buyer, all of it. Added by hand (batch 23).
 */
final class ServiceBillPurpose implements Purpose
{
    /** @var array<string, ?ServiceBill> by the payment's id, within one page */
    private array $found = [];

    public function lock(OnlinePayment $payment): void
    {
        $bookingId = ServiceBill::query()->whereKey($payment->about_id)->value('service_booking_id');

        // The booking before its bill, like every step on a booking.
        $bookingId === null || ServiceBooking::query()->whereKey($bookingId)->lockForUpdate()->first(['id']);
        ServiceBill::query()->whereKey($payment->about_id)->lockForUpdate()->first(['id']);
    }

    public function received(OnlinePayment $payment): int
    {
        // Not money that somebody claimed by hand for a bill of HisabDali's (M32.05).
        Txns::guard($payment);
        $bill = ServiceBill::query()->find($payment->about_id);
        $paisa = (int) $payment->amount_paisa;

        if ($bill === null || $bill->business_id === null || ! $bill->isOpen() || $bill->left() < $paisa || Holds::ofBill($bill) !== null) {
            Refunds::owe($payment, null, $paisa, $bill !== null && $bill->paid_paisa > 0 ? 'double' : 'late');

            return $paisa;
        }

        Bills::paidOnline($bill, $payment, $paisa);
        Holds::makeForBill($bill, $payment, $paisa);

        return 0;
    }

    public function about(OnlinePayment $payment): string
    {
        return (string) $this->bill($payment)?->number;
    }

    public function backUrl(OnlinePayment $payment): string
    {
        $number = $this->bill($payment)?->booking?->number;

        return $number === null ? route('account.bookings') : route('services.booking', $number);
    }

    public function adminUrl(OnlinePayment $payment): ?string
    {
        return self::bookingUrl($this->bill($payment)?->booking?->number);
    }

    /** The admin's page of a booking (M81.15), or null. */
    public static function bookingUrl(?string $number): ?string
    {
        return $number !== null && Route::has('admin.service_board.show') ? route('admin.service_board.show', $number) : null;
    }

    public function mobile(OnlinePayment $payment): string
    {
        return (string) preg_replace('/^\+88/', '', (string) $this->bill($payment)?->booking?->buyer_mobile);
    }

    public function tellRefund(PaymentRefund $refund, string $what): void
    {
        $bill = $this->bill($refund->payment);

        if ($bill?->booking !== null) {
            BookingNotices::buyer($bill->booking, 'service_online.notice.buyer.'.$what, (string) $refund->getKey(), [
                'amount' => fn () => Money::show($refund->amount_paisa), 'bill' => fn () => Display::digits($bill->number), 'why' => fn () => $refund->reasonText(), 'ref' => (string) $refund->reference,
            ]);
        }
    }

    private function bill(OnlinePayment $payment): ?ServiceBill
    {
        return $this->found[(string) $payment->getKey()] ??= ServiceBill::query()->with('booking')->find($payment->about_id);
    }
}
