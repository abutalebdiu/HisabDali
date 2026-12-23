<?php

namespace App\Modules\PressRates\Tests;

use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressRates\Database\Seeders\PressDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M46 The demo press can be made again and again. Added by hand (batch 28). */
class PressDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_press_is_made_once(): void
    {
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(PressDemoSeeder::class);
        $this->seed(PressDemoSeeder::class);
        $this->assertSame(2, PressEstimate::query()->withoutGlobalScopes()->count());
        // Two more jobs since batch 29, with steps, proofs and a delivery (M46.03).
        $this->assertSame(['active', 'active', 'active', 'planned', 'ready'], PressJob::query()->withoutGlobalScopes()->orderBy('state')->pluck('state')->all());
        $this->assertNotNull(PressDemoSeeder::business());
    }
}
