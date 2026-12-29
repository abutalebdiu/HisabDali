<?php

namespace App\Modules\FurnitureOrders\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use App\Modules\WorkWages\Tests\WalksPages;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M71 The whole way of a carpenter with a small showroom, on the pages alone and with Bangla digits. Added by hand (batch 42). */
class FurnitureWalkTest extends TestCase
{
    use RefreshDatabase;
    use VehicleTestSetup;
    use WalksPages;

    private Business $b;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2027-01-14 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [, $this->b] = $this->owner('furniture');
        BusinessBooks::setUp($this->b);
        $this->on(['M71', 'M09', 'M11', 'M12', 'M14', 'M41']);
        Posting::post($this->b, '2027-01-01', ['1010' => 90000_00, '3010' => -90000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
    }

    /** @param list<string> $modules */
    private function on(array $modules): void
    {
        foreach ($modules as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->b->id, 'module' => $module], ['enabled' => true]);
        }

        $this->freshAccess();
    }

    private function net(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->b->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    public function test_from_a_log_to_the_last_instalment(): void
    {
        $this->go(route('panel.home'));

        foreach ([['log', 'মেহগনি গোল কাঠ'], ['wood', 'মেহগনি তক্তা'], ['made', 'চেয়ার'], ['hardware', 'স্ক্রু']] as [$kind, $name]) {
            $this->go(route('panel.furniture_goods.create', ['kind' => $kind]));
            $this->send('/furniture_goods', ['kind' => $kind, 'name' => $name, 'species' => $kind === 'made' ? null : 'মেহগনি', 'sell_price' => $kind === 'made' ? '৩৫০০' : null, 'unit' => $kind === 'hardware' ? 'kg' : null]);
        }

        // Two logs of ten feet, 48 inches round: 10 cubic feet each.
        $this->go(route('panel.furniture_goods.measure'));
        $this->send('/measure', ['rows[0][length]' => '১০ ফুট', 'rows[0][girth]' => '৪৮', 'rows[0][pieces]' => '২', 'item_id' => '@মেহগনি গোল কাঠ', 'from_words' => 'রফিক কাঠঘর']);
        $this->sees('২০', 'রফিক কাঠঘর');
        $this->follow('/purchases/create');
        $this->send('/purchases', ['lines[0][rate]' => '১০০০', 'pay_mode' => 'full']);
        $this->assertSame([70000_00, 20000_00], [$this->net('1010'), $this->net('1210') + $this->net('1200') + $this->net('1220')]);

        // Sawn: 15 of 20 cubic feet come out as planks.
        $this->go(route('panel.furniture_makes.create', ['kind' => 'saw']));
        $this->send('/furniture_makes', ['out[0][item_id]' => '@মেহগনি গোল কাঠ', 'out[0][qty]' => '২০', 'in[0][item_id]' => '@মেহগনি তক্তা', 'in[0][qty]' => '১৫']);
        $this->sees('৭৫', '৳২০,০০০');

        // A quote for a passer-by, then his order with money ahead.
        $this->go(route('panel.furniture_orders.create', ['quote' => 1]));
        $this->send('/furniture_orders', ['name' => 'সালমা বেগম', 'pieces[0][what]' => 'খাট', 'pieces[0][price]' => '২৫০০০', 'pieces[0][length]' => '৭ ফুট', 'pieces[0][width]' => '৬ ফুট', 'pieces[0][wood]' => 'মেহগনি']);
        $this->sees('সালমা বেগম', 'খাট', '৳২৫,০০০');
        $order = $this->at;
        $this->follow('/sheet');
        $this->seesNot('২৫,০০০');
        $this->go($order);
        $this->follow('/paper');
        $this->go($order);
        $this->send('/order', ['mobile' => '০১৭১১০০০০০১', 'ready_on' => $this->bn('2027-01-25')]);
        $this->send('/pay', ['paid' => '১০০০০']);
        $this->sees('৳১৫,০০০');
        $this->send('/fits');
        $this->send('/step', ['to' => 'making']);
        $this->follow('/furniture_makes/create');
        $this->send('/furniture_makes', ['out[0][item_id]' => '@মেহগনি তক্তা', 'out[0][qty]' => '৬']);
        $this->go($order);
        $this->sees('৳৮,০০০');
        $this->send('/step', ['to' => 'ready']);
        $this->go(route('panel.furniture_orders.ready'));
        $this->sees('সালমা বেগম');

        // Handed over with the bill, the rest in three instalments, the first paid.
        $this->go($order);
        $this->follow('/bill');
        $this->send('/bill');
        $this->sees('৳১৫,০০০');
        $this->follow('/sale_plans/create');
        $this->send('/sale_plans', ['count' => '৩', 'freq' => 'monthly', 'first_on' => $this->bn('2027-02-01')], null, 'show=1');
        $this->sees('৳১৫,০০০');
        $this->send('/sale_plans');
        $this->send('/pay', ['amount' => '৫০০০']);
        $this->go($order);

        // A chair for the showroom, made once more, and one sold by instalments.
        $this->go(route('panel.furniture_makes.create', ['kind' => 'show']));
        $this->send('/furniture_makes', ['item_id' => '@চেয়ার', 'qty' => '২', 'out[0][item_id]' => '@মেহগনি তক্তা', 'out[0][qty]' => '৩']);
        $this->send('/again');
        $this->go(route('panel.furniture_goods.showroom'));
        $this->follow('/sale_plans/create?item=');
        $this->send('/sale_plans', ['name' => 'কামাল', 'mobile' => '০১৭১১০০০০০২', 'items[0][price]' => '৪০০০', 'down' => '১০০০', 'count' => '২', 'freq' => 'monthly', 'first_on' => $this->bn('2027-02-01')], null, 'show=1');
        $this->send('/sale_plans');
        $this->go(route('panel.furniture_goods.showroom'));
        // Names of makers come with HR only.
        $this->go(route('panel.furniture_wages.index'));
        $this->sees('কর্মচারী ও হাজিরা');
        $this->seesNot('হাশেম');
        $this->on(['M79']);
        $this->go(route('panel.furniture_wages.index'));
        $this->send('/people', ['name' => 'মিস্ত্রি হাশেম']);
        // The same bed once more for the same customer, with a job of the maker; paid in full at delivery.
        $this->go($order);
        $this->send('/copy');
        $this->send('/order', ['ready_on' => $this->bn('2027-02-25')]);
        $second = $this->at;
        $this->follow('/furniture_wages/work');
        $this->send('/work', ['party_id' => '@হাশেম', 'kind' => 'job', 'sum' => '৩০০০', 'step' => 'কাঠের কাজ']);
        $this->sees('মিস্ত্রি হাশেম', '৳৩,০০০');
        $this->go($second);
        $this->sees('মজুরি, হিসাব বাকি ৳৩,০০০', 'যা থাকল ৳২২,০০০');
        $this->follow('/bill');
        $this->send('/bill', ['paid' => '২৫০০০']);
        $this->sees('ডেলিভারি হয়েছে');
        $this->go(route('panel.furniture_wages.index'));
        $this->follow('/reckon');
        $this->send('/reckon');
        $this->follow('/pay');
        $this->send('/pay');
        $this->sees('পাওনা ৳০.০০');
        $this->go($second);
        $this->sees('মজুরি, হিসাব করা ৳৩,০০০', 'যা থাকল ৳২২,০০০');
        // The van that brought it was paid later: a cost of this order on the common page, although it is over.
        $this->follow('/expenses/create');
        $this->send('/expenses', ['lines[0][account_id]' => '@যাতায়াত', 'lines[0][amount]' => '৫০০']);
        $this->go($second);
        $this->sees('যা থাকল ৳২১,৫০০');
        $this->go(route('panel.furniture_wages.report'));
        $this->go(route('panel.furniture_orders.report'));
        $this->sees('যা থাকল ৳৩৮,৫০০');
        $this->go(route('panel.furniture_makes.report'));
        $this->sees('শতকরা ৭৫ ভাগ', 'অর্ডারে যত মাল লেগেছে ৳৮,০০০');
        $this->go(route('panel.sale_plans.report'));
        $this->sees('বাকি ৳১৩,০০০');
        // The box: what was there, less wood, wage and van, and all that came in.
        $this->assertSame([90000_00 - 20000_00 - 3000_00 - 500_00 + 41000_00, 13000_00, 0], [$this->net('1010'), $this->net('1100'), $this->net('2020')]);
        $this->nothingBroken();
        $this->nothingInTheOtherBusiness('furniture', ['M71', 'M09', 'M11', 'M12', 'M14', 'M41', 'M79'], ['সালমা', 'হাশেম', 'রফিক কাঠঘর']);
    }

    /** Things that go wrong on the way: a wrong bill with an instalment on it, an order that is called off, a delivery taken back. */
    public function test_a_wrong_bill_and_an_order_that_is_called_off(): void
    {
        $this->go(route('panel.furniture_orders.create'));
        $this->send('/furniture_orders', ['name' => 'রুবেল', 'mobile' => '০১৭১১০০০০০৩', 'pieces[0][what]' => 'আলমারি', 'pieces[0][price]' => '২০০০০', 'paid' => '৫০০০']);
        $order = $this->at;
        $this->follow('/bill');
        $this->send('/bill');
        $this->follow('/sale_plans/create');
        $this->send('/sale_plans', ['count' => '৩', 'freq' => 'monthly', 'first_on' => $this->bn('2027-02-01')], null, 'show=1');
        $this->send('/sale_plans');
        $plan = $this->at;
        $this->send('/pay', ['amount' => '৫০০০']);

        // The bill was wrong: all he gave is still money for his order.
        $this->go($order);
        $this->send('/unbill', ['reason' => 'দাম ভুল ছিল, ঠিক করতে হবে']);
        $this->sees('বিল তুলে নেওয়া হলো', 'পাওয়া গেছে ৳১০,০০০', 'বাকি ৳১০,০০০');
        $this->go($plan);
        $this->sees('বন্ধ');
        $this->go($order);
        $this->follow('/edit');
        $this->send(parse_url($order, PHP_URL_PATH), ['pieces[0][price]' => '২২০০০']);
        $this->follow('/bill');
        $this->sees('মোট ৳২২,০০০', 'বাকি ৳১২,০০০');
        $this->send('/bill');
        $this->sees('ডেলিভারি হয়েছে', 'বাকি কিস্তিতে নিন');
        $this->follow('/sale_plans/create');
        $this->sees('বাকি ৳১২,০০০');
        $this->send('/sale_plans', ['count' => '২', 'freq' => 'monthly', 'first_on' => $this->bn('2027-02-01')], null, 'show=1');
        $this->send('/sale_plans');
        $this->go($order);
        $this->send('/undeliver');
        $this->sees('মাল দিয়ে দিলাম', 'কিস্তি দেখুন');
        $this->send('/deliver');

        // Another order is called off: a part of the advance goes back, the rest is kept.
        $this->go(route('panel.furniture_orders.create'));
        $this->send('/furniture_orders', ['party_id' => '@রুবেল', 'pieces[0][what]' => 'টেবিল', 'pieces[0][price]' => '৮০০০', 'paid' => '৩০০০']);
        $second = $this->at;
        $this->follow('/cancel');
        $this->sees('এ পর্যন্ত পাওয়া গেছে ৳৩,০০০');
        $this->send('/cancel', ['reason' => 'আর লাগবে না', 'back' => '২০০০', 'keep' => '১০০০']);
        $this->sees('অর্ডার বাতিল হলো', 'রেখে দেওয়া হয়েছে ৳১,০০০', 'ফেরত দেওয়া হয়েছে ৳২,০০০');
        $this->seesNot('এখনো চূড়ান্ত নয়');
        $this->assertSame([90000_00 + 10000_00 + 1000_00, 12000_00], [$this->net('1010'), $this->net('1100')]);
        $this->nothingBroken();
    }
}
