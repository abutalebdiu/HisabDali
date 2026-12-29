<?php

namespace App\Modules\MosquePay\Controllers;

use App\Models\Business;
use App\Modules\EduStudents\Support\WhoseMobile;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\MosquePay\Support\PayException;
use App\Modules\MosquePay\Support\PayHouses;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;

/** What the pages of M48.03 share. Added by hand (batch 30). */
trait PayPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Back with the words of a refusal. @param Closure(): mixed $do */
    private function doing(Closure $do, string $back): mixed
    {
        try {
            return $do();
        } catch (PayException|PostingException|VoucherException $e) {
            [$field, $words] = match (true) {
                // Whose number it is, only for who finds this person anyway (batch 43).
                $e instanceof PayException => [$e->field, in_array($e->reason, ['mobile_taken', 'mobile_taken_other'], true) && ! WhoseMobile::told(request()->input('mobile')) ? WhoseMobile::hidden($e->reason === 'mobile_taken') : $e->userMessage()],
                $e instanceof VoucherException && $e->field() === 'fund_id' => ['fund_id', $e->getMessage()],
                default => ['form', (string) Vouchers::message($e)],
            };

            return redirect()->to($back)->withInput()->withErrors([$field => $words]);
        }
    }

    private static function mayManage(): bool
    {
        return PayHouses::allows('manage');
    }

    /** May something be taken back here, and does the business not keep that for its owner? */
    private static function mayUndo(): bool
    {
        return self::mayManage() && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }
}
