<?php

namespace App\Modules\FatSales\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\BuyerAdvances\Support\Advances;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatSales\Models\FatSale;
use App\Modules\FatSales\Support\FatSales;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M59.04 Part of the demo of a fattening farm (FatDemoSeeder): one animal sold at the haat, one booked. Everything is invented. A farm that sold an animal already is left as it is, also when only the table of these sales was made anew: the money stands. Added by hand (batch 36). */
final class FatSalesDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $units = FatCattle::all($business);
        $waits = Records::waitingMany($units->map(fn ($u) => (string) $u->getKey())->all());
        $free = $units->reject(fn ($u) => isset($waits['u-'.$u->getKey()]))->values();

        if ($free->count() < 3 || FatSale::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()
            || LivestockTrade::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', LivestockTrade::SALE)->exists()) {
            return;
        }

        DB::transaction(function () use ($business, $userId, $free) {
            $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
            $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
            FatSales::write($business, ['form_key' => (string) Str::uuid(), 'done_on' => $day(1), 'rows' => [['unit_id' => (string) $free->last()->getKey(), 'price_paisa' => 11500000, 'kg' => '290']], 'place' => 'haat', 'place_words' => 'নমুনা হাট', 'party_name' => 'সেলিম সাহেব (নমুনা)', 'pay' => 'part', 'paid_paisa' => 10000000, 'payment_account_id' => $cash, 'toll_paisa' => 50000, 'transport_paisa' => 150000, 'note' => 'নমুনা'], $userId);
            Advances::take($business, ['form_key' => (string) Str::uuid(), 'party_name' => 'জাহিদ সাহেব (নমুনা)', 'unit_id' => (string) $free->first()->getKey(), 'agreed_paisa' => 13000000, 'take_on' => $day(-20), 'taken_on' => $day(1), 'amount_paisa' => 2000000, 'payment_account_id' => $cash, 'note' => 'নমুনা'], $userId);
        });
    }
}
