<?php

namespace App\Modules\Hatchery\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Hatchery\Support\Broods;
use App\Modules\Hatchery\Support\HatchCosts;
use App\Modules\Hatchery\Support\HatchSales;
use App\Modules\Hatchery\Support\Lots;
use App\Modules\Hatchery\Support\Rounds;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.05 Local demo of a hatchery for the farm of FishDemoSeeder: two groups
 * of brood fish, one finished round with costs, spawn, fry and sales, and one
 * that goes on. Every number and name is invented and marked নমুনা; none is a
 * figure to go by. Once only. Added by hand (batch 47).
 */
final class HatcheryDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (Broods::query($business)->exists() || Rounds::query($business)->exists()) {
            return;
        }

        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $key = fn () => ['form_key' => (string) Str::uuid(), 'note' => 'নমুনা'];

        DB::transaction(function () use ($business, $userId, $cash, $day, $key) {
            $rui = Broods::create($business, $key() + ['species' => 'রুই', 'origin' => 'river', 'origin_note' => 'নমুনা নদী', 'since' => $day(60), 'females' => 12, 'males' => 14, 'place' => 'ব্রুড ট্যাংক (নমুনা)'], $userId);
            Broods::create($business, $key() + ['species' => 'কাতলা', 'origin' => 'own', 'since' => $day(60), 'females' => 6, 'males' => 6, 'place' => 'ব্রুড ট্যাংক (নমুনা)'], $userId);

            $run = Rounds::open($business, $key() + ['hatch_brood_id' => (string) $rui->getKey(), 'day' => $day(40), 'females' => 5, 'males' => 5, 'injection' => 'হরমোন (নমুনা)', 'by_whom' => 'নমুনা টেকনিশিয়ান', 'place' => 'সার্কুলার ট্যাংক (নমুনা)', 'eggs_gram' => 4000], $userId);
            HatchCosts::write($run, $key() + ['kind' => 'hormone', 'source' => 'bought', 'name' => 'হরমোন (নমুনা)', 'day' => $day(40), 'cost_paisa' => 250000, 'payment_account_id' => $cash, 'from_whom' => 'নমুনা ঔষধের দোকান'], $userId);
            HatchCosts::write($run, $key() + ['kind' => 'oxygen', 'source' => 'bought', 'name' => 'অক্সিজেন (নমুনা)', 'day' => $day(37), 'cost_paisa' => 120000, 'payment_account_id' => $cash], $userId);
            $spawn = Lots::make($run, $key() + ['stage' => 'spawn', 'qty' => 2400, 'day' => $day(36)], $userId);
            $fry = Lots::nurse($spawn, $key() + ['qty' => 900, 'day' => $day(35), 'place' => 'নার্সারি (নমুনা)', 'pieces' => 60000, 'counted_on' => $day(12), 'size' => 'ধানি'], $userId);
            $sell = fn (int $ago, array $lines, array $data) => HatchSales::write($business, $data + $key() + ['day' => $day($ago), 'lines' => $lines, 'payment_account_id' => $cash], $userId);
            $sell(35, [['lot_id' => (string) $spawn->getKey(), 'qty' => '1200', 'unit' => 'gram', 'rate_paisa' => 300]], ['pay' => 'now']);
            $sell(10, [['lot_id' => (string) $fry->getKey(), 'qty' => '20', 'unit' => 'thousand', 'rate_paisa' => 60000, 'free' => 1000]], ['pay' => 'part', 'paid_paisa' => 800000, 'party_name' => 'নার্সারি ক্রেতা (নমুনা)', 'carriage_paisa' => 50000]);
            Lots::write($fry, ['kind' => 'dead', 'qty' => 1500, 'day' => $day(8)] + $key(), $userId);
            Rounds::finish($run, $day(12), 'নমুনা ব্যাচ', $userId);

            Rounds::open($business, $key() + ['species' => 'কাতলা', 'day' => $day(2), 'injection' => 'হরমোন (নমুনা)', 'place' => 'সার্কুলার ট্যাংক (নমুনা)'], $userId);
        });
    }
}
