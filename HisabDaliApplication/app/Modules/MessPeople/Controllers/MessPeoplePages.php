<?php

namespace App\Modules\MessPeople\Controllers;

use App\Models\Business;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Mess\Support\MessException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M54.01 What the pages of the people of a mess share: the mess, and a refusal in words at its box. Added by hand (batch 33). */
trait MessPeoplePages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** @param Closure(): RedirectResponse $do */
    private function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MessException $e) {
            // A question ("is it the same person?") comes back with a box to tick at its place.
            $ask = ['mess_people.errors.mobile_other' => 'same', 'mess_people.errors.same_name' => 'again'][$e->key] ?? null;

            return back()->withInput()->withErrors([$e->field => $e->getMessage()])->with('error', $e->getMessage())->with('mess_ask', $ask === null ? null : [$e->field => $ask]);
        } catch (VoucherException|PostingException $e) {
            $words = (string) Vouchers::message($e);

            return back()->withInput()->withErrors(['opening' => $words])->with('error', $words);
        }
    }
}
