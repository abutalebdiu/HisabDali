<?php

namespace App\Modules\EduFees\Support;

use App\Models\Business;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Houses;
use Illuminate\Support\Facades\DB;

/**
 * M73.02, M74.02 The fees of a new month set by themselves: on its first
 * day, or on the next two when the server slept. Only where a monthly fee has
 * a sum, the switch is on and nobody set the month before. Added by hand (batch 43).
 */
final class MonthRun
{
    private const UNTIL = 3;

    /** @return int in how many houses a month was set */
    public static function run(): int
    {
        $month = Charges::thisMonth();
        $done = 0;

        if ((int) substr(Charges::today(), 8) > self::UNTIL) {
            return 0;
        }

        $waiting = DB::table('edu_fee_heads as h')->join('edu_fee_rates as r', 'r.head_id', '=', 'h.id')->join('businesses as b', 'b.id', '=', 'h.business_id')->where('b.status', 'active')
            ->where('h.kind', 'monthly')->where('h.state', 'active')->where('r.amount_paisa', '>', 0)->where('r.starts_on', '<=', $month)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('edu_fee_months as m')->whereColumn('m.business_id', 'h.business_id')->whereColumn('m.house', 'h.house')->where('m.month', $month))
            // The office took this month back: it is set again by hand only.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('edu_charges as c')->whereColumn('c.business_id', 'h.business_id')->whereColumn('c.house', 'h.house')->where('c.month', $month)->where('c.void_why', EduCharge::BACK))
            ->distinct()->orderBy('h.business_id')->orderBy('h.house')->get(['h.business_id', 'h.house']);

        foreach ($waiting as $w) {
            $business = Business::query()->find($w->business_id);

            if ($business === null || ! in_array($w->house, Houses::on($business), true) || ! FeeSettings::of($business, $w->house)['auto']) {
                continue;
            }

            try {
                Charges::openMonth($business, $w->house, $month, null);
                $done++;
            } catch (EduException) {
                // Its rates were taken away between the two looks: nothing to set.
            } catch (\Throwable $e) {
                // One school must not stop the others; the next hour tries again.
                report($e);
            }
        }

        return $done;
    }
}
