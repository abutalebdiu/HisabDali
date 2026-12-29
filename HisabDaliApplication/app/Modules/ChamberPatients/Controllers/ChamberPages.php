<?php

namespace App\Modules\ChamberPatients\Controllers;

use App\Models\Business;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M76.01 What the pages of a chamber share: what is refused comes back to the form in plain words, what is only asked with a box to tick (its field is "sure" or "again"). Added by hand (batch 44). */
trait ChamberPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (ChamberException $e) {
            $back = back()->withInput()->withErrors([$e->field => $e->userMessage()]);

            return $e->asks ? $back : $back->with('error', $e->userMessage());
        }
    }

    /** A day out of the address, also in Bangla digits; $else when it is none. */
    private static function dayOf(Request $request, string $key, string $else): string
    {
        $typed = $request->input($key);
        $typed = is_string($typed) ? trim((string) BanglaInput::digits($typed)) : '';

        return preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $typed, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $typed : $else;
    }
}
