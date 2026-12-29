<?php

namespace App\Modules\FurnitureGoods\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\Unit;
use App\Models\User;
use App\Modules\FurnitureGoods\Models\FurnitureGood;
use App\Modules\FurnitureGoods\Models\FurnitureTally;
use App\Modules\FurnitureGoods\Support\FurnitureBook;
use App\Modules\FurnitureGoods\Support\Tallies;
use App\Modules\FurnitureMakes\Models\FurnitureMake;
use App\Modules\FurnitureMakes\Support\Makes;
use App\Modules\FurnitureOrders\Database\Seeders\FurnitureOrderDemo;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\WorkWages\Database\Seeders\WorkWagesDemo;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M71: "নমুনা ফার্নিচার ঘর" of রহিম উদ্দিন: logs measured and
 * bought with board, hardware and polish, one sawing, two kinds of furniture
 * for the showroom; then quotes and orders with their money
 * (FurnitureOrderDemo) and the makers with their wages (WorkWagesDemo), for
 * whom HR is on. Every name, size, quantity and price is invented and marked
 * নমুনা. Safe to run again. Added by hand (batch 42).
 */
class FurnitureDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা ফার্নিচার ঘর';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'furniture', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা বাজার']);

        foreach (['M71', 'M09', 'M11', 'M12', 'M14', 'M41', 'M79'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $module], ['enabled' => true]);
        }

        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Its goods may be there from an earlier run whose tables were rolled back: then they are left as they are.
            $there = FurnitureGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', 'like', '%(নমুনা)%')->exists();
            $there || DB::transaction(fn () => self::fill($business, (string) $owner->getKey()));
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo workshop, or null before this seeder ran. */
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
        $goods = $lines = [];

        // Kind, name, unit and words; for what is bought also how much came and the taka of one.
        foreach ([
            'log' => ['log', 'মেহগনি গোল কাঠ', 'cft', ['species' => 'মেহগনি']], 'plank' => ['wood', 'মেহগনি তক্তা', 'cft', ['species' => 'মেহগনি', 'size' => '১ ইঞ্চি পুরু', 'low_stock_qty' => '10']],
            'board' => ['board', 'পারটেক্স বোর্ড', 'sheet', ['size' => '৮ ফুট বাই ৪ ফুট', 'sheet_sqft' => '32', 'low_stock_qty' => '5'], 20, 1500], 'screw' => ['hardware', 'স্ক্রু', 'kg', ['low_stock_qty' => '2'], 10, 250], 'hinge' => ['hardware', 'কবজা', 'piece', ['low_stock_qty' => '20'], 100, 40],
            'polish' => ['polish', 'স্পিরিট পালিশ', 'litre', ['low_stock_qty' => '2'], 12, 400], 'dust' => ['other', 'কাঠের টুকরা', 'kg', []],
            'chair' => ['made', 'কাঠের চেয়ার', 'piece', ['species' => 'মেহগনি', 'sell_price' => '3500', 'sort' => 1]], 'table' => ['made', 'পড়ার টেবিল', 'piece', ['size' => '৪৮ বাই ২৪ ইঞ্চি', 'sell_price' => '9500', 'sort' => 2]],
        ] as $k => $g) {
            $goods[$k] = (string) FurnitureBook::add($b, $g[3] + ['kind' => $g[0], 'name' => $g[1].' (নমুনা)', 'unit' => $g[2]], $by)->item_id;
            isset($g[4]) && $lines[] = ['item_id' => $goods[$k], 'qty' => (string) $g[4], 'unit_id' => $units[$g[2]], 'rate' => (string) $g[5]];
        }

        // Three logs measured on the day they came, and bought by that measure.
        $seller = (string) Suppliers::quickAdd($b, 'নমুনা কাঠের আড়ত')->getKey();
        $tally = Tallies::save($b, ['form_key' => (string) Str::uuid(), 'kind' => FurnitureTally::LOG, 'day' => $day(12), 'party_id' => $seller, 'item_id' => $goods['log'], 'note' => 'নমুনা', 'rows' => [
            ['length' => '১০ ফুট', 'girth' => '৪৮', 'pieces' => '3'], ['length' => '৮ ফুট ৬ ইঞ্চি', 'girth' => '৫৪', 'pieces' => '2'], ['length' => '১২', 'girth' => '৪২', 'pieces' => '2'],
        ]], $by);
        PurchaseBook::purchase($b, ['voucher_date' => $day(12), 'party_id' => $seller, 'pay_mode' => 'none', 'payments' => [], 'notes' => 'নমুনা', 'lines' => [['item_id' => $goods['log'], 'qty' => (string) $tally->total_cft, 'unit_id' => $units['cft'], 'rate' => '900'], ...$lines]], $by);

        $make = fn (string $kind, int $ago, array $data) => Makes::write($b, $kind, $data + ['form_key' => (string) Str::uuid(), 'day' => $day($ago), 'note' => 'নমুনা'], $by);
        $rows = fn (array $of) => array_map(fn (string $k, string $q) => ['item_id' => $goods[$k], 'qty' => $q], array_keys($of), $of);
        $make(FurnitureMake::SAW, 10, ['out' => $rows(['log' => '50']), 'in' => $rows(['plank' => '34']), 'left' => [['item_id' => $goods['dust'], 'qty' => '40', 'taka' => '400']]]);
        $make(FurnitureMake::SHOW, 6, ['item_id' => $goods['chair'], 'qty' => '4', 'out' => $rows(['plank' => '4', 'screw' => '0.5', 'polish' => '1'])]);
        $make(FurnitureMake::SHOW, 4, ['item_id' => $goods['table'], 'qty' => '1', 'out' => $rows(['plank' => '2.5', 'board' => '1', 'screw' => '0.3', 'polish' => '0.5'])]);

        class_exists(FurnitureOrderDemo::class) && FurnitureOrderDemo::fill($b, $by);
        class_exists(WorkWagesDemo::class) && WorkWagesDemo::fill($b, 'furniture', $by);
    }
}
