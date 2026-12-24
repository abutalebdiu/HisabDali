<?php

namespace App\Modules\Funds\Controllers;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M48.05, M48.04 A refusal goes back to the form in words, at its box. Added by hand (batch 30). */
trait SaysNo
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** @param Closure(): RedirectResponse $do @param array<string, string> $boxes a refusal's box => the box of this form */
    private function trying(Closure $do, array $boxes = [], string $else = 'form'): RedirectResponse
    {
        try {
            return $do();
        } catch (CommunityException|FlatException|VoucherException|PostingException $e) {
            $own = $e instanceof CommunityException || $e instanceof FlatException;
            $words = $own ? $e->userMessage() : (string) Vouchers::message($e);
            $at = $own ? $e->field : ($e instanceof VoucherException ? ($e->field() ?? $else) : $else);

            return back()->withInput()->withErrors([$boxes[$at] ?? $at => $words])->with('error', $words);
        }
    }
}
