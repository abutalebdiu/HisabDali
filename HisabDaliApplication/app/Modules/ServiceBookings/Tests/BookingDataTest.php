<?php

namespace App\Modules\ServiceBookings\Tests;

use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ServiceBookings\Database\Seeders\ServiceBookingDemoSeeder;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Database\Seeders\ServiceCatalogSeeder;
use App\Modules\ServiceProviders\Database\Seeders\ServiceProviderDemoSeeder;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M81.04 What is kept of a booking, for whom and how long; and the tables on a database with rows. Added by hand (batch 22). */
class BookingDataTest extends TestCase
{
    use BookingTestSetup, RefreshDatabase;

    public function test_it_goes_with_the_account_and_the_provider_hears_of_it(): void
    {
        $this->asBuyer()->send(['photos' => [$this->picture()]])->assertSessionHasNoErrors();
        $b = ServiceBooking::query()->sole();
        Bookings::confirm((string) $this->cool->business_id, $b->number, $this->cool->business->owner);
        $request = AccountDeletion::request($this->buyer, 'web', null);
        $request->forceFill(['effective_at' => now()->subMinute()])->save();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $b->refresh();
        $this->assertSame([ServiceBooking::CANCELLED, 'account', '', '', null, 'মুছে ফেলা ব্যবহারকারী'], [$b->state, $b->close_reason, $b->buyer_mobile, $b->address, $b->problem, $b->buyer_name]);
        $this->assertSame([0, []], [$b->photos()->count(), BookingPhotos::disk()->allFiles('platform/service_bookings')]);
        $this->assertSame(2, $this->heard($this->cool->business->owner, 'service.for_provider'));
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk();
    }

    public function test_a_provider_who_deletes_the_account_leaves_no_buyer_waiting(): void
    {
        $b = $this->booking();
        Bookings::confirm((string) $this->cool->business_id, $b->number, $owner = $this->cool->business->owner);
        $request = AccountDeletion::request($owner, 'web', null);
        $request->forceFill(['effective_at' => now()->subMinute()])->save();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame(1, Bookings::run()['gone']);
        $this->assertSame([ServiceBooking::PICK, 1], [$b->refresh()->state, DB::table('notifications')->where('user_id', $this->buyer->getKey())->where('channel', 'in_app')->where('title', 'অন্য কাউকে বাছুন')->count()]);
    }

    public function test_the_copy_of_the_data_holds_the_own_part_only(): void
    {
        $b = $this->booking();
        $sets = collect(ExportSets::personal($this->buyer))->keyBy('key');
        $this->assertSame(['SB-261227-0001', '+8801755667788'], [$sets['service_bookings']['query']->sole()->number, $sets['service_bookings']['query']->sole()->buyer_mobile]);
        $this->assertSame(1, $sets['service_booking_asks']['query']->count());
        $this->assertSame(0, collect(ExportSets::personal($this->cool->business->owner))->keyBy('key')['service_bookings']['query']->count());
        $set = collect(ExportSets::business($this->cool->business)['sets'])->firstWhere('key', 'service_booking_asks');
        $row = json_encode($set['query']->sole(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString($b->number, $row);
        foreach (['1755667788', 'করিম', 'কলেজ রোড', 'ঠান্ডা হয় না'] as $private) {
            $this->assertStringNotContainsString($private, $row);
        }
        $this->assertSame([], array_diff($set['columns'], array_keys((array) $set['query']->sole())));
    }

    public function test_pictures_go_some_months_after_the_day(): void
    {
        $this->asBuyer()->send(['photos' => [$this->picture()]])->assertSessionHasNoErrors();
        $this->travelTo('2027-06-28 03:00:00');
        $this->assertSame(0, BookingPhotos::purge());
        $this->travelTo('2027-06-29 03:00:00');
        $this->assertSame(1, BookingPhotos::purge());
        $this->assertSame([0, []], [DB::table('service_booking_photos')->count(), BookingPhotos::disk()->allFiles('platform/service_bookings')]);
    }

    public function test_the_demo_makes_one_in_each_state_and_only_once(): void
    {
        foreach ([ServiceCatalogSeeder::class, ServiceProviderDemoSeeder::class, ServiceBookingDemoSeeder::class] as $seeder) {
            $this->seed($seeder);
        }
        // The page of the first demo provider is let in by the demo admin, who is not here.
        Provider::query()->where('state', Provider::WAITING)->get()->each(fn (Provider $p) => $this->passChecks($p)->forceFill(['state' => Provider::ACTIVE])->save());
        $this->seed(ServiceBookingDemoSeeder::class);
        $this->seed(ServiceBookingDemoSeeder::class);
        // Batch 23: and the jobs of a second buyer that went on.
        $this->assertSame(['cancelled' => 1, 'confirmed' => 3, 'done' => 2, 'lapsed' => 1, 'on_the_way' => 1, 'pick' => 1, 'requested' => 1, 'started' => 1], ServiceBooking::query()->pluck('state')->countBy()->sortKeys()->all());
        $this->assertSame([2, 2, 1, 1], [DB::table('service_bills')->count(), DB::table('service_quotes')->count(), DB::table('complaints')->where('state', 'open')->count(), DB::table('service_moves')->where('state', 'waiting')->count()]);
        $this->assertSame(['paid', 'part'], DB::table('service_bills')->orderBy('issued_at')->pluck('state')->all());
    }

    public function test_the_tables_go_and_come_back_with_rows_in_place(): void
    {
        $this->booking();
        $path = 'app/Modules/ServiceBookings/Database/Migrations';
        $migration = require base_path($path.'/2026_12_27_105000_create_service_booking_tables.php');
        // Batch 23 built on these tables: its migrations go first and come back after them.
        // Batch 24 did too: ratings and marks (M81.12), warranty and goods (M81.13).
        $newer = collect([...glob(base_path('app/Modules/*/Database/Migrations/2026_12_28_1*.php')), ...glob(base_path('app/Modules/Service*/Database/Migrations/2026_12_29_1*.php')), /* batch 48: yearly contracts, members, offices (M81.16) */ ...glob(base_path('app/Modules/Service*/Database/Migrations/2027_01_22_1*.php'))])->sortBy(fn (string $f) => basename($f))->map(fn (string $f) => require $f)->values();
        $newer->reverse()->each(fn ($m) => $m->down());
        $migration->down();
        $migration->up();
        $newer->each(fn ($m) => $m->up());
        $this->assertSame(0, ServiceBooking::query()->count());
        $this->booking();
        $this->assertSame(1, ServiceBooking::query()->count());
        $this->assertStringContainsString('service-bookings', (function () {
            Artisan::call('schedule:list');

            return Artisan::output();
        })());
    }
}
