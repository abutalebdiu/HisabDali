<?php

namespace App\Modules\ClubPeople\Tests;

use App\Models\User;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Models\ClubGrant;
use App\Modules\ClubPeople\Database\Seeders\ClubDemoSeeder;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M51 The demo club can be made again and again. Added by hand (batch 31). */
class ClubDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_club_is_made_once(): void
    {
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(ClubDemoSeeder::class);
        $count = ClubGift::query()->withoutGlobalScopes()->count();
        $this->seed(ClubDemoSeeder::class);
        $this->assertNotNull(ClubDemoSeeder::business());
        $this->assertGreaterThan(15, $count);
        $this->assertSame([$count, 1, 2, 0], [ClubGift::query()->withoutGlobalScopes()->count(), ClubGrant::query()->withoutGlobalScopes()->count(), CommunityWork::query()->withoutGlobalScopes()->count(), ClubGift::query()->withoutGlobalScopes()->where('kind', 'foreign')->count()]);
    }
}
