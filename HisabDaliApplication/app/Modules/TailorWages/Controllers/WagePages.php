<?php

namespace App\Modules\TailorWages\Controllers;

use App\Models\Business;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\TailorWages\Support\WageException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/** What the pages of M62.04 share. Added by hand (batch 38). */
trait WagePages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Does it, or goes back to the form with the words of a refusal. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do, ?string $back = null): RedirectResponse
    {
        try {
            return $do();
        } catch (WageException|PostingException|VoucherException $e) {
            [$field, $words] = $e instanceof WageException ? [$e->field, $e->userMessage()] : [$e instanceof VoucherException && $e->field() === 'reason' ? 'reason' : 'form', (string) Vouchers::message($e)];

            return ($back === null ? back() : redirect()->to($back))->withInput()->withErrors([$field => $words]);
        }
    }

    private static function mayManage(): bool
    {
        return Access::allows('commerce.tailoring.wage.manage');
    }

    /** May something be taken back here, and does the business not keep that for its owner? */
    private static function mayUndo(): bool
    {
        return self::mayManage() && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }

    /** A row of this business, or 404. */
    private static function own(Model $row): void
    {
        abort_unless((string) $row->business_id === (string) self::business()->getKey(), 404);
    }
}
