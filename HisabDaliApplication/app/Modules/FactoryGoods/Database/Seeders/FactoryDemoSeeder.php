<?php

namespace App\Modules\FactoryGoods\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\Unit;
use App\Models\User;
use App\Modules\FactoryBoms\Support\Boms;
use App\Modules\FactoryBuyers\Database\Seeders\BuyerDemo;
use App\Modules\FactoryCosts\Support\Costs;
use App\Modules\FactoryGoods\Models\FactoryGood;
use App\Modules\FactoryGoods\Support\FactoryBook;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Support\FactoryRuns;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M70: "নমুনা বালতি কারখানা" of রহিম উদ্দিন: raw materials
 * bought, a bucket with a handle that is made there too and a mug, their
 * lists, and orders: the handles and the mugs are done (some spoilt), one of
 * buckets is going with two runs and one is planned. Every name, quantity,
 * percent and price is invented and marked নমুনা: nobody should produce by
 * it. Safe to run again. Added by hand (batch 41).
 */
class FactoryDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা বালতি কারখানা';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'factory', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা বাজার']);

        foreach (['M70', 'M11', 'M12'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $module], ['enabled' => true]);
        }

        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Its goods may be there from an earlier run whose tables were rolled back: then they are left as they are.
            $there = FactoryGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', 'like', '%(নমুনা)%')->exists();
            $there || DB::transaction(fn () => self::fill($business, (string) $owner->getKey()));
            // Batch 42: wages, only when somebody has switched HR on in this business.
            \App\Modules\WorkWages\Database\Seeders\WorkWagesDemo::fill($business, 'factory', (string) $owner->getKey());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo factory, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private static function fill(Business $b, string $by): void
    {
        BusinessBooks::setUp($b);
        $today = CarbonImmutable::now('Asia/Dhaka');
        $day = fn (int $ago) => $today->subDays($ago)->toDateString();
        $units = Unit::query()->pluck('id', 'key')->map(strval(...));
        $goods = [];

        // Kind, name, unit, price or the quantity that counts as low; for what is bought also how much came and the taka of one.
        foreach ([
            'grain' => ['raw', 'প্লাস্টিক দানা', 'kg', ['low_stock_qty' => '50'], 300, 110], 'colour' => ['raw', 'রং', 'kg', ['low_stock_qty' => '2'], 5, 450], 'wire' => ['raw', 'লোহার তার', 'foot', ['low_stock_qty' => '200'], 800, 4],
            'carton' => ['pack', 'কার্টন', 'piece', ['low_stock_qty' => '20'], 25, 35], 'scrap' => ['raw', 'গলানোর টুকরা', 'kg', []], 'handle' => ['part', 'বালতির হাতল', 'piece', []],
            'bucket' => ['made', 'বালতি ১২ লিটার', 'piece', ['sell_price' => '140', 'sort' => 1]], 'mug' => ['made', 'মগ', 'piece', ['sell_price' => '35', 'sort' => 2]],
        ] as $k => $g) {
            $goods[$k] = (string) FactoryBook::add($b, $g[3] + ['kind' => $g[0], 'name' => $g[1].' (নমুনা)', 'unit' => $g[2]], $by)->item_id;
            isset($g[4]) && $lines[] = ['item_id' => $goods[$k], 'qty' => (string) $g[4], 'unit_id' => $units[$g[2]], 'rate' => (string) $g[5]];
        }

        PurchaseBook::purchase($b, ['voucher_date' => $day(6), 'party_id' => (string) Suppliers::quickAdd($b, 'নমুনা দানা ঘর')->getKey(), 'pay_mode' => 'none', 'payments' => [], 'notes' => 'নমুনা', 'lines' => $lines], $by);

        $list = fn (string $good, string $yield, array $rows, ?string $note = null) => Boms::save($b, ['item_id' => $goods[$good], 'yield_qty' => $yield, 'note' => $note, 'lines' => array_map(fn (string $k, array $l) => ['item_id' => $goods[$k], 'qty' => $l[0], 'unit_id' => $units[$l[1]], 'loss_pct' => $l[2] ?? null, 'words' => $l[3] ?? null], array_keys($rows), $rows)], $by);
        $list('handle', '10', ['wire' => ['15', 'foot', null, 'নমুনা: দেড় ফুট করে কাটা']]);
        $list('bucket', '100', ['grain' => ['45', 'kg', '3'], 'colour' => ['500', 'gram'], 'handle' => ['100', 'piece'], 'carton' => ['4', 'piece', null, 'এক কার্টনে ২৫টি']], 'নমুনা: এখানে নিজের নিয়ম লিখে রাখা যায়।');
        $list('mug', '100', ['grain' => ['9', 'kg', '3'], 'colour' => ['100', 'gram']]);

        $order = fn (string $good, int $qty, int $start, int $ready, ?string $note = null): FactoryOrder => Orders::create($b, ['form_key' => (string) Str::uuid(), 'item_id' => $goods[$good], 'qty' => $qty * 1000, 'start_on' => $day($start), 'ready_on' => $day($ready), 'for_whom' => $good === 'bucket' ? 'নমুনা দোকান' : null, 'note' => $note], $by);
        $make = fn (FactoryOrder $o, int $ago, int $good, int $spoilt = 0, ?string $why = null, ?array $left = null) => FactoryRuns::write($o, ['form_key' => (string) Str::uuid(), 'day' => $day($ago), 'good' => $good * 1000, 'spoilt' => $spoilt * 1000, 'spoilt_reason' => $why, 'leftover' => $left, 'note' => 'নমুনা'], $by);

        // Done: the handles, and the mugs with some spoilt and scrap that is melted again.
        $handles = $order('handle', 300, 5, 4);
        $make($handles, 5, 300);
        Orders::finish($handles, null);
        $mugs = $order('mug', 400, 4, 2);
        $make($mugs, 3, 385, 15, 'burnt', ['item_id' => $goods['scrap'], 'qty' => 1200, 'paisa' => 6000]);
        Orders::finish($mugs, 'নমুনা: ১৫টি নষ্ট, আর বানাতে হবে না');

        // Going: two days of work on buckets. Planned: more of them, for which something will be short.
        $buckets = $order('bucket', 250, 2, -2, 'নমুনা: নীল রং, ১২ লিটার, মুখের কিনারা মোটা');
        $make($buckets, 1, 98, 2, 'size');
        $make($buckets, 0, 75);
        $order('bucket', 400, 0, -6);

        // Batch 42 (M70.04): what the mugs and the whole factory cost beside materials.
        $cash = (string) SalesBook::cashAccountId($b);

        foreach ([['repair', 250, 3, $mugs], ['power', 1800, 1, null], ['transport', 300, 1, null]] as [$kind, $taka, $ago, $for]) {
            Costs::write($b, ['form_key' => (string) Str::uuid(), 'kind' => $kind, 'paisa' => $taka * 100, 'day' => $day($ago), 'order' => $for?->getKey(), 'pay' => 'now', 'account_id' => $cash, 'words' => 'নমুনা'], $by);
        }
        // M70.05: two orders of buyers, one of them partly delivered.
        BuyerDemo::fill($b, $goods, $by);
    }
}
