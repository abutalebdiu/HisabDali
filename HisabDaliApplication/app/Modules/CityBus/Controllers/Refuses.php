<?php

namespace App\Modules\CityBus\Controllers;

use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\CityBus\Support\BusException;
use App\Modules\FuelLogs\Support\FuelException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Trips\Support\TripException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Does it, or goes back with the words of what was refused, to the part of the page the form is in. Added by hand (batch 26). */
trait Refuses
{
    /** @param string $field where a refusal of the books is shown @param string $at part of the page */
    private function doing(Closure $do, string $field = 'sheet', string $at = ''): RedirectResponse
    {
        try {
            return $do();
        } catch (BusException|TripException|FuelException|AssetCareException|VoucherException|PostingException $e) {
            [$box, $words] = match (true) {
                $e instanceof BusException, $e instanceof TripException => [$e->field, $e->userMessage()],
                $e instanceof FuelException => ['fuel_fill_id', $e->userMessage()],
                $e instanceof AssetCareException => [$field, $e->userMessage()],
                default => [$field, (string) Vouchers::message($e)],
            };
            $back = back()->withInput()->withErrors([$box => $words]);

            return $at === '' ? $back : $back->withFragment($at);
        }
    }

    /** In some businesses only the owner takes a voucher back: why this person may not, or null. */
    private static function blocked(): ?string
    {
        return VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? (string) __('vouchers.owner_must_reverse') : null;
    }
}
