<?php

namespace App\Modules\FatCosts\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\DairyCosts\Models\DairyFeeding;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCosts\Support\FatFarm;
use App\Modules\FatCosts\Support\FatFeedings;
use App\Modules\FatCosts\Support\LabourShares;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use Illuminate\Support\Str;

/** M59.02 Local demo only: a week of feed, one treatment and one wage of the demo fattening farm; everything invented. Called by FatDemoSeeder with the business open. Twice does nothing. Added by hand (batch 36). */
final class FatCostsDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $day = fn (int $n) => now('Asia/Dhaka')->subDays($n)->toDateString();
        $account = fn (string $code) => (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');
        $cash = $account('1010');
        $units = FatCattle::all($business);

        if ($cash === '' || $units->isEmpty() || DairyFeeding::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $since = $units->max(fn (LivestockUnit $u) => FatFarm::since($u));
        $weighed = array_filter(FatFarm::weights($business, $units->map(fn (LivestockUnit $u) => (string) $u->getKey())->all()), fn (array $w) => $w['last'] !== null) !== [];

        // Only days on which every animal was on the farm.
        for ($n = 6; $n >= 0; $n--) {
            if ($since > $day($n)) {
                continue;
            }

            FatFeedings::write($business, ['form_key' => (string) Str::uuid(), 'done_on' => $day($n), 'name' => 'খড় (নমুনা)', 'qty' => '25', 'unit' => 'kg', 'source' => 'none', 'who' => 'all'], $userId);
            FatFeedings::write($business, ['form_key' => (string) Str::uuid(), 'done_on' => $day($n), 'name' => 'ভুসি (নমুনা)', 'qty' => '15', 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => Money::toPaisa('750'), 'pay' => 'now', 'payment_account_id' => $cash, 'who' => 'all', 'by_weight' => $weighed], $userId);
        }

        $since > $day(6) || Records::write($units->last(), null, 'worming', ['form_key' => (string) Str::uuid(), 'done_on' => $day(6), 'name' => 'কৃমির ওষুধ (নমুনা)', 'by_whom' => 'ডাক্তার (নমুনা)', 'source' => 'bought', 'cost_paisa' => 20000, 'pay' => 'now', 'payment_account_id' => $cash], $userId);
        ($wage = $account('5140')) === '' || LabourShares::write($business, ['form_key' => (string) Str::uuid(), 'account_id' => $wage, 'amount_paisa' => 600000, 'from' => max($since, $day(30)), 'to' => $day(1), 'done_on' => $day(0), 'payment_account_id' => $cash, 'note' => '(নমুনা)'], $userId);
    }
}
