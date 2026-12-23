<?php

namespace App\Modules\TravelPackages\Tests;

use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\TravelPackages\Database\Seeders\TravelDemoSeeder;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\Travellers\Models\Traveller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M44 The demo agency can be made again and again. Added by hand (batch 27). */
class TravelDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_agency_is_made_once(): void
    {
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(TravelDemoSeeder::class);
        $this->seed(TravelDemoSeeder::class);
        $this->assertSame(2, TravelGroup::query()->withoutGlobalScopes()->where('state', 'active')->count());
        $this->assertSame(3, Traveller::query()->withoutGlobalScopes()->count());
        $this->assertNotNull(TravelDemoSeeder::business());
    }
}
