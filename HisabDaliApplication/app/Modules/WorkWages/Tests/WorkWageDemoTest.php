<?php

namespace App\Modules\WorkWages\Tests;

use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FactoryGoods\Database\Seeders\FactoryDemoSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M70.03 The demo factory gets wages only with HR; again and after the tables were emptied without a second copy. Added by hand (batch 42). */
class WorkWageDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_factory_has_wages_once_hr_is_on(): void
    {
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        $this->seed(FactoryDemoSeeder::class);
        $this->assertSame([0, 0], [DB::table('work_entries')->count(), DB::table('employees')->count()]);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => FactoryDemoSeeder::business()->id, 'module' => 'M79'], ['enabled' => true]);

        foreach ([1, 2, 3] as $time) {
            // As after a rollback of these tables: the vouchers and the people are still there.
            $time === 3 && DB::statement('truncate work_wage_payments, work_wage_lines, work_entries, work_wage_runs, work_wage_rates cascade');
            $this->seed(FactoryDemoSeeder::class);
            $this->assertSame([2, 1, 1, 3], [DB::table('work_wage_rates')->count(), DB::table('work_wage_runs')->count(), DB::table('work_wage_payments')->count(), DB::table('employees')->count()], "run $time");
            $this->assertGreaterThan(2, DB::table('work_entries')->count());
        }
    }
}
