<?php

namespace App\Modules\TravelCosts\Controllers;

use App\Modules\Ledger\Support\PostingException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\TravelBookings\Support\BookingException;
use App\Modules\TravelCosts\Support\CostException;
use App\Modules\TravelPackages\Support\TravelException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Does it, or goes back to the form with the words of what was refused. Added by hand (batch 28). */
trait Tells
{
    /** @param Closure(): RedirectResponse $do */
    private function trying(Closure $do, ?string $back = null, ?string $field = null): RedirectResponse
    {
        try {
            return $do();
        } catch (CostException|BookingException|TravelException|VoucherException|PostingException|OperationException $e) {
            $words = match (true) {
                $e instanceof OperationException => $e->text(),
                $e instanceof VoucherException, $e instanceof PostingException => (string) Vouchers::message($e),
                default => $e->userMessage(),
            };
            $at = match (true) {
                $field !== null => $field,
                $e instanceof CostException => $e->field,
                $e instanceof VoucherException => ['voucher_date' => 'day'][$e->field() ?? ''] ?? 'cost',
                default => 'cost',
            };

            return ($back === null ? back() : redirect()->to($back))->withInput()->withErrors([$at => $words]);
        }
    }
}
