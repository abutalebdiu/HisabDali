<?php

namespace App\Modules\MfsCommissions\Controllers;

use App\Modules\MfsFloats\Controllers\RefusesMfs;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** What the pages of M65.03 and M65.04 share, beside RefusesMfs. Added by hand (batch 39). */
trait AgentPages
{
    use RefusesMfs;

    /** May something be taken back here, and does the business not keep that for its owner? */
    private static function mayUndo(string $permission): bool
    {
        return Access::allows($permission) && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }

    /** A row of this business, or 404. */
    private static function own(Model $row): void
    {
        abort_unless((string) $row->business_id === (string) self::business()->getKey(), 404);
    }

    /** An id out of the address, or null. */
    private static function asked(Request $request, string $key): ?string
    {
        return is_string($request->query($key)) && Str::isUuid($request->query($key)) ? strtolower((string) $request->query($key)) : null;
    }
}
