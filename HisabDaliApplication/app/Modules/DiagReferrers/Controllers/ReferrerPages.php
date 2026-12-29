<?php

namespace App\Modules\DiagReferrers\Controllers;

use App\Models\Business;
use App\Modules\DiagReferrers\Support\ReferralException;
use App\Modules\Sales\Support\SalesForms;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Http\RedirectResponse;

/** What the pages of M77.03 share. Added by hand (batch 45). */
trait ReferrerPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Does it, or goes back to the form with the words of a refusal. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (ReferralException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }

    /** A day out of the address, also in Bangla digits; $else when it is none. */
    private static function dayOf(mixed $typed, string $else): string
    {
        $typed = is_string($typed) ? trim((string) BanglaInput::digits($typed)) : '';

        return preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $typed, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $typed : $else;
    }
}
