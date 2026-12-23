<?php

namespace App\Modules\Rentals\Controllers;

use App\Modules\Ledger\Support\PostingException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Rentals\Support\RentalException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Does it, or goes back to the page (and its form) with the words of what was refused. Added by hand (batch 24). */
trait Refuses
{
    /** @param Closure(): RedirectResponse $do @param Closure(string): string $box the box a refusal stands at */
    private function doing(Closure $do, string $back, Closure $box, string $field = 'amount'): RedirectResponse
    {
        try {
            return $do();
        } catch (RentalException|VoucherException|PostingException|OperationException $e) {
            $words = match (true) {
                $e instanceof RentalException => $e->userMessage(),
                $e instanceof OperationException => $e->text(),
                default => (string) Vouchers::message($e),
            };
            $at = match (true) {
                $e instanceof RentalException => $e->field,
                $e instanceof VoucherException => ['voucher_date' => 'day'][$e->field() ?? ''] ?? $e->field() ?? $field,
                default => $field,
            };

            return redirect()->to($back)->withInput()->withErrors([$box($at) => $words]);
        }
    }
}
