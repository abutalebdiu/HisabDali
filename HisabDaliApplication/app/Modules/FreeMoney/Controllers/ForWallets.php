<?php

namespace App\Modules\FreeMoney\Controllers;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M47.03 What the pages of wallets, withdrawals and rates share: the business, and a refusal in words at its box. Added by hand (batch 29). */
trait ForWallets
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** @param Closure(): RedirectResponse $do @param array<string, string> $boxes a refusal's box => the box of this form */
    private function trying(Closure $do, array $boxes = []): RedirectResponse
    {
        try {
            return $do();
        } catch (FreeException|VoucherException|PostingException $e) {
            $words = $e instanceof FreeException ? $e->userMessage() : (string) Vouchers::message($e);
            $at = $e instanceof FreeException ? $e->field : ($e instanceof VoucherException ? ($e->field() ?? 'form') : 'form');

            return back()->withInput()->withErrors([$boxes[$at] ?? $at => $words])->with('error', $words);
        }
    }

    /** A voucher of a wallet or a withdrawal is taken back on its own page. */
    private static function takeBack(?Voucher $voucher, string $why, string $userId): void
    {
        abort_unless($voucher !== null && in_array($voucher->voucher_type, ['free_wallet', 'free_withdraw'], true), 404);
        VoucherAccess::assertMayTakeBack();
        Vouchers::reverse($voucher, $why, $userId);
    }
}
