<?php

namespace App\Modules\CommunityPeople\Tests;

use App\Models\User;
use App\Modules\Committees\Models\Committee;
use App\Modules\Committees\Models\CommitteePerson;
use App\Modules\CommunityPeople\Database\Seeders\MosqueDemoSeeder;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M48 The demo mosque can be made again and again. Added by hand (batch 29). */
class MosqueDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_mosque_is_made_once(): void
    {
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(MosqueDemoSeeder::class);
        $this->seed(MosqueDemoSeeder::class);
        $this->assertNotNull(MosqueDemoSeeder::business());
        $this->assertSame([10, 3, 13], [CommunityPerson::query()->withoutGlobalScopes()->count(), Committee::query()->withoutGlobalScopes()->count(), CommitteePerson::query()->withoutGlobalScopes()->count()]);
        $this->assertSame(1, CommunityPerson::query()->withoutGlobalScopes()->where('show_name', true)->count());
        // Batch 30: the funds hold together, and nothing is below zero but perhaps the general one.
        $money = \App\Modules\Funds\Support\Funds::moneys((string) MosqueDemoSeeder::business()->getKey());
        $this->assertSame([3, 1], [count($money), \App\Modules\MosqueCosts\Models\MosqueProject::query()->withoutGlobalScopes()->count()]);
        $this->assertGreaterThanOrEqual(0, min($money));
    }
}
