<?php

namespace App\Modules\UsedPhones\Database\Seeders;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\PhoneGoods\Database\Seeders\PhoneShopDemoSeeder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\UsedPhones\Support\SellRow;
use App\Modules\UsedPhones\Support\UsedBook;
use App\Modules\UsedPhones\Support\UsedFigures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local demo for M63.04 in "নমুনা মোবাইল কর্নার": two used phones in the shop, one sold. All invented and marked নমুনা, IMEIs that begin with 00, no papers of anybody. Safe to run again. Added by hand (batch 38). */
final class UsedPhoneDemo
{
    public static function fill(Business $b, string $userId): void
    {
        // Its items may be there from an earlier run whose tables were rolled back: then they are left as they are.
        if (UsedPhone::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists() || Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('name', 'like', 'নমুনা%· পুরোনো ·%')->exists()) {
            return;
        }

        DB::transaction(function () use ($b, $userId) {
            $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
            $cash = (string) SalesBook::cashAccountId($b);
            $buy = fn (int $n, string $seller, string $model, int $ago, string $price, array $more) => UsedBook::buy($b, $more + ['form_key' => (string) Str::uuid(), 'name' => $seller, 'number' => PhoneShopDemoSeeder::imei($n), 'brand' => 'নমুনা', 'model' => $model, 'grade' => 'good', 'price' => $price, 'paid' => $price, 'account_id' => $cash, 'day' => $day($ago), 'note' => 'নমুনা'], $userId);
            $sold = $buy(301, 'নমুনা বিক্রেতা হাসান', 'সি৩', 15, '6000', ['wanted' => '7500', 'has_box' => true, 'neir' => true, 'warranty_days' => 7]);
            UsedFigures::spend($b, $sold, ['form_key' => (string) Str::uuid(), 'what' => 'নতুন ব্যাটারি (নমুনা)', 'paisa' => 45000, 'account_id' => $cash], $userId);
            SalesService::createSale($b, ['voucher_date' => $day(6), 'items' => [SellRow::of($b, ['number' => PhoneShopDemoSeeder::imei(301), 'price' => '7400'], 'item')], 'payments' => [['account_id' => $cash, 'amount' => '7400']], 'notes' => 'নমুনা'], $userId);
            $buy(302, 'নমুনা বিক্রেতা রুমা', 'ডি৪', 9, '4200', ['wanted' => '5500', 'memory' => '4/64 GB', 'colour' => 'নীল', 'neir' => true, 'has_charger' => true]);
            $buy(303, 'নমুনা বিক্রেতা বাবুল', 'ই৫', 3, '1500', ['grade' => 'parts', 'condition' => 'ডিসপ্লে ভাঙা']);
        });
    }
}
