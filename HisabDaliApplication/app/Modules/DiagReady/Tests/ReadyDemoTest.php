<?php

namespace App\Modules\DiagReady\Tests;

use App\Models\User;
use App\Modules\DiagBills\Database\Seeders\DiagDemoSeeder;
use App\Modules\DiagPatients\Tests\CentreSetup;
use App\Modules\DiagReady\Support\Ready;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M77.05 The demo has papers in every state, no patient and no SMS. Added by hand (batch 45). */
class ReadyDemoTest extends TestCase
{
    use CentreSetup;
    use RefreshDatabase;

    public function test_the_demo_has_papers_in_every_state(): void
    {
        $this->setUpCentre();
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(DiagDemoSeeder::class);
        $this->seed(DiagDemoSeeder::class);
        $demo = DiagDemoSeeder::business();
        $counts = Ready::counts($demo);
        $this->assertSame([6, 2], [$counts['waiting'], $counts['ready']]);
        $this->assertGreaterThan(0, Ready::handed($demo)->count());
        $this->assertSame([0, 0], [DB::table('chamber_patients')->count(), DB::table('diag_messages')->count()]);
    }
}
