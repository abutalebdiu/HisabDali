<?php

namespace App\Modules\DairyCosts\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\DairyCosts\Models\DairyFeeding;
use App\Modules\DairyCosts\Support\Feedings;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use Illuminate\Support\Str;

/** M58.04 Local demo only: a week of feed and one treatment of the demo dairy farm; everything invented. Called by DairyDemoSeeder with the business open. Twice does nothing. Added by hand (batch 35). */
final class DairyCostsDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $day = fn (int $n) => now('Asia/Dhaka')->subDays($n)->toDateString();
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
        // Only days on which every cow was on the farm.
        $since = Cows::all($business)->max(fn (LivestockUnit $u) => $u->got_on?->toDateString());

        if ($cash === '' || Cows::all($business)->isEmpty() || DairyFeeding::query()->where('business_id', $business->getKey())->exists()) {
            return;
        }

        for ($n = 6; $n >= 0; $n--) {
            Feedings::write($business, ['form_key' => (string) Str::uuid(), 'done_on' => $day($n), 'name' => 'কাঁচা ঘাস (নমুনা)', 'qty' => '60', 'unit' => 'kg', 'source' => 'none', 'who' => 'all'], $userId);
            Cows::milking($business)->isEmpty() || Feedings::write($business, ['form_key' => (string) Str::uuid(), 'done_on' => $day($n), 'name' => 'ভুসি (নমুনা)', 'qty' => '10', 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => 50000, 'pay' => 'now', 'payment_account_id' => $cash, 'who' => 'milking'], $userId);
        }

        $cow = Cows::milking($business)->last();
        $cow === null || ($since !== null && $since > $day(2)) || Records::write($cow, null, 'treatment', ['form_key' => (string) Str::uuid(), 'done_on' => $day(2), 'seen' => 'খাওয়া কমে গেছে (নমুনা)', 'name' => 'ওষুধ (নমুনা)', 'by_whom' => 'ডাক্তার (নমুনা)', 'source' => 'bought', 'cost_paisa' => 35000, 'pay' => 'now', 'payment_account_id' => $cash, 'wait' => ['milk' => 3]], $userId);
    }
}
