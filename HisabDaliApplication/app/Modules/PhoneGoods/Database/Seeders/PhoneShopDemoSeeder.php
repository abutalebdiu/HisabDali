<?php

namespace App\Modules\PhoneGoods\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\PhoneGoods\Support\PhoneBook;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Serials\Support\Serials;
use App\Modules\Stock\Support\Stores;
use App\Modules\Warranties\Models\ServiceCenter;
use App\Modules\Warranties\Models\Warranty;
use App\Modules\Warranties\Support\Claims;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Local demo for M63: "নমুনা মোবাইল কর্নার" of রহিম উদ্দিন with two phones by
 * IMEI and a charger, a purchase, two sales with their warranty, one phone at
 * a service centre; then repairs, used phones and instalments when their
 * demos are there. Every name is invented and marked নমুনা; the IMEIs begin
 * with 00, so they are nobody's. Safe to run again. Added by hand (batch 38).
 */
class PhoneShopDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা মোবাইল কর্নার';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'electronics', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা বাজার']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M63'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            // Its items may be there from an earlier run whose tables were rolled back: then they are left as they are.
            $made = PhoneGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', 'like', '%(নমুনা)%')->exists();
            $made || DB::transaction(fn () => self::fill($business, $by));

            foreach (['App\\Modules\\Repairs\\Database\\Seeders\\RepairDemo', 'App\\Modules\\UsedPhones\\Database\\Seeders\\UsedPhoneDemo', 'App\\Modules\\SalePlans\\Database\\Seeders\\SalePlanDemo'] as $more) {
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

    /** The n-th invented IMEI, with its right check digit. */
    public static function imei(int $n): string
    {
        $body = '00'.str_pad((string) $n, 12, '0', STR_PAD_LEFT);

        return $body.collect(range(0, 9))->first(fn (int $d) => Serials::imeiOk($body.$d));
    }

    private static function fill(Business $shop, string $by): void
    {
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $piece = (string) Unit::query()->where('key', 'piece')->value('id');
        $store = (string) Stores::ensureDefault($shop)->id;
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '1010')->value('id');
        $party = function (string $name) use ($shop) {
            $p = new Party(['name' => $name]);
            $p->forceFill(['business_id' => $shop->getKey()])->save();

            return $p;
        };

        $center = (new ServiceCenter)->forceFill(['business_id' => $shop->getKey(), 'brand' => 'নমুনা ব্র্যান্ড', 'name' => 'নমুনা সার্ভিস সেন্টার', 'place' => 'নমুনা রোড, গাজীপুর', 'created_by' => $by]);
        $center->save();
        $make = fn (string $name, string $buy, string $sell, array $good) => PhoneBook::create($shop, ['item_type' => 'goods', 'name' => $name, 'category_id' => PhoneBook::categoryId(), 'base_unit_id' => $piece, 'buy_price' => $buy, 'sell_price' => $sell, 'track_stock' => true, 'low_stock_qty' => '1'], $good, $by);
        $a = $make('নমুনা ফোন এ১ (নমুনা)', '11500', '13500', ['kind' => 'phone', 'brand' => 'নমুনা ব্র্যান্ড', 'model' => 'এ১', 'number_kind' => 'imei', 'warranty_by' => 'company', 'warranty_months' => 12, 'service_center_id' => (string) $center->getKey(), 'warranty_words' => 'পানিতে পড়া, ভাঙা']);
        $b = $make('নমুনা ফোন বি২ (নমুনা)', '18200', '21000', ['kind' => 'phone', 'brand' => 'নমুনা ব্র্যান্ড', 'model' => 'বি২', 'number_kind' => 'imei', 'two_numbers' => true, 'warranty_by' => 'company', 'warranty_months' => 12, 'service_center_id' => (string) $center->getKey()]);
        $c = $make('নমুনা চার্জার (নমুনা)', '180', '300', ['kind' => 'accessory', 'number_kind' => 'none', 'warranty_by' => 'shop', 'replace_days' => 7]);

        $dealer = $party('নমুনা মোবাইল ডিলার');
        Suppliers::ensureRole($dealer);
        $line = fn (PhoneGood $g, string $qty, string $rate) => ['item_id' => (string) $g->item_id, 'unit_id' => $piece, 'qty' => $qty, 'rate' => $rate];
        $purchase = PurchaseBook::purchase($shop, ['voucher_date' => $day(40), 'party_id' => (string) $dealer->getKey(), 'pay_mode' => 'none', 'notes' => 'নমুনা', 'lines' => [$line($a, '4', '11500'), $line($b, '3', '18200'), $line($c, '10', '180')]], $by);
        $phones = Serials::add($shop, $a->item, array_map(fn (int $n) => ['number' => self::imei($n)], [101, 102, 103, 104]), $purchase, $by);
        // One of these is still to be written, as in a shop.
        $twos = Serials::add($shop, $b->item, [['number' => self::imei(201), 'number2' => self::imei(202)], ['number' => self::imei(203), 'number2' => self::imei(204)]], $purchase, $by);

        $sell = fn (int $ago, string $name, PhoneGood $g, string $unit, string $rate) => SalesService::createSale($shop, ['voucher_date' => $day($ago), 'party_id' => (string) $party($name)->getKey(), 'items' => [['item_id' => (string) $g->item_id, 'qty' => '1', 'unit_id' => $piece, 'stock_location_id' => $store, 'rate' => $rate, 'serials' => [$unit]]], 'payments' => [['account_id' => $cash, 'amount' => $rate]], 'notes' => 'নমুনা'], $by)[0];
        $sell(25, 'নমুনা ক্রেতা করিম', $a, (string) $phones[0]->id, '13500');
        $second = $sell(20, 'নমুনা ক্রেতা সালমা', $b, (string) $twos[0]->id, '21000');

        $warranty = Warranty::query()->withoutGlobalScope('business')->where('voucher_id', $second->getKey())->firstOrFail();
        $claim = Claims::open($shop, ['warranty_id' => (string) $warranty->getKey(), 'fault' => 'চার্জ হয় না', 'has_slip' => true, 'came_on' => $day(18)], $by);
        Claims::send($shop, $claim, ['service_center_id' => (string) $center->getKey(), 'day' => $day(17), 'job_no' => 'নমুনা-১']);
    }
}
