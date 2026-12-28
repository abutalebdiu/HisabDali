<?php

namespace App\Modules\ClothGoods\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\ClothGoods\Models\ClothVariant;
use App\Modules\ClothGoods\Support\ClothBook;
use App\Modules\ClothGoods\Support\ClothGrid;
use App\Modules\Items\Models\Item;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Local demo for M62: "নমুনা কাপড় ও টেইলার্স" of রহিম উদ্দিন with a panjabi
 * and a three-piece by size and colour, what is there of them, a sale; then
 * orders of the tailor (TailorOrders\Database\Seeders\TailorDemo). Every name
 * and number is invented and marked নমুনা. Safe to run again. Added by hand
 * (batch 37).
 */
class ClothShopDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা কাপড় ও টেইলার্স';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'clothing', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা বাজার']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M62'], ['enabled' => true]);
        // Batch 39: wages of tailors need HR.
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M79'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            // Its items may be there from an earlier run whose tables were rolled back: then they are left as they are.
            $made = ClothGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', 'like', '%(নমুনা)%')->exists();
            $made || DB::transaction(fn () => self::fill($business, $by));
            $more = 'App\\Modules\\TailorOrders\\Database\\Seeders\\TailorDemo';
            class_exists($more) && $more::fill($business, $by);

            // Batch 38 (M62.04, M62.05): wages of two tailors, and a season with its discounts.
            foreach (['App\\Modules\\TailorWages\\Database\\Seeders\\TailorWageDemo', 'App\\Modules\\EidSeasons\\Database\\Seeders\\EidSeasonDemo'] as $also) {
                class_exists($also) && $also::fill($business, $by);
            }
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo shop, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private static function fill(Business $shop, string $by): void
    {
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $piece = (string) Unit::query()->where('key', 'piece')->value('id');
        $store = (string) Stores::ensureDefault($shop)->id;
        $panjabi = ClothBook::create($shop, ['name' => 'পাঞ্জাবি (নমুনা)', 'kind' => 'পাঞ্জাবি', 'brand' => 'নমুনা', 'unit_id' => $piece, 'buy_price' => '620', 'sell_price' => '950'], ClothGrid::of(['sizes' => ['40', '42', '44'], 'colours' => 'লাল, নীল, সাদা'])->cells(), ['low_stock_qty' => '2', 'codes' => true, 'size_sell' => ['44' => '980']], $by);
        $three = ClothBook::create($shop, ['name' => 'থ্রি-পিস (নমুনা)', 'kind' => 'থ্রি-পিস', 'unit_id' => $piece, 'buy_price' => '850', 'sell_price' => '1350'], ClothGrid::of(['sizes' => ['M', 'L', 'XL'], 'colours' => 'সবুজ, গোলাপি', 'designs' => 'ফুল, চেক'])->cells(), ['low_stock_qty' => '1', 'codes' => true], $by);
        $pieces = [5, 8, 3, 6, 1, 4, 7, 0, 2, 3, 5, 2];
        $stock = fn (ClothGood $g) => ClothBook::variants($g)->values()->mapWithKeys(fn (ClothVariant $v, int $i) => [(string) $v->getKey() => (string) $pieces[$i % count($pieces)]])->all();
        ClothBook::opening($shop, $panjabi, $stock($panjabi), '620', $day(40), $store, $by);
        ClothBook::opening($shop, $three, $stock($three), '850', $day(40), $store, $by);

        if (Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('voucher_type', 'sale')->exists()) {
            return;
        }

        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '1010')->value('id');
        $line = fn (ClothGood $g, int $i, string $qty, string $rate) => ['item_id' => (string) ClothBook::variants($g)->values()[$i]->item_id, 'qty' => $qty, 'unit_id' => $piece, 'stock_location_id' => $store, 'rate' => $rate];
        SalesService::createSale($shop, ['voucher_date' => $day(3), 'items' => [$line($panjabi, 0, '3', '950'), $line($three, 0, '1', '1350')], 'payments' => [['account_id' => $cash, 'amount' => '4200']], 'notes' => 'নমুনা'], $by);
    }
}
