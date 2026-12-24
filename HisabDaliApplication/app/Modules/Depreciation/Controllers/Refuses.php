<?php

namespace App\Modules\Depreciation\Controllers;

use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Depreciation\Support\DepreciationException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Does it, or goes back with the words of what was refused. Added by hand (batch 25). */
trait Refuses
{
    private function doing(Closure $do, string $field = 'reason', ?string $back = null): RedirectResponse|View
    {
        try {
            return $do();
        } catch (DepreciationException|VoucherException|PostingException|AssetRuleException $e) {
            $to = $back === null ? back() : redirect()->to($back);

            // Batch 30 (M48.05): a fund that is short is told at the fund.
            $field = $e instanceof VoucherException && in_array($e->field(), ['fund_id', 'fund_sure'], true) ? $e->field() : $field;

            return $to->withInput()->withErrors([$e instanceof DepreciationException && $e->field !== 'book' ? $e->field : $field => self::words($e)]);
        }
    }

    private static function words(\Throwable $e): string
    {
        return match (true) {
            $e instanceof DepreciationException => $e->userMessage(),
            $e instanceof AssetRuleException => $e->getMessage(),
            default => (string) Vouchers::message($e),
        };
    }

    /** Taking back is the owner's alone where the business wants it so (settings of the ledger). */
    private function ownersOnly(): ?RedirectResponse
    {
        return VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() ? back()->with('error', __('vouchers.owner_must_reverse')) : null;
    }
}
