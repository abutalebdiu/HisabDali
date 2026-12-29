<?php

namespace App\Modules\BakeGoods\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\Unit;
use App\Models\User;
use App\Modules\BakeBatches\Support\Batches;
use App\Modules\BakeDays\Support\DayClose;
use App\Modules\BakeDays\Support\DayFigures;
use App\Modules\BakeGoods\Models\BakeGood;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M67: "নমুনা মিষ্টি ও বেকারি" of রহিম উদ্দিন: raw materials
 * bought, six goods with recipes, yesterday and today baked and sold, one
 * thing thrown away; then orders, goods to shops and wages from their own
 * demos. Every name, recipe, price and number of days is invented and marked
 * নমুনা: nobody should bake by it. Safe to run again. Added by hand (batch
 * 40).
 */
class BakeryDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা মিষ্টি ও বেকারি';

    private const MORE = ['App\\Modules\\BakeOrders\\Database\\Seeders\\BakeOrderDemo', 'App\\Modules\\BakeSupplies\\Database\\Seeders\\BakeSupplyDemo', 'App\\Modules\\BakerWages\\Database\\Seeders\\BakerWageDemo'];

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'bakery', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা বাজার']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M67'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            // Its goods may be there from an earlier run whose tables were rolled back: then they are left as they are.
            $made = BakeGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', 'like', '%(নমুনা)%')->exists();
            $made || DB::transaction(fn () => self::fill($business, $by));

            foreach (BakeBook::made($business)->isEmpty() ? [] : self::MORE as $more) {
                class_exists($more) && $more::fill($business, $by);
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
        BusinessBooks::setUp($shop);
        $today = CarbonImmutable::now('Asia/Dhaka');
        $day = fn (int $ago) => $today->subDays($ago)->toDateString();
        $units = Unit::query()->pluck('id', 'key')->map(strval(...));
        $store = (string) Stores::ensureDefault($shop)->id;
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '1010')->value('id');
        $good = fn (string $kind, string $name, string $unit, array $more = []) => (string) BakeBook::add($shop, $more + ['kind' => $kind, 'name' => $name.' (নমুনা)', 'unit' => $unit], $by)->item_id;

        // Raw materials: how much came and the taka of one.
        $raw = [];
        $lines = [];

        foreach (['flour' => ['ময়দা', 'kg', 100, 60], 'sugar' => ['চিনি', 'kg', 100, 125], 'oil' => ['তেল', 'litre', 30, 170], 'milk' => ['দুধ', 'litre', 120, 75], 'egg' => ['ডিম', 'piece', 300, 12], 'chhana' => ['ছানা', 'kg', 40, 380], 'ghee' => ['ঘি', 'kg', 5, 1300]] as $k => [$name, $unit, $qty, $rate]) {
            $raw[$k] = $good('raw', $name, $unit);
            $lines[] = ['item_id' => $raw[$k], 'qty' => (string) $qty, 'unit_id' => $units[$unit], 'rate' => (string) $rate];
        }

        $box = $good('pack', 'মিষ্টির বাক্স ১ কেজি', 'piece');
        $lines[] = ['item_id' => $box, 'qty' => '100', 'unit_id' => $units['piece'], 'rate' => '9'];
        PurchaseBook::purchase($shop, ['voucher_date' => $day(3), 'party_id' => (string) Suppliers::quickAdd($shop, 'নমুনা আড়ত')->getKey(), 'pay_mode' => 'none', 'payments' => [], 'notes' => 'নমুনা', 'lines' => $lines], $by);

        // Name, unit, price, days it keeps, recipe for how much, materials; yesterday made and sold, today made and sold. All invented.
        $goods = [
            ['রসগোল্লা', 'piece', '20', 2, '100', ['chhana' => ['2.5', 'kg'], 'sugar' => ['3', 'kg'], 'flour' => ['100', 'gram']], [120, 90], [150, 60]],
            ['সন্দেশ', 'kg', '700', 3, '1', ['chhana' => ['900', 'gram'], 'sugar' => ['300', 'gram']], [6, 4], [5, 1]],
            ['জিলাপি', 'kg', '220', 0, '5', ['flour' => ['2', 'kg'], 'sugar' => ['3', 'kg'], 'oil' => ['1', 'litre']], [10, 9], [10, 4]],
            ['দই ১ কেজি', 'piece', '240', 4, '10', ['milk' => ['14', 'litre'], 'sugar' => ['1.5', 'kg']], [20, 8], [0, 3]],
            ['বনরুটি', 'piece', '12', 1, '100', ['flour' => ['5', 'kg'], 'sugar' => ['800', 'gram'], 'oil' => ['300', 'ml'], 'egg' => ['10', 'piece']], [200, 150], [200, 90]],
            ['ডিম কেক', 'piece', '35', 2, '40', ['flour' => ['1.5', 'kg'], 'sugar' => ['1', 'kg'], 'egg' => ['20', 'piece'], 'ghee' => ['200', 'gram']], [40, 25], [40, 10]],
        ];
        $key = [(string) Str::uuid(), (string) Str::uuid()];
        $made = [[], []];
        $sold = [[], []];

        foreach ($goods as $i => [$name, $unit, $price, $keeps, $yield, $recipe, $first, $second]) {
            $id = $good('made', $name, $unit, ['sell_price' => $price, 'shelf_days' => $keeps, 'sort' => $i + 1]);
            Recipes::save($shop, ['item_id' => $id, 'yield_qty' => $yield, 'method' => $i === 0 ? 'নমুনা: এখানে নিজের নিয়ম লিখে রাখা যায়।' : null, 'lines' => array_map(fn (string $k, array $l) => ['item_id' => $raw[$k], 'qty' => $l[0], 'unit_id' => $units[$l[1]]], array_keys($recipe), $recipe)], $by);

            foreach ([$first, $second] as $n => [$make, $sell]) {
                $make > 0 && $made[$n][$id] = ['qty' => $make * 1000];
                $sold[$n][] = ['item_id' => $id, 'qty' => (string) $sell, 'unit_id' => $units[$unit], 'stock_location_id' => $store, 'rate' => $price];
            }
        }

        foreach ([0, 1] as $n) {
            Batches::writeMany($shop, $made[$n], ['form_key' => $key[$n], 'day' => $day(1 - $n), 'note' => 'নমুনা'], $by);
            SalesService::createSale($shop, ['voucher_date' => $day(1 - $n), 'party_id' => null, 'notes' => 'নমুনা', 'items' => $sold[$n], 'payments' => [['account_id' => $cash, 'amount' => (string) array_sum(array_map(fn (array $l) => (int) $l['qty'] * (int) $l['rate'], $sold[$n]))]]], $by);

            // Jilapi is good on its own day only: what is left yesterday was thrown away.
            if ($n === 0) {
                $jilapi = array_keys($made[0])[2];
                $should = DayFigures::of($shop, [$jilapi], $day(1), $day(1), $store)[$jilapi]['end'];
                DayClose::write($shop, (string) Str::uuid(), $day(1), null, [$jilapi => ['left' => 0, 'seen' => $should, 'way' => 'waste', 'reason' => 'stale']], $by);
            }
        }
    }
}
