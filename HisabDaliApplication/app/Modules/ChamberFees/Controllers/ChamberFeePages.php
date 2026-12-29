<?php

namespace App\Modules\ChamberFees\Controllers;

use App\Models\Business;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What the pages of the visit fees share. Added by hand (batch 44). */
trait ChamberFeePages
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
        } catch (ChamberException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (PostingException|VoucherException $e) {
            return back()->withInput()->withErrors([$e instanceof VoucherException && $e->field() === 'reason' ? 'reason' : 'form' => (string) Vouchers::message($e)]);
        }
    }

    /** A day of the address, or null when it is none. */
    private static function dayAsked(Request $request): ?string
    {
        $day = (string) BanglaInput::digits(is_string($request->query('day')) ? $request->query('day') : '');

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : null;
    }
}
