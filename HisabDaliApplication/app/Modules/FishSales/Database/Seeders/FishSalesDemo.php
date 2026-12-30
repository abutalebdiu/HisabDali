<?php

namespace App\Modules\FishSales\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\FishArots\Models\FishArot;
use App\Modules\FishArots\Support\Arots;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Support\FishSales;
use App\Modules\FishSales\Support\Slips;
use App\Modules\FishSales\Support\Water;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M85.04 Part of the demo of a fish farm (FishDemoSeeder): an arotdar, one harvest with its slip, one still without, one to a wholesale buyer. Everything is invented. A farm that has a harvest already is left as it is. Added by hand (batch 47). */
final class FishSalesDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $batches = Water::running($business);
        $waits = Records::waitingMany($batches->map(fn (LivestockBatch $b) => (string) $b->livestock_unit_id)->values()->all(), $day(6));
        // A pond that ran a week ago, with fish enough and no days after a medicine.
        $batch = $batches->first(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString() <= $day(6) && $b->kinds->isNotEmpty() && ! isset($waits['b-'.$b->getKey()]) && (Heads::of($b)->kinds[(string) $b->kinds->first()->getKey()] ?? 0) >= 600);

        if ($batch === null || FishSale::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        DB::transaction(function () use ($business, $userId, $batch, $day) {
            $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
            $arot = FishArot::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->first() ?? Arots::add($business, ['party_name' => 'হারুন আড়তদার (নমুনা)', 'arot_name' => 'নমুনা মৎস্য আড়ত', 'market' => 'নমুনা বাজার', 'commission_pct' => '3', 'note' => 'নমুনা'], $userId);
            $kind = (string) $batch->kinds->first()->getKey();
            $one = Water::weight($batch, $kind) ?? 0.4;
            $row = fn (string $kg, string $grade, array $price = []) => [['batch_id' => (string) $batch->getKey(), 'kind_id' => $kind, 'grade' => $grade, 'kg' => $kg, 'pieces' => (int) round((float) $kg / $one)] + $price];
            $make = fn (string $what, int $ago, array $rows, array $data) => FishSales::write($business, ['form_key' => (string) Str::uuid(), 'kind' => $what, 'done_on' => $day($ago), 'rows' => $rows, 'note' => 'নমুনা'] + $data, $userId);

            $sold = $make(FishSale::AROT, 6, $row('80', 'বড়'), ['party_id' => (string) $arot->party_id, 'crates' => 4, 'costs' => ['net' => 50000, 'labour' => 120000, 'carriage' => 80000], 'cost_account_id' => $cash]);
            Slips::write($sold, ['form_key' => (string) Str::uuid(), 'sold_on' => $day(5), 'slip_no' => '১১২', 'rows' => [(string) $sold->rows()->value('id') => ['kg' => '78.5', 'rate_paisa' => 22000, 'rate_by' => 'kg']], 'commission_pct' => '3', 'kept' => ['ice' => 15000, 'toll' => 10000], 'pay' => 'part', 'paid_paisa' => 1000000, 'payment_account_id' => $cash, 'note' => 'নমুনা'], $userId);
            $make(FishSale::AROT, 4, $row('60', 'মাঝারি'), ['party_id' => (string) $arot->party_id, 'crates' => 3]);
            $make(FishSale::WHOLESALE, 2, $row('40', 'মাঝারি', ['rate_paisa' => 20500, 'rate_by' => 'kg']), ['party_name' => 'মতিন পাইকার (নমুনা)', 'pay' => 'part', 'paid_paisa' => 500000, 'payment_account_id' => $cash]);
        });
    }
}
