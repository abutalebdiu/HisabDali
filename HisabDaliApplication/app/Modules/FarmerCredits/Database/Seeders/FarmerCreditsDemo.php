<?php

namespace App\Modules\FarmerCredits\Database\Seeders;

use App\Models\Business;
use App\Modules\FarmerCredits\Models\FarmerFarm;
use App\Modules\FarmerCredits\Support\CreditSales;
use App\Modules\FarmerCredits\Support\FarmerBatches;
use App\Modules\FarmerCredits\Support\Farmers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M60.02 Part of the demo of a feed shop (FeedShopDemoSeeder): two farmers with a batch each, goods on credit, a payment and a day that was moved. Everything is invented. A sale these farmers have from an earlier run is put to the new batch and not made again. Added by hand (batch 36). */
final class FarmerCreditsDemo
{
    public static function fill(Business $business, string $userId): void
    {
        // Goods with a price that are in the store: the demo of the goods puts them there.
        $goods = array_keys(array_filter(CreditSales::choices($business), fn (array $c) => $c['rate'] !== ''));
        $goods = array_values(array_filter($goods, fn (string $what) => (float) DB::table('stock_balances')->where('item_id', Str::before($what, ':'))->sum('qty_base') >= 200));

        if ($goods === [] || FarmerFarm::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        DB::transaction(function () use ($business, $userId, $goods) {
            $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
            $give = fn ($batch, int $ago, string $qty, string $paid = '0') => CreditSales::give($business, $batch, ['form_key' => (string) Str::uuid(), 'done_on' => $day($ago), 'lines' => [['what' => $goods[0], 'qty' => $qty]], 'paid' => $paid, 'payment_account_id' => SalesBook::cashAccountId($business), 'note' => 'নমুনা'], $userId);

            // Goods they have on credit already, when only the tables of the farmers were made anew.
            $had = function ($farm, $batch) use ($business, $userId): bool {
                $sales = CreditSales::untied($business, $farm)->modelKeys();

                return $sales !== [] && CreditSales::tie($business, $batch, $sales, $userId) > 0;
            };

            $rahim = Farmers::add($business, ['party_name' => 'রহিম পোল্ট্রি (নমুনা)', 'keeps' => 'poultry', 'heads' => 1000, 'days' => 7, 'note' => 'নমুনা'], $userId);
            $broiler = FarmerBatches::add($rahim, ['name' => 'ব্রয়লার, চলতি ব্যাচ (নমুনা)', 'started_on' => $day(20), 'heads' => 1000, 'sells_on' => $day(-10)], $userId);

            if (! $had($rahim, $broiler)) {
                $give($broiler, 18, '4');
                $give($broiler, 8, '3', '1000');
            }

            FarmerBatches::move($broiler, $day(-14), null, 'বাজারদর কম, পরে বেচবেন (নমুনা)', $userId);

            $karim = Farmers::add($business, ['party_name' => 'করিম মৎস্য খামার (নমুনা)', 'keeps' => 'fish', 'heads' => 5000, 'note' => 'নমুনা'], $userId);
            $pond = FarmerBatches::add($karim, ['name' => 'রুই, পুকুর এক (নমুনা)', 'started_on' => $day(40), 'sells_on' => $day(9)], $userId);

            if ($had($karim, $pond)) {
                return;
            }

            $give($pond, 30, '5');
            SalesService::createCollection($business, ['party_id' => (string) $karim->party_id, 'voucher_date' => $day(3), 'payments' => [['account_id' => SalesBook::cashAccountId($business), 'amount' => '500']], 'notes' => 'নমুনা'], $userId);
        });
    }
}
