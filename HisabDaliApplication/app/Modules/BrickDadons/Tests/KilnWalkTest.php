<?php

namespace App\Modules\BrickDadons\Tests;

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

/** M72 The whole way of a kiln without HR, purchases and sales: money ahead before the season to what is carried into the next. On the pages alone, with Bangla digits. Added by hand (batch 42). */
class KilnWalkTest extends TestCase
{
    use RefreshDatabase;
    use VehicleTestSetup;
    use WalksPages;

    private Business $b;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-10-20 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [, $this->b] = $this->owner('brick');
        BusinessBooks::setUp($this->b);

        foreach (['M72', 'M09', 'M34', 'M41'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->b->id, 'module' => $module], ['enabled' => true]);
        }

        $this->freshAccess();
        Posting::post($this->b, '2026-10-01', ['1010' => 1000000_00, '3010' => -1000000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
    }

    private function net(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->b->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    public function test_from_money_ahead_to_the_next_season(): void
    {
        $this->go(route('panel.home'));
        $this->go(route('panel.brick_seasons.create'));
        $this->send('/brick_seasons', ['name' => '২০২৬-২৭', 'starts_on' => $this->bn('2026-11-01')]);
        $season = $this->at;
        $this->sees('২০২৬-২৭');

        // A sardar, what was agreed, and money ahead before the season starts.
        $this->go(route('panel.brick_sardars.create'));
        $this->send('/brick_sardars', ['who' => 'জব্বার সর্দার', 'who_mobile' => '০১৭১১০০০০০১', 'works[]' => 'raw', 'people' => '২৫']);
        $this->sees('জব্বার সর্দার', '২৫ জন');
        $this->follow('/brick_deals/create');
        $this->send('/brick_deals', ['rate' => '৯০০', 'agreed_on' => $this->bn('2026-10-20')]);
        $this->sees('হাজারে ৳৯০০');
        $this->go(route('panel.brick_dadons.give'));
        $this->send('/brick_dadons', ['party_id' => '@জব্বার', 'amount' => '১০০০০০']);
        $this->sees('৳১,০০,০০০');
        $this->assertSame([900000_00, 100000_00], [$this->net('1010'), $this->net('1120')]);

        // The season runs: raw bricks, rain, a round, the fire, ready bricks.
        $this->clockAt('2026-11-10 12:00');
        $this->go(route('panel.home'));
        $this->go($season);
        $this->send('/start');
        $this->follow('/brick_seasons/raw');
        $this->send('/raw', ['qty' => '১০০০০০', 'party_id' => '@জব্বার', 'day' => $this->bn('2026-11-10')]);
        $this->follow('/brick_seasons/raw');
        $this->follow('kind=lost');
        $this->send('/raw', ['qty' => '২০০০', 'why' => 'rain']);
        $this->go(route('panel.brick_seasons.load'));
        $this->send('/load', ['qty' => '৮০০০০', 'fire_on' => $this->bn('2026-11-10')]);
        $this->sees('রাউন্ড ১', '৮০,০০০');
        $this->clockAt('2026-11-25 12:00');
        $this->follow('/brick_seasons/out');
        $this->send('/out', ['lot' => (string) DB::table('brick_lots')->value('id'), 'good' => '৭৫০০০', 'broken' => '৫০০০']);
        $this->sees('৭৫,০০০', '৯৩.৮%');

        // Coal straight as a cost, owed; and coal kept in the store, bought and burnt.
        $this->go(route('panel.brick_costs.create', ['kind' => 'coal']));
        $this->send('/brick_costs', ['kind' => 'coal', 'sum' => '২০০০০০', 'qty' => '১০', 'unit' => '@টন', 'pay' => '@বাকি', 'who' => 'কয়লা ঘর']);
        $this->sees('কয়লা ঘর', '১ টন-এ ৳২০,০০০');
        $this->go(route('panel.brick_costs.use'));
        $this->sees('স্টকে কোনো মাল নেই');
        $this->follow('/items/create');
        $this->send('/items', ['item_type' => 'input', 'name' => 'কয়লা', 'category_id' => '@অন্যান্য', 'base_unit_id' => '@কেজি', 'pack_unit_id' => '@টন', 'pack_factor' => '১০০০']);
        $coal = (string) DB::table('items')->where('name', 'কয়লা')->value('id');
        $this->go(route('panel.brick_costs.use'));
        $this->sees('কয়লা কেনা লিখুন');
        $this->go(route('panel.purchases.create', ['item' => $coal]));
        $this->send('/purchases', ['lines[0][qty]' => '৫০০০', 'lines[0][rate]' => '২০', 'pay_mode' => 'full']);
        $this->go(route('panel.brick_costs.use'));
        $this->send('/use', ['goods[0][item_id]' => '@কয়লা', 'goods[0][qty]' => '৩', 'goods[0][unit_id]' => '@টন', 'lot' => '@রাউন্ড ১']);
        $this->sees('৩ টন');
        // What came out of the store is owed to nobody.
        $this->assertSame(1, substr_count($this->says(), 'বাকিতে লেখা'));
        $this->assertSame([260000_00, 40000_00], [$this->net('5951'), $this->net('1200') + $this->net('1210') + $this->net('1220')]);

        // Money for the week, before anything is reckoned; the sardar has no page of work without a rate.
        $this->go(route('panel.brick_wages.index'));
        $this->sees('হিসাব হয়নি ১ কাজ · ৳৯০,০০০');
        $this->follow('জব্বার');
        $this->follow('/pay');
        $this->send('/pay', ['pay['.DB::table('brick_sardars')->value('party_id').'][amount]' => '২০০০০', 'ahead' => true]);
        $this->sees('এর মধ্যে আগাম ৳২০,০০০');

        // The end of the season: 90,000 earned, 20,000 got; 70,000 is taken off, 30,000 stays for the next season.
        $this->clockAt('2027-04-20 12:00');
        $this->go(route('panel.brick_dadons.index'));
        $this->sees('জব্বার সর্দার', 'বাকি ৳১,০০,০০০');
        $this->follow('জব্বার');
        $this->follow('/settle');
        $this->sees('আগে মজুরির হিসাব করুন');
        $this->follow('/brick_wages/reckon');
        $this->send('/reckon');
        $this->sees('দাদনের সাথে হিসাব মেলান', 'বাকি পাওনা ৳৭০,০০০');
        // From the wages back to settling, before any money is given.
        $this->follow('/settle');
        $this->sees('এখন পাওনা ৳৭০,০০০');
        $this->send('/settle');
        $this->sees('দাদন বাকি ৳৩০,০০০');
        $this->assertSame([30000_00, 0, 90000_00], [$this->net('1120'), $this->net('2010') + 200000_00, $this->net('5140')]);
        $this->follow('/print');

        // Closed with bricks still in the field, and the next season with what was carried over.
        $this->go($season);
        $this->sees('১ জনের দাদন এখনো মেলানো হয়নি', '১৮,০০০');
        $this->send('/close', [], '*');
        $this->send('/close', ['reason' => 'বর্ষা এসে গেছে']);
        $this->sees('মৌসুম বন্ধ হয়েছে', 'বর্ষা এসে গেছে');
        foreach (['brick_seasons.raw', 'brick_seasons.load', 'brick_seasons.out', 'brick_costs.create', 'brick_costs.use', 'brick_dadons.give', 'brick_deals.create'] as $page) {
            $this->go(route('panel.'.$page));
        }
        $this->clockAt('2027-10-25 12:00');
        $this->go(route('panel.brick_seasons.create'));
        $this->send('/brick_seasons', ['name' => '২০২৭-২৮', 'starts_on' => $this->bn('2027-10-20')]);
        $this->sees('২০২৭-২৮', 'মাঠে আছে ০');
        $this->go(route('panel.brick_dadons.index'));
        $this->sees('আগের মৌসুম থেকে আসা ৳৩০,০০০');
        $this->go(route('panel.brick_costs.report'));
        $this->sees('আগের মৌসুমে ৳৪,৬৬৬.৬৭', '১৭.৩৩৩ টন');
        $this->go(route('panel.brick_dadons.report'));
        $this->sees('শেষে বাকি ৳৩০,০০০');
        $this->go(route('panel.home'));
        $this->sees('আজকের ভাটা');
        $this->nothingBroken();
        $this->nothingInTheOtherBusiness('brick', ['M72', 'M09', 'M34', 'M41'], ['জব্বার', 'কয়লা ঘর']);
    }

    /** Things that go wrong on the way: work without a rate, a wrong number that is reckoned already, a settling that is taken back. */
    public function test_wrong_entries_are_put_right(): void
    {
        $this->clockAt('2027-01-10 12:00');
        $this->go(route('panel.brick_costs.create'));
        $this->sees('আগে একটা মৌসুম খুলুন');
        $this->follow('/brick_seasons/create');
        $this->send('/brick_seasons', ['name' => '২০২৬-২৭', 'starts_on' => $this->bn('2026-11-01')]);
        $season = $this->at;
        $this->go(route('panel.brick_sardars.create'));
        $this->send('/brick_sardars', ['who' => 'কালাম সর্দার', 'works[]' => 'raw']);
        $this->follow('/brick_dadons/give');
        $this->send('/brick_dadons', ['amount' => '৫০০০']);
        $person = $this->at;
        $this->go(route('panel.brick_seasons.raw'));
        $this->send('/raw', ['qty' => '১০০০০', 'party_id' => '@কালাম']);
        $this->sees('মাঠে এখন ১০,০০০');
        $this->go(route('panel.brick_wages.index'));
        $this->sees('মজুরি ঠিক করা নেই', 'হার বসান');
        $this->follow('/rates/create');
        $this->send('/rates', ['basis' => 'piece', 'rate' => '৮০০', 'per_qty' => '১০০০', 'step' => 'raw', 'starts_on' => $this->bn('2026-11-01')]);
        $this->sees('মজুরির হার সংরক্ষণ হয়েছে');
        $this->go(route('panel.brick_wages.reckon'));
        $this->sees('৳৮,০০০');
        $this->send('/reckon');
        $run = $this->at;
        $this->follow('/settle');
        $this->send('/settle', ['off' => '৫০০০', 'pay' => '৩০০০', 'day' => $this->bn('2027-01-10')]);
        $settling = $this->at;
        $this->sees('দাদন বাকি ৳০.০০, পাওনা থাকল ৳০.০০');

        // 10,000 bricks were 1,000: first what was settled goes back, then the reckoning, then the entry.
        $this->go($season.'?tab=raws');
        $raw = DB::table('brick_raws')->value('id');
        $this->send('/raws/'.$raw.'/undo', ['reason' => 'আসলে ১০০০ ছিল'], '*');
        $this->sees('আগে মজুরির পাতা থেকে সেই হিসাব বাতিল করুন');
        $this->go($run);
        $this->sees('দেওয়া ও কাটা হয়েছে ৳৮,০০০');
        $this->send('/undo', ['reason' => 'আসলে ১০০০ ইট ছিল']);
        $this->sees('হিসাব বাতিল হয়েছে');
        $this->go($settling);
        $this->sees('পুরোটা ফেরত নিন');
        $this->send('/undo', ['reason' => 'আসলে ১০০০ ইট ছিল']);
        $this->sees('সব আগের মতো', 'বাকি ৳৫,০০০');
        $this->go($season.'?tab=raws');
        $this->send('/raws/'.$raw.'/undo', ['reason' => 'আসলে ১০০০ ছিল']);
        $this->sees('মাঠে আছে ০');
        $this->go($person);
        $this->sees('ফেরত নেওয়া হয়েছে');
        $this->assertSame([995000_00, 5000_00, 0, 0], [$this->net('1010'), $this->net('1120'), $this->net('2010'), $this->net('5140')]);
        $this->nothingBroken();
    }
}
