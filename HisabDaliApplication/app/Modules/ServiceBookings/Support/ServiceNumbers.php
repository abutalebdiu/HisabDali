<?php

namespace App\Modules\ServiceBookings\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The next SB-YYMMDD-0001. A booking (service_bookings) and a request sent
 * without choosing anybody (site_messages) use the same row of numbers,
 * because both open at /services/bookings/{number}. Call it inside a
 * transaction, last of all locks: whoever comes at the same moment waits for
 * its end. Added by hand (batch 22).
 */
final class ServiceNumbers
{
    public static function next(): string
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('services.number'))");
        $stem = 'SB-'.Carbon::now('Asia/Dhaka')->format('ymd').'-';
        $last = 0;

        foreach (['service_bookings', 'site_messages'] as $table) {
            $number = DB::table($table)->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');
            $last = max($last, (int) substr((string) $number, strlen($stem)));
        }

        return $stem.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
