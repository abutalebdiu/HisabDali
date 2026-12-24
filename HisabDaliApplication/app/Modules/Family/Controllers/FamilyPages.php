<?php

namespace App\Modules\Family\Controllers;

use App\Models\Business;
use App\Modules\Family\Support\FamilyException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M53 What the pages of a family share: the business, and a refusal in words at its box. Added by hand (batch 32). */
trait FamilyPages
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
        } catch (FamilyException|VoucherException|PostingException $e) {
            $words = $e instanceof FamilyException ? $e->userMessage() : (string) Vouchers::message($e);
            $at = match (true) {
                $e instanceof FamilyException => $e->field,
                $e instanceof VoucherException => ['voucher_date' => 'day', 'notes' => 'words'][$e->field()] ?? 'form',
                default => 'form',
            };

            return back()->withInput()->withErrors([$at => $words])->with('error', $words);
        }
    }
}
