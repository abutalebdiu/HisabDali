<?php

namespace App\Modules\ConBills\Controllers;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ConBills\Support\BillException;
use App\Modules\ConBills\Support\ConBooks;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/** M45.05 What the pages of bills, money and securities share: the business, a project the member may see, and a refusal in words. Added by hand (batch 28). */
trait ForContractor
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** A project of this business that the member may see, or 404. */
    private static function seenProject(mixed $id): ConProject
    {
        return Projects::seen(self::business())->with(['party', 'operation'])->findOrFail(is_string($id) && Str::isUuid($id) ? $id : (string) Str::uuid());
    }

    /** The project of the address, or null when none (or a wrong one) is named. */
    private static function picked(mixed $id): ?ConProject
    {
        return is_string($id) && Str::isUuid($id) ? Projects::seen(self::business())->with(['party', 'operation'])->find($id) : null;
    }

    private static function mayUse(?ConProject $project): void
    {
        abort_unless($project !== null && Projects::mayUse($project), 404);
    }

    /** @param Closure(): RedirectResponse $do @param array<string, string> $boxes a refusal's box => the box of this form */
    private function trying(Closure $do, ?string $back = null, array $boxes = []): RedirectResponse
    {
        try {
            return $do();
        } catch (BillException|VoucherException|PostingException $e) {
            $words = $e instanceof BillException ? $e->userMessage() : (string) Vouchers::message($e);
            $at = match (true) {
                $e instanceof BillException => $e->field,
                $e instanceof VoucherException => ['voucher_date' => 'day'][$e->field() ?? ''] ?? $e->field() ?? 'form',
                default => 'form',
            };

            return ($back === null ? back() : redirect()->to($back))->withInput()->withErrors([$boxes[$at] ?? $at => $words])->with('error', $words);
        }
    }

    /** A voucher of this part is taken back on one of its own pages. */
    private static function takeBack(Voucher $voucher, string $why, string $userId): void
    {
        abort_unless(in_array($voucher->voucher_type, ConBooks::TYPES, true), 404);
        VoucherAccess::assertMayTakeBack();
        Vouchers::reverse($voucher, $why, $userId);
    }
}
