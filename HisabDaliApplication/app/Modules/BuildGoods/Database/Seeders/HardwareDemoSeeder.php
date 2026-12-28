<?php

namespace App\Modules\BuildGoods\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Support\BuildBook;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\SiteCredits\Support\Sites;
use App\Modules\SiteCredits\Support\SiteSales;
use App\Modules\SiteDeliveries\Support\Deliveries;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M64: "নমুনা হার্ডওয়্যার ও বিল্ডার্স" of রহিম উদ্দিন: rod,
 * cement, bricks and sand bought, two customers with three sites, sales by the
 * ton, bag, thousand and foot, money for one site, a delivery from the store
 * and one straight from a depot. Every name, number and price is invented and
 * marked নমুনা. Safe to run again. Added by hand (batch 38).
 */
class HardwareDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা হার্ডওয়্যার ও বিল্ডার্স';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'hardware', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা চৌরাস্তা']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M64'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            DB::transaction(fn () => self::fill($business, (string) $owner->getKey()));

            // Batch 39 (M64.04, M64.05): new prices of companies and quotations for big orders; each fills once.
            foreach ([\App\Modules\PriceChanges\Database\Seeders\PriceChangeDemo::class, \App\Modules\BuildQuotes\Database\Seeders\BuildQuoteDemo::class] as $more) {
                class_exists($more) && DB::transaction(fn () => $more::fill($business, (string) $owner->getKey()));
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
        // Its goods may be there from an earlier run whose tables were rolled back: then they are left as they are.
        if (CustomerSite::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->exists() || Item::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('name', 'like', '%(নমুনা)%')->exists()) {
            return;
        }

        BusinessBooks::setUp($shop);
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $units = Unit::query()->pluck('id', 'key')->map(strval(...));
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '1010')->value('id');
        $good = fn (string $kind, array $f, string $buy, string $sell) => BuildBook::create($shop, $f + ['kind' => $kind, 'brand' => 'নমুনা'], ['buy_price' => $buy, 'sell_price' => $sell], null, $by);
        $rod10 = $good('rod', ['size' => '10', 'feet_piece' => '40'], '88000', '92000');
        $rod12 = $good('rod', ['size' => '12', 'feet_piece' => '40'], '88000', '92000');
        $cement = $good('cement', [], '500', '530');
        $brick = $good('brick', [], '11000', '12500');
        $sand = $good('sand', [], '35', '42');
        $buy = fn (string $from, int $ago, array $lines, string $pay) => PurchaseBook::purchase($shop, ['voucher_date' => $day($ago), 'party_id' => (string) Suppliers::quickAdd($shop, $from)->getKey(), 'pay_mode' => $pay, 'payments' => $pay === 'full' ? [['account_id' => $cash]] : [], 'notes' => 'নমুনা',
            'lines' => array_map(fn (array $l) => ['item_id' => (string) $l[0]->item_id, 'qty' => $l[1], 'unit_id' => $units[$l[2]], 'rate' => $l[3]], $lines)], $by);
        $buy('নমুনা স্টিল ডিপো', 30, [[$rod10, '3', 'ton', '88000'], [$rod12, '4', 'ton', '88000']], 'none');
        $buy('নমুনা সিমেন্ট ডিলার', 28, [[$cement, '400', 'bag', '500']], 'none');
        $buy('নমুনা ইটভাটা', 25, [[$brick, '15', 'thousand', '11000'], [$sand, '1200', 'cft', '35']], 'none');

        $site = fn (string $party, array $data) => Sites::add($shop, $data + ['party_name' => $party, 'note' => 'নমুনা'], $by);
        $house = $site('করিম কন্ট্রাক্টর (নমুনা)', ['name' => 'মাওনা ৫ তলা', 'place' => 'নমুনা ঠিকানা, মাওনা', 'receiver_name' => 'সোহেল (নমুনা)', 'limit' => '300000']);
        $school = $site('করিম কন্ট্রাক্টর (নমুনা)', ['name' => 'স্কুলের সীমানা দেয়াল', 'place' => 'নমুনা ঠিকানা, শ্রীপুর']);
        $home = $site('নাজমা বেগম (নমুনা)', ['name' => 'নিজের বাড়ি', 'place' => 'নমুনা ঠিকানা, বরমী', 'receiver_name' => 'নাজমা বেগম (নমুনা)']);
        $give = fn (CustomerSite $s, int $ago, array $lines, string $paid = '0') => SiteSales::give($shop, $s, ['form_key' => (string) Str::uuid(), 'done_on' => $day($ago), 'paid' => $paid, 'payment_account_id' => $cash, 'note' => 'নমুনা', 'over' => 'নমুনা', 'lines' => array_map(fn (array $l) => ['what' => $l[0]->item_id.':'.$units[$l[2]], 'qty' => $l[1], 'rate' => null], $lines)], $by);
        $first = $give($house, 20, [[$rod12, '1.5', 'ton'], [$cement, '100', 'bag']], '50000');
        $give($school, 12, [[$brick, '5', 'thousand'], [$sand, '300', 'cft']]);
        $give($home, 6, [[$rod10, '500', 'foot'], [$cement, '20', 'bag']], '10000');
        SiteSales::take($shop, $house, ['form_key' => (string) Str::uuid(), 'done_on' => $day(5), 'amount' => '60000', 'payment_account_id' => $cash, 'note' => 'নমুনা'], $by);

        $lines = fn (Voucher $sale) => SalesBook::lines($sale, 'item')->mapWithKeys(fn ($l) => [(string) $l->id => (string) $l->qty])->all();
        // From the store, planned for today; the shop pays the hire.
        Deliveries::create($shop, (string) $first->getKey(), ['form_key' => (string) Str::uuid(), 'day' => $day(0), 'lines' => $lines($first), 'vehicle' => 'pickup', 'vehicle_number' => 'নমুনা ০০-০০০০', 'driver_name' => 'আলম (নমুনা)', 'note' => 'নমুনা', 'hire_by' => 'shop', 'hire' => '1500', 'hire_pay' => 'now', 'hire_account_id' => $cash], $by);
        // Straight from the depot; the hire is on the bill of the customer.
        $straight = Deliveries::straight($shop, ['form_key' => (string) Str::uuid(), 'day' => $day(2), 'site_id' => (string) $school->getKey(), 'supplier_name' => 'নমুনা ইটভাটা', 'bought_pay' => 'none', 'lines' => [['what' => $brick->item_id.':'.$units['thousand'], 'qty' => '6', 'buy' => '11000', 'rate' => '12500']],
            'vehicle' => 'truck', 'driver_name' => 'কবির (নমুনা)', 'note' => 'নমুনা', 'hire_by' => 'bill', 'charge' => '4000', 'hire' => '3500', 'hire_pay' => 'owed', 'hire_party_name' => 'কবির (নমুনা)'], $by);
        Deliveries::arrive($shop, $straight->load('challan'), 'স্কুলের দারোয়ান (নমুনা)', null, $by);
        BuildGood::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->update(['note' => 'নমুনা']);
    }
}
