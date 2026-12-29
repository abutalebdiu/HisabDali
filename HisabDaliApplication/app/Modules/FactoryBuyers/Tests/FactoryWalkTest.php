<?php

namespace App\Modules\FactoryBuyers\Tests;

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

/** M70 The whole way of a small factory with HR, on the pages alone and with Bangla digits. Added by hand (batch 42). */
class FactoryWalkTest extends TestCase
{
    use RefreshDatabase;
    use VehicleTestSetup;
    use WalksPages;

    private Business $b;

    private function net(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->b->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    private function workshop(): void
    {
        Http::preventStrayRequests();
        $this->clockAt('2027-01-14 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [, $this->b] = $this->owner('factory');
        BusinessBooks::setUp($this->b);

        foreach (['M70', 'M09', 'M11', 'M12', 'M41', 'M79'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->b->id, 'module' => $module], ['enabled' => true]);
        }

        Posting::post($this->b, '2027-01-01', ['1010' => 50000_00, '3010' => -50000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');

        // The goods, what a bucket is made of, and granules bought.
        $this->go(route('panel.home'));

        foreach ([['raw', 'দানা', 'kg', null], ['made', 'বালতি', 'piece', '150']] as [$kind, $name, $unit, $price]) {
            $this->go(route('panel.factory_goods.create', ['kind' => $kind]));
            $this->send('/factory_goods', ['kind' => $kind, 'name' => $name, 'unit' => $unit, 'sell_price' => $price === null ? null : $this->bn($price)]);
        }

        $this->go(route('panel.factory_boms.create'));
        $this->send('/factory_boms', ['item_id' => '@বালতি', 'yield_qty' => '১০', 'lines[0][item_id]' => '@দানা', 'lines[0][qty]' => '৫', 'lines[0][unit_id]' => '@কেজি']);
        $this->go(route('panel.purchases.create', ['item' => DB::table('items')->where('name', 'দানা')->value('id')]));
        $this->send('/purchases', ['lines[0][qty]' => '২০০', 'lines[0][rate]' => '১০০', 'pay_mode' => 'full']);
        $this->assertSame(30000_00, $this->net('1010'));
    }

    public function test_from_the_first_worker_to_goods_that_come_back(): void
    {
        $this->workshop();
        $net = $this->net(...);

        // Two makers and what a bucket is worth to them.
        $this->go(route('panel.factory_wages.index'));

        foreach (['করিম', 'রহিম'] as $name) {
            $this->send('/factory_wages/people', ['name' => $name]);
            $this->sees($name);
        }

        $this->go(route('panel.factory_wages.rates.create'));
        $this->send('/rates', ['basis' => 'piece', 'rate' => '৬', 'per_qty' => '১', 'item_id' => '@বালতি', 'starts_on' => $this->bn('2027-01-01')]);
        $this->sees('বালতি', '৳৬');

        // An order of a buyer with money ahead, more than is in the store.
        $this->go(route('panel.home'));
        $this->go(route('panel.factory_buyers.create'));
        $bucket = (string) DB::table('items')->where('name', 'বালতি')->value('id');
        $this->send('/factory_buyers', ['party_name' => 'মায়ের দোয়া স্টোর', 'needed_on' => $this->bn('2027-01-20'), "goods[$bucket][qty]" => '১০০', "goods[$bucket][rate]" => '১৫০', 'paid' => '২০০০']);
        $order = $this->at;
        $this->sees('মায়ের দোয়া স্টোর', '৳১৫,০০০', '৳২,০০০', '৳১৩,০০০');

        // Made for it by two people.
        $this->send('/produce');
        $this->follow('/factory_orders/');
        $this->sees('মায়ের দোয়া স্টোর');
        $make = $this->at;
        $this->follow('/made');
        $this->send('/made', ['good' => '১০০', 'people[0][id]' => '@করিম', 'people[1][id]' => '@রহিম']);
        $this->sees('করিম', 'রহিম');

        // Reckoned and paid: 50 pieces each at 6 taka; one gets an advance on top.
        $this->go(route('panel.factory_wages.index'));
        $this->follow('/reckon');
        $this->sees('৳৩০০');
        $this->send('/reckon');
        $this->assertSame([600_00, -600_00], [$net('5140'), $net('2020')]);
        $this->go(route('panel.factory_wages.pay'));
        $this->send('/pay');
        $this->assertSame([0, 30000_00 - 600_00 + 2000_00], [$net('2020'), $net('1010')]);

        // What a bucket costs.
        $this->go(route('panel.factory_costs.index'));
        $this->follow('/factory_costs/create');
        $this->send('/factory_costs', ['kind' => 'power', 'sum' => '৪০০']);
        $this->go($make);
        $this->follow('/factory_costs/orders/');
        $this->sees('৳৫৬.০০', '৳৬০০.০০');
        $this->follow('/factory_costs/create');
        $this->send('/factory_costs', ['kind' => 'repair', 'sum' => '১০০']);
        $this->go(route('panel.factory_costs.index'));
        $this->follow('বালতি');
        // 5,000 of granules, 600 of wages and 100 of repair for a hundred pieces.
        $this->sees('এক পিস-এ থাকে ৳৯৩.০০');

        // Delivered in two parts, a taka note in between, and ten come back.
        $this->go($order);
        $this->follow('/hand');
        $this->send('/hand', ['lines['.DB::table('quotation_lines')->value('id').']' => '৬০', 'took_by' => 'জামাল', 'vehicle' => 'ভ্যান']);
        $this->sees('জামাল', 'বাকি ৳১৩,০০০');
        $this->follow('/paper/');
        $this->sees('বালতি', '৬০', 'জামাল');
        $this->seesNot('৳', '১৫০');
        $this->go($order);
        $this->send('/money', ['paid' => '৫০০০']);
        $this->follow('/hand');
        $this->send('/hand', ['took_by' => 'জামাল']);
        $this->sees('সব দেওয়া হয়েছে', 'বাকি ৳৮,০০০');
        $bill = DB::table('vouchers')->where('voucher_type', 'sale')->orderBy('number')->value('id');
        $this->follow($bill);
        $this->follow('ফেরত');
        $line = DB::table('voucher_lines')->where('voucher_id', $bill)->where('line_kind', 'item')->value('id');
        $this->send('/returns', ["lines[$line][qty]" => '১০', 'return_reason' => 'হাতল ভাঙা ছিল']);
        $this->sees('৳১,৫০০');
        $this->go($order);
        $this->sees('ফেরত এসেছে ১০ পিস', 'মোট ৳১৩,৫০০', 'বাকি ৳৬,৫০০');
        $this->go(route('panel.factory_buyers.report'));
        $this->sees('মায়ের দোয়া স্টোর ১ ৳১৩,৫০০');
        $this->go(route('panel.home'));
        $this->assertSame([6500_00, 0, 15000_00 + 10 * 50_00], [$net('1100'), $net('2010'), $net('1200') + $net('1210') + $net('1220')]);
        $this->nothingBroken();
        $this->nothingInTheOtherBusiness('factory', ['M70', 'M09', 'M11', 'M12', 'M41', 'M79'], ['করিম', 'মায়ের দোয়া', 'জামাল']);
    }

    /** Things that go wrong on the way: a wrong run whose wage is reckoned, a delivery taken back, the rest called off, HR switched off. */
    public function test_wrong_entries_are_put_right(): void
    {
        $this->workshop();
        $this->go(route('panel.factory_wages.index'));
        $this->send('/people', ['name' => 'করিম']);
        $this->go(route('panel.factory_buyers.create'));
        $bucket = (string) DB::table('items')->where('name', 'বালতি')->value('id');
        $this->send('/factory_buyers', ['party_name' => 'রহমান স্টোর', 'needed_on' => $this->bn('2027-01-20'), "goods[$bucket][qty]" => '২০', "goods[$bucket][rate]" => '১৫০', 'paid' => '৩০০০']);
        $order = $this->at;
        $this->send('/produce');
        $this->follow('/factory_orders/');
        $make = $this->at;
        $this->follow('/made');
        $this->send('/made', ['good' => '২০', 'people[0][id]' => '@করিম']);
        $this->go(route('panel.factory_wages.index'));
        $this->sees('মজুরি ঠিক করা নেই', 'করিম');
        $this->follow('/rates/create');
        $this->send('/rates', ['basis' => 'piece', 'rate' => '৬', 'per_qty' => '১', 'starts_on' => $this->bn('2027-01-01')]);
        $this->go(route('panel.factory_wages.reckon'));
        $this->send('/reckon');
        $run = $this->at;

        $this->go($make);
        $entry = DB::table('factory_runs')->value('id');
        $this->send('/undo', ['reason' => 'আসলে ১২টা হয়েছিল'], '*');
        $this->sees('আগে মজুরির পাতা থেকে সেই হিসাব বাতিল করুন', 'তৈরি ২০ পিস');
        $this->go($run);
        $this->send('/undo', ['reason' => 'আসলে ১২টা হয়েছিল']);
        $this->go($make);
        $this->send('/undo', ['reason' => 'আসলে ১২টা হয়েছিল']);
        $this->sees('লেখা বাতিল হলো', 'তৈরি ০ পিস');
        $this->follow('/made');
        $this->send('/made', ['good' => '১২', 'people[0][id]' => '@করিম']);

        // Twelve go out, the bill is taken back on the page of the sale, and they go out again.
        $this->go($order);
        $this->follow('/hand');
        $this->send('/hand');
        $this->follow(DB::table('vouchers')->where('voucher_type', 'sale')->value('id'));
        $this->sees('১২ পিস × ৳১৫০');
        $this->send('/reverse', ['reason' => 'মেমো ভুল হয়েছে, আবার হবে']);
        $this->go($order);
        $this->sees('গুদামে ১২ পিস', 'তৈরি হচ্ছে ৮ পিস', 'জমা ৳৩,০০০', 'মেমো বাতিল হয়েছে');
        $this->follow('/hand');
        $this->send('/hand');
        // The rest is called off: he paid 3,000 and took 1,800.
        $this->send('/off', ['word' => 'বাকিটা লাগবে না', 'back' => '1200']);
        $this->sees('মোট ৳১,৮০০.০০ জমা ৳১,৮০০.০০ বাকি ৳০.০০');
        $this->assertSame([0, 30000_00 + 1800_00], [$this->net('1100'), $this->net('1010')]);

        // Without HR nothing breaks: what is there is seen, no name is asked.
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $this->b->id)->where('module', 'M79')->update(['enabled' => false]);
        $this->freshAccess();

        foreach ([$make, $order, route('panel.factory_wages.index'), route('panel.factory_wages.work'), route('panel.factory_wages.reckon'), route('panel.factory_wages.attendance'), route('panel.factory_costs.index'), route('panel.factory_orders.index')] as $url) {
            $this->go($url);
        }

        $this->go(route('panel.factory_wages.index'));
        $this->sees('কর্মচারী ও হাজিরা', 'করিম');
        $this->nothingBroken();
    }
}
