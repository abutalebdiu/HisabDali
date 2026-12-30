<?php

namespace App\Modules\DataRetention\Support;

use Illuminate\Support\Facades\DB;

/**
 * M26.06 Closed businesses whose six years after the last entry are over: only listed, with the day. Deleting a whole
 * business is not built (none can be due before 2032). Those on hold are left out (AC-M26.06-03). Added by hand (batch 49).
 */
final class ClosedBusinesses
{
    /** @return array{months: ?int, rows: list<object{id: string, name: string, last_on: string, due_on: string}>, closed: int} */
    public static function due(): array
    {
        $months = Periods::of('closed_business');
        $closed = DB::table('businesses')->where('status', 'closed')->whereNotNull('closed_at')->count();

        if ($months === null || $closed === 0) {
            return ['months' => $months, 'rows' => [], 'closed' => $closed];
        }

        $last = "greatest((businesses.closed_at at time zone 'UTC' at time zone 'Asia/Dhaka')::date, coalesce((select max(v.voucher_date) from vouchers v where v.business_id = businesses.id), (businesses.closed_at at time zone 'UTC' at time zone 'Asia/Dhaka')::date))";
        $rows = Holds::free(DB::table('businesses'), 'closed_business', 'id')->where('status', 'closed')->whereNotNull('closed_at')
            ->whereRaw($last.' < ?', [Periods::cut($months)->toDateString()])
            ->selectRaw("id, name, {$last}::text as last_on, ({$last} + make_interval(months => ?))::date::text as due_on", [$months])->orderBy('due_on')->orderBy('id')->limit(200)->get()->all();

        return ['months' => $months, 'rows' => $rows, 'closed' => $closed];
    }

}
