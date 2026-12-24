<?php

namespace App\Modules\CoopMembers\Tests;

use App\Models\User;
use App\Modules\CoopMembers\Database\Seeders\CoopDemoSeeder;
use App\Modules\CoopMembers\Models\CoopMember;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M49 The demo association can be made again and again. Added by hand (batch 30). */
class CoopDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_association_is_made_once(): void
    {
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(CoopDemoSeeder::class);
        $this->seed(CoopDemoSeeder::class);
        $this->assertNotNull($business = CoopDemoSeeder::business());
        $this->assertSame([6, 28], [CoopMember::query()->withoutGlobalScopes()->count(), Shares::total($business)]);
    }
}
