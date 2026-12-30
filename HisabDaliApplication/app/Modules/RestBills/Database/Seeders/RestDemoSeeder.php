<?php

namespace App\Modules\RestBills\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\RestBills\Support\Bills;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestKitchen\Support\Slips;
use App\Modules\RestMenu\Models\RestSection;
use App\Modules\RestMenu\Support\Menu;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestRecipes\Support\DishRecipes;
use App\Modules\RestRecipes\Support\RestHouse;
use App\Modules\RestTables\Support\Tables;
use App\Modules\RestWaiters\Support\Waiters;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Support\StockBackfill;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M82: "নমুনা ভাতের হোটেল" of রহিম উদ্দিন: twelve things on the
 * menu with half and full, raw material and recipes, six tables, two waiters,
 * the market and waste of RestMarketDemo, and a week of orders with their
 * bills: one split, one parcel, one called off, one owed, one table that still
 * eats. No VAT and no service charge: nobody has answered that yet. Every
 * name, price and recipe is invented, none is a proposal. Safe to run again.
 * Added by hand (batch 46).
 */
class RestDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা ভাতের হোটেল';

    private const OWNER = '+8801711000001';

    /** section => goes to the kitchen, dishes: name, full, half */
    private const MENU = [
        'ভাত ও বিরিয়ানি' => [true, [['সাদা ভাত', '20', '10'], ['কাচ্চি বিরিয়ানি', '220', '130'], ['খিচুড়ি', '80', '45']]],
        'তরকারি' => [true, [['গরুর মাংস', '180', '100'], ['মুরগির ঝোল', '140', '80'], ['রুই মাছ', '130', null], ['ডিমের তরকারি', '50', null], ['ডাল', '20', null], ['ভর্তা', '20', null]]],
        'পানীয়' => [false, [['পানির বোতল (নমুনা)', '20', null], ['কোমল পানীয় (নমুনা)', '30', null], ['দই', '40', null]]],
    ];

    /** Bought ready and kept in the stock. */
    private const BOUGHT = ['পানির বোতল (নমুনা)' => 12, 'কোমল পানীয় (নমুনা)' => 21, 'দই' => 26];

    private const RAW = ['চাল' => 'kg', 'গরুর মাংস (কাঁচা)' => 'kg', 'মুরগি' => 'kg', 'রুই মাছ (কাঁচা)' => 'kg', 'মসুর ডাল' => 'kg', 'সয়াবিন তেল' => 'litre', 'ডিম' => 'piece'];

    /** dish => for ten full plates, invented */
    private const RECIPES = [
        'সাদা ভাত' => ['চাল' => '1.2'], 'কাচ্চি বিরিয়ানি' => ['চাল' => '1.5', 'গরুর মাংস (কাঁচা)' => '1.8', 'সয়াবিন তেল' => '0.3'], 'খিচুড়ি' => ['চাল' => '1', 'মসুর ডাল' => '0.4', 'সয়াবিন তেল' => '0.2'],
        'গরুর মাংস' => ['গরুর মাংস (কাঁচা)' => '1.5', 'সয়াবিন তেল' => '0.2'], 'মুরগির ঝোল' => ['মুরগি' => '2', 'সয়াবিন তেল' => '0.2'], 'ডিমের তরকারি' => ['ডিম' => '10', 'সয়াবিন তেল' => '0.1'], 'ডাল' => ['মসুর ডাল' => '0.5'],
    ];

    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', self::OWNER)->select('id'))->first();
    }

    public function run(): void
    {
        $owner = User::query()->where('mobile', self::OWNER)->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'restaurant', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'নমুনা বাজার']);

        foreach (['M82', 'M09', 'M12', 'M14'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $module], ['enabled' => true]);
        }

        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Vouchers of an earlier run stand even when the tables of the restaurant were rolled back: then nothing is written.
            $there = RestSection::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
            $there || DB::transaction(function () use ($business, $owner) {
                BusinessBooks::setUp($business);
                self::fill($business, (string) $owner->getKey());
            });
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private static function fill(Business $b, string $by): void
    {
        self::menu($b, $by);
        $tables = [...Tables::many($b, ['from' => '1', 'to' => '4', 'place' => 'নিচতলা', 'seats' => 4], $by), ...Tables::many($b, ['from' => '5', 'to' => '6', 'place' => 'দোতলা', 'seats' => 6], $by)];
        $waiters = array_map(fn (string $name) => (string) Waiters::add($b, ['name' => $name], $by)->getKey(), ['করিম (নমুনা)', 'জসিম (নমুনা)']);

        // The market of the week, so that the stock has what is cooked (M82.04).
        $market = 'App\\Modules\\RestMarket\\Database\\Seeders\\RestMarketDemo';
        class_exists($market) && $market::fill($b, $by);

        $items = Menu::sizes($b)->mapWithKeys(fn ($s) => [$s->dish->name.($s->size === 'half' ? ' ½' : '') => (string) $s->item_id])->all();
        $rows = fn (array $food) => array_map(fn (string $name, int $n) => ['item_id' => $items[$name], 'qty' => $n], array_keys($food), $food);
        $table = fn (int $n, array $food, int $guests = 2) => Orders::open($b, ['kind' => RestOrder::TABLE, 'table_id' => (string) $tables[$n - 1]->getKey(), 'waiter_id' => $waiters[$n % 2], 'guests' => $guests, 'rows' => $rows($food)], $by);
        $bill = fn (?RestOrder $order, array $data = []) => Bills::make($b, $order, $data + ['form_key' => (string) Str::uuid(), 'payments' => [['account_id' => (string) SalesBook::cashAccountId($b), 'amount' => null]], 'auto_pay' => true], $by);
        $cooked = function (RestOrder $order) use ($by) {
            Orders::send($order, $by);

            foreach (RestSlip::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->get() as $slip) {
                foreach ([RestSlip::COOKING, RestSlip::READY, RestSlip::SERVED] as $state) {
                    Slips::to($slip->fresh(), $state);
                }
            }
        };

        foreach ([6, 5, 4, 3, 2, 1] as $i => $back) {
            self::on($back, function () use ($b, $by, $i, $table, $bill, $cooked, $rows) {
                $one = $table(1 + $i % 6, ['কাচ্চি বিরিয়ানি' => 2 + $i % 3, 'কাচ্চি বিরিয়ানি ½' => 1, 'কোমল পানীয় (নমুনা)' => 3], 4);
                $cooked($one);
                $two = $table(1 + ($i + 2) % 6, ['সাদা ভাত' => 4, 'মুরগির ঝোল' => 1, 'ডাল' => 2, 'ভর্তা' => 1]);
                $cooked($two);
                $bill($one, $i === 2 ? ['less_type' => 'percent', 'less_value' => '5'] : []);

                if ($i === 3) {
                    // Two friends pay apart.
                    $lines = $two->lines()->pluck('id', 'name');
                    $bill($two, ['lines' => [(string) $lines['সাদা ভাত'] => 2, (string) $lines['মুরগির ঝোল'] => 1]]);
                    $bill($two);
                } elseif ($i === 4) {
                    $bill($two, ['customer_name' => 'নমুনা গ্রাহক', 'payments' => [['account_id' => (string) SalesBook::cashAccountId($b), 'amount' => '100']], 'auto_pay' => false]);
                } else {
                    $bill($two);
                }

                $i === 1 && $bill(null, ['order' => ['kind' => RestOrder::PARCEL, 'rows' => $rows(['খিচুড়ি' => 3, 'পানির বোতল (নমুনা)' => 1])]]);

                if ($i === 5) {
                    $off = $table(6, ['গরুর মাংস' => 1, 'সাদা ভাত ½' => 2]);
                    Orders::send($off, $by);
                    Orders::cancel($off, 'গেস্ট চলে গেছেন (নমুনা)', false, $by);
                }
            });
        }

        // Now: one table has paid, one still eats.
        $done = $table(2, ['খিচুড়ি' => 2, 'ডিমের তরকারি' => 2]);
        $cooked($done);
        $bill($done);
        Orders::send($table(3, ['সাদা ভাত' => 2, 'গরুর মাংস ½' => 2, 'ডাল' => 1], 3), $by);
    }

    private static function menu(Business $b, string $by): void
    {
        foreach (self::MENU as $name => [$kitchen, $dishes]) {
            $section = MenuBook::saveSection($b, ['name' => $name, 'kitchen' => $kitchen]);

            foreach ($dishes as [$dish, $full, $half]) {
                MenuBook::add($b, ['name' => $dish, 'section_id' => (string) $section->getKey(), 'kind' => isset(self::BOUGHT[$dish]) ? 'bought' : 'cooked', 'unit' => isset(self::BOUGHT[$dish]) ? 'piece' : 'plate', 'sizes' => array_values(array_filter([['size' => 'full', 'share' => '1', 'price' => $full], $half === null ? null : ['size' => 'half', 'share' => '0.5', 'price' => $half]]))], $by);
            }
        }

        $raw = [];

        foreach (self::RAW as $name => $unit) {
            $raw[$name] = DishRecipes::addMaterial($b, $name, $unit);
        }

        $full = Menu::sizes($b)->where('size', 'full')->keyBy(fn ($s) => (string) $s->dish->name);

        foreach (self::RECIPES as $dish => $lines) {
            Recipes::save($b, ['item_id' => (string) $full[$dish]->item_id, 'yield_qty' => '10', 'lines' => array_map(fn (string $name, string $qty) => ['item_id' => (string) $raw[$name]->getKey(), 'qty' => $qty, 'unit_id' => (string) $raw[$name]->base_unit_id], array_keys($lines), $lines)], $by, new RestHouse);
        }

        // What is bought ready, bought a while ago.
        foreach (self::BOUGHT as $dish => $taka) {
            $full[$dish]->item->forceFill(['opening_qty' => '60', 'opening_rate' => (string) $taka, 'opening_date' => Carbon::now('Asia/Dhaka')->subDays(10)->toDateString(), 'low_stock_qty' => '12'])->save();
            StockBackfill::forItem($full[$dish]->item);
        }
    }

    /** Everything on its own day, as a person would have done it. */
    private static function on(int $back, Closure $do): void
    {
        $was = Carbon::getTestNow();
        Carbon::setTestNow(Carbon::now()->subDays($back)->setTimezone('Asia/Dhaka')->setTime(13, 30)->utc());

        try {
            $do();
        } finally {
            Carbon::setTestNow($was);
        }
    }
}
