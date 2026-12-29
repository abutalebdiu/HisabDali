<?php

namespace App\Modules\EduPay\Controllers;

use App\Models\Business;
use App\Modules\EduPay\Support\PayException;
use App\Modules\EduPay\Support\PaySettings;
use App\Modules\EduPay\Support\Reckon;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What the pages of M74.04 share. Added by hand (batch 44). */
trait PayPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Back with the words of a refusal. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do, string $back): RedirectResponse
    {
        try {
            return $do();
        } catch (PayException|PostingException|VoucherException $e) {
            return redirect()->to($back)->withInput()->withErrors($e instanceof PayException ? [$e->field => $e->userMessage()] : ['form' => (string) Vouchers::message($e)]);
        }
    }

    private static function mayManage(): bool
    {
        return Access::allows('education.coaching.pay.manage');
    }

    /** May something be taken back here, and does the business not keep that for its owner? */
    private static function mayUndo(): bool
    {
        return self::mayManage() && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }

    /** ?month=2027-01, also in Bangla digits; null when it is none that can be reckoned. */
    private static function askedMonth(Request $request): ?string
    {
        $asked = $request->query('month');
        $asked = is_string($asked) ? trim((string) BanglaInput::digits($asked)) : '';
        $today = CarbonImmutable::parse(Reckon::today());

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $asked) && $asked <= $today->format('Y-m') && $asked >= $today->startOfMonth()->subMonths(PaySettings::get('months_back'))->format('Y-m') ? $asked : null;
    }
}
