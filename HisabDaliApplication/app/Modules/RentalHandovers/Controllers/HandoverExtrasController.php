<?php

namespace App\Modules\RentalHandovers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\RentalHandovers\Requests\ExtrasRequest;
use App\Modules\RentalHandovers\Support\Extras;
use App\Modules\RentalHandovers\Support\Handovers;
use App\Modules\RentalHandovers\Support\HandoverWords;
use App\Modules\Rentals\Models\Rental;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M39.02 After the vehicle came back: what is proposed to charge on top of the rent; each line can be changed or left empty. Added by hand (batch 24). */
class HandoverExtrasController extends Controller
{
    use Refuses;

    public function edit(Rental $rental): View|RedirectResponse
    {
        $rental->load(['operation', 'asset', 'party']);
        ['out' => $out, 'back' => $back] = Handovers::of($rental);

        if ($out === null || $back === null || $rental->state !== Rental::RETURNED || $rental->invoice_voucher_id !== null) {
            return redirect()->route('panel.rentals.show', $rental)->with('error', __('rental_handovers.errors.'.($rental->invoice_voucher_id !== null ? 'billed' : 'no_back')));
        }

        return view('rental_handovers::handovers.extras', ['rental' => $rental, 'out' => $out, 'back' => $back, 'lines' => Extras::lines($rental, $out, $back, CurrentBusiness::get(), app()->getLocale()), 'other' => Extras::other(), 'saved' => $back->extras_at === null ? null : (array) $back->extras, 'tank' => HandoverWords::tank($rental->asset)]);
    }

    public function update(ExtrasRequest $request, Rental $rental): RedirectResponse
    {
        return $this->doing(function () use ($request, $rental) {
            $sum = Extras::save($rental, $request->amounts(), $request->labels(), (string) $request->user()->getKey());

            return redirect()->route('panel.rentals.show', $rental)->with('success', $sum > 0 ? __('rental_handovers.done.extras', ['amount' => Money::show($sum)]) : __('rental_handovers.done.no_extras'));
        });
    }
}
