<?php

namespace App\Modules\BrickDadons\Controllers;

use App\Models\Business;
use App\Modules\BrickDadons\Support\DadonException;
use App\Modules\HomeSavings\Support\HomeException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Loans\Support\LoanException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\WageException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/** What the pages of M72.03 share. Added by hand (batch 42). */
trait DadonPages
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
        } catch (DadonException|WageException|HomeException|LoanException|PostingException|VoucherException $e) {
            [$field, $words] = match (true) {
                $e instanceof LoanException => [$e->field(), $e->userMessage()],
                $e instanceof VoucherException, $e instanceof PostingException => [$e instanceof VoucherException && $e->field() === 'reason' ? 'reason' : 'form', (string) Vouchers::message($e)],
                default => [$e->field, $e->userMessage()],
            };

            return back()->withInput()->withErrors([$field => $words]);
        }
    }

    private static function mayManage(): bool
    {
        return Access::allows('commerce.brick.dadon.manage');
    }

    /** What somebody earns and is owed is seen by who may see wages. */
    private static function seesWages(): bool
    {
        return Access::allows('commerce.brick.wage.view');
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
