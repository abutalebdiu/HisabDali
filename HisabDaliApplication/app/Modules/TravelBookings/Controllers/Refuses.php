<?php

namespace App\Modules\TravelBookings\Controllers;

use App\Modules\Ledger\Support\PostingException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\TravelBookings\Support\BookingException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;

/** Does it, or goes back to the page (and its form) with the words of what was refused. Added by hand (batch 27). */
trait Refuses
{
    /**
     * @param  Closure(): mixed  $do
     * @param  Closure(string): string  $box  the box a refusal stands at
     */
    private function doing(Closure $do, string $back, ?Closure $box = null): mixed
    {
        try {
            return $do();
        } catch (BookingException|SalesException|VoucherException|PostingException|OperationException $e) {
            $words = match (true) {
                $e instanceof BookingException, $e instanceof SalesException => $e->userMessage(),
                $e instanceof OperationException => $e->text(),
                default => (string) Vouchers::message($e),
            };
            $at = match (true) {
                $e instanceof BookingException => $e->field,
                // The discount above the person's right (DiscountLimits).
                $e instanceof SalesException => 'discount',
                $e instanceof VoucherException => ['voucher_date' => 'day'][$e->field() ?? ''] ?? $e->field() ?? 'booking',
                default => 'booking',
            };

            return redirect()->to($back)->withInput()->withErrors([$box === null ? $at : $box($at) => $words]);
        }
    }
}
