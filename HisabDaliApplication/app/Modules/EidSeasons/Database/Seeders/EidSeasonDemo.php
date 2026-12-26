<?php

namespace App\Modules\EidSeasons\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\ClothGoods\Models\ClothVariant;
use App\Modules\EidSeasons\Models\EidSeason;
use App\Modules\EidSeasons\Support\SeasonDiscounts;
use App\Modules\EidSeasons\Support\Seasons;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Stores;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Local demo for M62.05, called by ClothGoods' ClothShopDemoSeeder inside the open shop: a season that runs around today, two discounts and a sale with one. The days are invented and not those of any Eid. Does nothing when there is a season. Added by hand (batch 38). */
final class EidSeasonDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (EidSeason::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $day = fn (int $ahead) => CarbonImmutable::now('Asia/Dhaka')->addDays($ahead)->toDateString();
        $good = ClothGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', 'পাঞ্জাবি (নমুনা)')->first();

        DB::transaction(function () use ($business, $userId, $day, $good) {
            Seasons::save($business, null, ['name' => 'ঈদ (নমুনা), আগের বার', 'year_words' => null, 'starts_on' => $day(-60), 'ends_on' => $day(-40), 'target_paisa' => null, 'note' => 'নমুনা তারিখ, আসল ঈদের দিন নয়।'], $userId);
            $season = Seasons::save($business, null, ['name' => 'ঈদ (নমুনা)', 'year_words' => null, 'starts_on' => $day(-5), 'ends_on' => $day(15), 'target_paisa' => 5000000, 'note' => 'নমুনা তারিখ, আসল ঈদের দিন নয়।'], $userId);
            SeasonDiscounts::add($business, $season, ['scope' => 'shop', 'kind' => 'percent', 'percent_bp' => 500], $userId);

            if ($good === null) {
                return;
            }

            SeasonDiscounts::add($business, $season, ['scope' => 'good', 'cloth_good_id' => (string) $good->getKey(), 'kind' => 'percent', 'percent_bp' => 1000], $userId);
            $item = ClothVariant::query()->withoutGlobalScope('business')->where('cloth_good_id', $good->getKey())->with('item')->orderBy('created_at')->orderBy('id')->get()->first(fn (ClothVariant $v) => $v->item->stockQty() >= 1)?->item;
            $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
            $item === null || SalesService::createSale($business, ['voucher_date' => $day(0), 'season_prices' => true, 'items' => [['item_id' => (string) $item->id, 'qty' => '1', 'unit_id' => (string) $item->base_unit_id, 'stock_location_id' => (string) Stores::ensureDefault($business)->id, 'rate' => '950', 'discount_type' => 'percent', 'discount_value' => '10']],
                'payments' => [['account_id' => $cash, 'amount' => '855']], 'notes' => 'নমুনা'], $userId);
        });
    }
}
