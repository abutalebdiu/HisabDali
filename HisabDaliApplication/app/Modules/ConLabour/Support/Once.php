<?php

namespace App\Modules\ConLabour\Support;

use Illuminate\Support\Facades\DB;

/** A form sent twice waits here for its first sending; inside a transaction. Added by hand (batch 28). */
final class Once
{
    public static function hold(string $businessId, string $key): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['con_labour.'.$businessId.'.'.$key]);
    }
}
