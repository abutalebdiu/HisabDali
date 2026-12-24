<?php

namespace App\Modules\Flats\Controllers;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\RegularDues\Support\DuesException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What the pages of a building (M50) share. Added by hand (batch 31). */
trait FlatPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Back with the words of a refusal; session "ask" says which yes the form has to ask for. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do, string $back): RedirectResponse
    {
        try {
            return $do();
        } catch (FlatException|DuesException|PostingException|VoucherException|CommunityException $e) {
            [$field, $words] = match (true) {
                // Whose number it is, only for whoever may see people in M10.
                $e instanceof CommunityException => [$e->field, in_array($e->reason, ['mobile_other', 'mobile_used'], true) && ! self::mobiles() ? (string) __('flats.errors.mobile_hidden') : $e->userMessage()],
                $e instanceof FlatException, $e instanceof DuesException => [$e->field, $e->userMessage()],
                default => [$e instanceof VoucherException && $e->field() === 'reason' ? 'reason' : 'form', (string) Vouchers::message($e)],
            };

            return redirect()->to($back)->withInput()->withErrors([$field => $words])->with('ask', $e instanceof CommunityException ? (['mobile_other' => 'same', 'same_name' => 'again'][$e->reason] ?? null) : null);
        }
    }

    /** Words of a search. */
    private static function words(Request $request, string $key = 'q'): string
    {
        return mb_substr(trim(is_string($request->query($key)) ? $request->query($key) : ''), 0, 60);
    }

    private static function mobiles(): bool
    {
        return Access::allows('core.party.party.view');
    }
}
