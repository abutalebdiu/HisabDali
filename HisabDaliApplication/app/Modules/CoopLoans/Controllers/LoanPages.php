<?php

namespace App\Modules\CoopLoans\Controllers;

use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Support\LoanRequests;
use App\Modules\CoopMembers\Controllers\CoopPages;
use App\Modules\Loans\Support\LoanException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;

/** M49.03 What the pages of members' loans share. Added by hand (batch 30). */
trait LoanPages
{
    use CoopPages;

    private static function loan(string $id): CoopLoan
    {
        return LoanRequests::query(self::business())->with(['party', 'loan.firstVoucher', 'guarantors', 'creator:id,name', 'decider:id,name'])->findOrFail($id);
    }

    /** As trying(), also for what M13.05 refuses. @param Closure(): mixed $do */
    private function step(Closure $do): mixed
    {
        return $this->trying(function () use ($do) {
            try {
                return $do();
            } catch (LoanException $e) {
                return back()->withInput()->withErrors(['coop' => $e->userMessage()])->with('error', $e->userMessage());
            } catch (VoucherException $e) {
                // The reason of an undo that is too short, or that only the owner may undo.
                return back()->withInput()->withErrors([$e->field() === 'reason' ? 'reason' : 'coop' => $e->getMessage()])->with('error', $e->getMessage());
            }
        });
    }

    private static function assertMayUndo(): void
    {
        VoucherAccess::assertMayTakeBack();
    }
}
