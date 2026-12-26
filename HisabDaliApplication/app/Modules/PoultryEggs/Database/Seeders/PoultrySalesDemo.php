<?php

namespace App\Modules\PoultryEggs\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Records;
use App\Modules\PoultryEggs\Support\EggStore;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryProfit\Support\CostShares;
use App\Modules\PoultrySales\Models\PoultrySale;
use App\Modules\PoultrySales\Support\FarmSales;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M57.04, M57.05 Local demo of eggs and sales for the farm of
 * PoultryDemoSeeder: 20 days of eggs of its layers, eggs, litter and bags sold,
 * a bill shared. Every number and name is invented and marked নমুনা. Once only.
 * Added by hand (batch 35).
 */
final class PoultrySalesDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $layers = Flocks::running($business)->first(fn (LivestockBatch $b) => Flocks::use($b) === 'layer');

        if ($layers === null || PoultrySale::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $account = fn (string $code) => (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $key = fn () => ['form_key' => (string) Str::uuid()];
        $from = min(19, (int) $layers->operation->starts_on->startOfDay()->diffInDays(CarbonImmutable::parse($day(0))));

        DB::transaction(function () use ($business, $userId, $layers, $account, $day, $key, $from) {
            foreach (range($from, 0) as $ago) {
                // Invented: a little up and down.
                foreach (['morning' => 318 + $ago * 7 % 23, 'evening' => 92 - $ago * 5 % 17] as $time => $good) {
                    Records::write($layers->unit, $layers, 'eggs', $key() + ['done_on' => $day($ago), 'qty' => $good, 'broken' => $time === 'morning' ? $ago % 4 : 0, 'time' => $time], $userId);
                }
            }

            $sell = fn (int $ago, array $data) => $ago > $from ? null : FarmSales::write($business, $data + $key() + ['done_on' => $day($ago), 'pay' => 'now', 'payment_account_id' => $account('1010'), 'cut_paisa' => 0, 'note' => 'নমুনা'], $userId);

            foreach ([16 => 38, 12 => 52, 8 => 54, 4 => 53] as $ago => $trays) {
                $sell($ago, ['what' => 'eggs', 'count' => (string) $trays, 'count_unit' => 'tray', 'rate_paisa' => 30000, 'price_by' => 'tray', 'party_name' => 'ডিমের আড়ত (নমুনা)'] + ($ago === 4 ? ['pay' => 'part', 'paid_paisa' => 1000000] : []));
            }

            $sell(2, ['what' => 'eggs', 'count' => '10', 'count_unit' => 'dozen', 'rate_paisa' => 12600, 'price_by' => 'dozen']);
            $sell(6, ['what' => 'litter', 'batch_id' => (string) $layers->getKey(), 'count' => '25', 'count_unit' => 'bag', 'rate_paisa' => 5000, 'price_by' => 'unit', 'party_name' => 'মাছচাষি (নমুনা)']);
            $sell(5, ['what' => 'bags', 'count' => '40', 'count_unit' => 'piece', 'rate_paisa' => 1200, 'price_by' => 'unit']);
            EggStore::write($business, $key() + ['what' => 'home', 'pieces' => 30, 'done_on' => $day(3), 'note' => 'নমুনা'], $userId);
            EggStore::write($business, $key() + ['what' => 'broken', 'pieces' => 6, 'done_on' => $day(1), 'note' => 'নমুনা'], $userId);
            CostShares::write($business, $key() + ['account_id' => $account('5140'), 'amount_paisa' => 360000, 'from' => $day(30), 'to' => $day(1), 'done_on' => $day(1), 'payment_account_id' => $account('1010'), 'note' => '(নমুনা বিদ্যুৎ বিল)'], $userId);
        });
    }
}
