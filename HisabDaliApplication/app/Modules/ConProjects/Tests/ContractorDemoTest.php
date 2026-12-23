<?php

namespace App\Modules\ConProjects\Tests;

use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\ConProjects\Database\Seeders\ContractorDemoSeeder;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M45 The demo contractor: two projects, and nothing twice. Added by hand (batch 28). */
class ContractorDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_can_run_twice(): void
    {
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(ContractorDemoSeeder::class);
        $count = fn (string $table) => DB::table($table)->count();
        $tables = ['businesses', 'con_projects', 'con_project_changes', 'con_progress', 'parties', 'operations', 'ledger_entries'];
        $before = array_map($count, $tables);
        $this->seed(ContractorDemoSeeder::class);
        $this->assertSame($before, array_map($count, $tables));
        $projects = ConProject::query()->withoutGlobalScope('business')->get();
        $this->assertSame([2, 4950000_00], [$projects->count(), $projects->firstWhere('name', ContractorDemoSeeder::SCHOOL)->contract_paisa]);
    }
}
