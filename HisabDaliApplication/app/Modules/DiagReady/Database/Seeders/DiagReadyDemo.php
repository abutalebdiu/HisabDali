<?php

namespace App\Modules\DiagReady\Database\Seeders;

use App\Models\Business;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagReady\Support\Ready;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Local demo for M77.05, called by DiagBills\Database\Seeders\DiagDemoSeeder:
 * papers of the older bills were handed over the day after, two bills wait to
 * be collected, those of the last days are not ready. No patient and no SMS:
 * the gate stays shut. Added by hand (batch 45).
 */
final class DiagReadyDemo
{
    public static function fill(Business $b, string $userId): void
    {
        $bills = Bills::query($b)->open()->orderBy('number')->get();
        $old = $bills->slice(0, -8);

        // In the past, so written past Ready, which knows only "now".
        foreach ($old as $bill) {
            $ready = CarbonImmutable::parse($bill->day->toDateString().' 19:00', 'Asia/Dhaka');
            DB::table('diag_bill_lines')->where('bill_id', $bill->getKey())->where('state', 'on')->update(['ready_at' => $ready->utc(), 'handed_at' => $ready->addDay()->setTime(10, 30)->min(CarbonImmutable::now())->utc(), 'handed_how' => $bill->number % 4 === 0 ? 'slip' : 'self']);
        }

        $bills->slice(-8, 2)->each(fn (DiagBill $bill) => Ready::mark($b, $bill, null, $userId));
    }
}
