<?php

namespace App\Modules\Trips\Controllers;

use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\PettyCash\Support\PettyException;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Support\TripException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Does it, or goes back with the words of what was refused, to the part of the page the form is in. Added by hand (batch 24). */
trait Refuses
{
    /** @param string $field where a refusal of the books is shown @param string $at part of the page */
    private function doing(Closure $do, string $field = 'trip', string $at = ''): RedirectResponse
    {
        try {
            return $do();
        } catch (TripException|AssetCareException|OperationException|PettyException|VoucherException|PostingException $e) {
            [$box, $words] = match (true) {
                $e instanceof TripException, $e instanceof AssetCareException => [$e->field, $e->userMessage()],
                $e instanceof OperationException => [$e->field === 'on' ? 'day' : $e->field, $e->text()],
                $e instanceof PettyException => [$field, $e->userMessage()],
                default => [$field, (string) Vouchers::message($e)],
            };
            $back = back()->withInput()->withErrors([$box => $words]);

            return $at === '' ? $back : $back->withFragment($at);
        }
    }

    private function to(Trip $trip, string $words, string $at = ''): RedirectResponse
    {
        $back = redirect()->route('panel.trips.show', $trip->getKey())->with('success', $words);

        return $at === '' ? $back : $back->withFragment($at);
    }
}
