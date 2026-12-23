<?php

namespace App\Modules\ServiceBills\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillPayment;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingNotices;
use App\Modules\ServiceBookings\Support\ServiceSmsSender;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M81.09 The buyer hears of the bill and of everything that is written on it, so that nothing is written behind their back; the provider of money that came online. After the commit. Added by hand (batch 23). */
final class BillNotices
{
    public static function made(ServiceBill $bill, ServiceBooking $booking): void
    {
        if ($bill->total_paisa === 0) {
            return;
        }

        DB::afterCommit(function () use ($bill, $booking) {
            $fill = ['amount' => fn () => Money::show($bill->total_paisa)];
            BookingNotices::buyer($booking, 'service_bill.notice.buyer.'.$bill->kind, (string) $bill->getKey(), $fill);
            // For a cancel the buyer read the sum a moment ago; an SMS says it only when the work is done.
            $bill->kind === ServiceBill::WORK && ServiceSmsSender::buyer($booking, 'bill', (string) $bill->getKey(), 'service_bill.sms.bill', $fill);
        });
    }

    public static function taken(ServiceBill $bill, ServiceBillPayment $payment): void
    {
        $fill = ['amount' => fn () => Money::show($payment->amount_paisa), 'left' => self::left($bill), 'bill' => fn () => Display::digits($bill->number)];
        $online = $payment->method === 'online';
        DB::afterCommit(function () use ($bill, $payment, $online, $fill) {
            BookingNotices::buyer($bill->booking, 'service_bill.notice.buyer.'.($online ? 'online' : 'taken'), (string) $payment->getKey(), $fill);
            $online && BookingNotices::provider($bill->booking, 'service_bill.notice.provider.online', (string) $bill->business_id, (string) $payment->getKey(), $fill);
        });
    }

    public static function undone(ServiceBill $bill, ServiceBillPayment $payment): void
    {
        $fill = ['amount' => fn () => Money::show($payment->amount_paisa), 'left' => self::left($bill)];
        DB::afterCommit(fn () => BookingNotices::buyer($bill->booking, 'service_bill.notice.buyer.undone', (string) $payment->getKey(), $fill));
    }

    public static function letOff(ServiceBill $bill, int $paisa): void
    {
        $fill = ['amount' => fn () => Money::show($paisa), 'left' => self::left($bill)];
        // Several let-offs of one bill: each its own notice.
        DB::afterCommit(fn () => BookingNotices::buyer($bill->booking, 'service_bill.notice.buyer.let_off', $bill->getKey().$bill->let_off_paisa, $fill));
    }

    /** As it stands now, whatever comes later. @return callable(): string */
    private static function left(ServiceBill $bill): callable
    {
        $left = $bill->left();

        return fn () => $left > 0 ? __('service_bill.left_is', ['amount' => Money::show($left)]) : __('service_bill.nothing_left');
    }
}
