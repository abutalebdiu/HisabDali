<?php

namespace App\Modules\ServicePlans\Tests;

use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ServiceBookings\Database\Seeders\ServiceBookingDemoSeeder;
use App\Modules\ServiceCatalog\Database\Seeders\ServiceCatalogSeeder;
use App\Modules\ServicePlans\Database\Seeders\ServicePlanDemoSeeder;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServiceProviders\Database\Seeders\ServiceProviderDemoSeeder;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M81.16 The demo, the exports and the tables of yearly contracts. Added by hand (batch 48). */
class ContractDataTest extends TestCase
{
    use ContractTestSetup;
    use RefreshDatabase;

    public function test_the_demo_is_made_once(): void
    {
        foreach ([ServiceCatalogSeeder::class, ServiceProviderDemoSeeder::class, ServiceBookingDemoSeeder::class] as $seeder) {
            $this->seed($seeder);
        }
        Provider::query()->where('state', Provider::WAITING)->get()->each(fn (Provider $p) => $this->passChecks($p)->forceFill(['state' => Provider::ACTIVE])->save());
        $this->seed(ServiceBookingDemoSeeder::class);
        $this->seed(ServicePlanDemoSeeder::class);
        $this->seed(ServicePlanDemoSeeder::class);
        $this->assertSame(['active' => 1, 'asked' => 1], ServiceContract::query()->pluck('state')->countBy()->sortKeys()->all());
        $this->assertSame(240000, ServiceContract::query()->where('state', 'active')->sole()->owed());
    }

    public function test_exports_hold_only_what_is_ones_own(): void
    {
        $c = $this->running(null, ['words' => 'কুকুর আছে']);
        $sets = collect(ExportSets::business($this->shop())['sets']);
        $rows = json_encode($sets->filter(fn ($s) => str_starts_with($s['key'], 'service_contract') || $s['key'] === 'service_plans')->map(fn ($s) => $s['query']->get()->map(fn ($r) => array_intersect_key((array) $r, array_flip($s['columns']))))->all(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString($c->number, $rows);
        foreach (['করিম', 'কলেজ রোড', 'কুকুর', '1755667788'] as $private) {
            $this->assertStringNotContainsString($private, $rows);
        }
        $mine = collect(ExportSets::personal($this->buyer))->keyBy('key');
        $this->assertSame([1, 1, 4, 0], array_map(fn ($k) => $mine[$k]['query']->get()->count(), ['service_contracts', 'service_contract_units', 'service_contract_visits', 'service_contract_payments']));
    }

    public function test_a_deleted_account_goes_out_of_its_contracts(): void
    {
        $c = $this->running(null, ['words' => 'কুকুর আছে']);
        $booking = $this->visitOf($c);
        $this->nobody();
        $request = AccountDeletion::request($this->buyer, 'web', null);
        $this->travelTo($request->refresh()->scheduled_at ?? now()->addDays(31));
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $c->refresh();
        $this->assertSame([ServiceContract::CANCELLED, 'buyer', '', null, 'cancelled'], [$c->state, $c->closed_by, $c->address, $c->words, $booking->refresh()->state]);
        $this->assertStringNotContainsString('করিম', $c->buyer_name);
        $this->assertSame(0, $c->owed());
    }

    public function test_the_tables_go_and_come_back_with_rows_in_place(): void
    {
        $this->visitOf($this->running());
        $migration = require base_path('app/Modules/ServicePlans/Database/Migrations/2027_01_22_103000_create_service_plans_and_contracts_tables.php');
        $offices = require base_path('app/Modules/ServiceOffices/Database/Migrations/2027_01_22_105000_create_service_office_tables.php');
        $offices->down();
        $migration->down();
        $this->assertFalse(Schema::hasTable('service_contracts') || Schema::hasColumn('service_bookings', 'service_contract_id'));
        $migration->up();
        $offices->up();
        $this->assertSame(0, DB::table('service_contracts')->count());
    }
}
