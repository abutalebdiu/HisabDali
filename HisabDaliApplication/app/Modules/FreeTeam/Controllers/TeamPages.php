<?php

namespace App\Modules\FreeTeam\Controllers;

use App\Models\Business;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Support\Str;

/** What the pages of M47.04 share. Added by hand (batch 29). */
trait TeamPages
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
        } catch (FreeException|PostingException|VoucherException $e) {
            [$field, $words] = $e instanceof FreeException ? [$e->field, $e->userMessage()] : ['form', (string) Vouchers::message($e)];

            return redirect()->to($back)->withInput()->withErrors([$field => $words]);
        }
    }

    /** A project the member may see, else 404. */
    private function project(mixed $id): FreeProject
    {
        abort_unless(is_string($id) && Str::isUuid($id), 404);

        return Projects::seen(self::business())->with(['party', 'operation'])->findOrFail($id);
    }

    /** May something be taken back here, and does the business not keep that for its owner? */
    private static function mayUndo(): bool
    {
        return Access::allows('service.freelance.team.manage') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }
}
