<?php

namespace App\Modules\ServiceWarranty\Tests;

use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Database\Seeders\ServiceBookingDemoSeeder;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Database\Seeders\ServiceCatalogSeeder;
use App\Modules\ServiceProviders\Database\Seeders\ServiceProviderDemoSeeder;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceWarranty\Database\Seeders\ServiceWarrantyDemoSeeder;
use App\Modules\ServiceWarranty\Models\GoodsLine;
use App\Modules\ServiceWarranty\Models\ServiceCompensation;
use App\Modules\ServiceWarranty\Models\WarrantyClaim;
use App\Modules\ServiceWarranty\Models\WarrantyPhoto;
use App\Modules\ServiceWarranty\Support\Claims;
use App\Modules\ServiceWarranty\Support\Compensations;
use App\Modules\ServiceWarranty\Support\Goods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M81.13 What is kept, for whom and how long; the account is deleted; the tables with rows in place. Added by hand (batch 24). */
class WarrantyDataTest extends TestCase
{
    use RefreshDatabase, WarrantyTestSetup;

    private function all(): ServiceBooking
    {
        $this->rules(['comp_on' => 1, 'comp_percent' => 50, 'comp_max_paisa' => 100000]);
        $ahead = $this->job();
        $list = Goods::add($this->buyer, $ahead->number, [['name' => 'ফ্রিজ', 'quantity' => 1, 'note' => 'করিমের মায়ের', 'value_paisa' => 100]], $this->picture());
        Goods::agree($this->buyer, $ahead->number, $list->version);
        $done = $this->job('done', ['day' => '2026-12-28', 'slot' => '14-16']);
        $this->claim($done, 'করিমের বাসায় পানি পড়ছে', [$this->picture()]);
        Compensations::decide(Complaints::openForService($done, 'damage', 'দেয়াল ভেঙেছে', [], (string) $this->buyer->id), 1000, 'প্রমাণ আছে', $this->cold->business->owner);

        return $done;
    }

    protected function job(string $to = 'confirmed', array $over = []): ServiceBooking
    {
        $b = $this->booking($over);
        Bookings::confirm((string) $this->cool->business_id, $b->number, $this->cool->business->owner);

        if ($to === 'done') {
            $b->refresh()->forceFill(['state' => 'done', 'done_at' => now(), 'result' => 'work'])->save();
            DB::table('service_booking_asks')->where('service_booking_id', $b->id)->update(['result' => 'done']);
            Bills::make($b);
        }

        return $b->refresh();
    }

    public function test_the_copies_hold_the_own_rows_and_the_columns_exist(): void
    {
        $this->all();

        foreach (['service_warranty_claims' => 'words', 'service_goods' => 'name', 'service_compensations' => 'reason'] as $key => $word) {
            $mine = collect(ExportSets::personal($this->buyer))->keyBy('key')[$key];
            $theirs = collect(ExportSets::business($this->cool->business)['sets'])->keyBy('key')[$key];
            $other = collect(ExportSets::business($this->cold->business)['sets'])->keyBy('key')[$key];

            foreach ([$mine, $theirs] as $set) {
                $row = (array) $set['query']->sole();
                $this->assertSame([], array_diff($set['columns'], array_keys($row)));
                $this->assertNotEmpty($row[$word]);
                $this->assertStringNotContainsString('1755667788', json_encode($row));
            }

            $this->assertSame(0, $other['query']->count());
        }
    }

    public function test_the_account_goes_and_with_it_words_and_pictures(): void
    {
        $this->all();
        $paths = [WarrantyPhoto::query()->value('file_path'), GoodsLine::query()->value('photo_path')];
        $request = AccountDeletion::request($this->buyer, 'web', null);
        $request->forceFill(['effective_at' => now()->subMinute()])->save();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $claim = WarrantyClaim::query()->sole();
        $line = GoodsLine::query()->sole();
        $this->assertSame([WarrantyClaim::TAKEN_BACK, '', null, 0], [$claim->state, $claim->words, $claim->user_id, WarrantyPhoto::query()->count()]);
        $this->assertSame(['ফ্রিজ', null, null, null], [$line->name, $line->note, $line->value_paisa, $line->photo_path]);
        $this->assertNull(ServiceCompensation::query()->sole()->user_id);
        array_map(fn ($p) => $this->assertFalse(BookingPhotos::disk()->exists($p)), $paths);
        $this->assertSame(0, Claims::run()['late']);
    }

    public function test_the_demo_can_be_seeded_twice(): void
    {
        $this->seed(ServiceCatalogSeeder::class);
        $this->seed(ServiceProviderDemoSeeder::class);
        // As in BookingDataTest: the demo admin who lets the first provider in is not here.
        Provider::query()->where('state', Provider::WAITING)->get()->each(fn (Provider $p) => $this->passChecks($p)->forceFill(['state' => Provider::ACTIVE])->save());

        foreach ([ServiceBookingDemoSeeder::class, ServiceWarrantyDemoSeeder::class, ServiceWarrantyDemoSeeder::class] as $seeder) {
            $this->seed($seeder);
        }

        $this->assertSame([WarrantyClaim::VISIT, 1, 3], [WarrantyClaim::query()->sole()->state, ServiceBooking::query()->whereNotNull('parent_id')->count(), GoodsLine::query()->count()]);
        $this->assertTrue((bool) DB::table('service_categories')->where('slug', 'shifting')->value('goods_list'));
        $this->assertFalse((bool) DB::table('service_categories')->where('slug', 'ac')->value('goods_list'));
    }

    public function test_pictures_go_after_some_months(): void
    {
        $this->all();
        $this->assertSame(0, Goods::purge());
        $this->at('2027-07-10 04:00');
        $this->assertSame(2, Goods::purge());
        $this->assertSame([0, 1, 0], [WarrantyPhoto::query()->count(), GoodsLine::query()->count(), GoodsLine::query()->whereNotNull('photo_path')->count()]);
    }

    public function test_the_tables_go_and_come_back_with_rows_in_place(): void
    {
        $done = $this->all();
        $visit = $this->accept(WarrantyClaim::query()->sole());
        $m = require base_path('app/Modules/ServiceWarranty/Database/Migrations/2026_12_29_110000_create_service_warranty_tables.php');
        $m->down();
        $this->assertFalse(Schema::hasTable('service_warranty_claims') || Schema::hasColumn('service_bookings', 'parent_id'));
        $m->up();
        $this->assertSame([3, 0], [ServiceBooking::query()->count(), WarrantyClaim::query()->count()]);
        $this->assertNull($visit->refresh()->parent_id);
        $this->assertSame('done', $done->refresh()->state);
    }
}
