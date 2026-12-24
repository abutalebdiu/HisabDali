<?php

namespace App\Modules\CoopLoans\Tests;

use App\Models\User;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Support\LoanGate;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopMembers\Database\Seeders\CoopDemoSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M49.03 The demo rows are made once, and leave the gate shut. Added by hand (batch 30). */
class CoopLoanDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_loans_are_made_once_and_the_gate_is_shut_again(): void
    {
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        User::factory()->create(['mobile' => '+8801711000001']);
        // Without an admin there are no papers, and so no loans.
        $this->seed(CoopDemoSeeder::class);
        $this->assertSame(0, CoopLoan::query()->withoutGlobalScopes()->count());
        $this->signInAdmin();
        $this->seed(CoopDemoSeeder::class);
        $this->seed(CoopDemoSeeder::class);
        $business = CoopDemoSeeder::business();
        $this->assertFalse(LoanGate::open($business));
        $loans = CoopLoan::query()->withoutGlobalScopes()->orderBy('number')->get();
        $this->assertSame([CoopLoan::PAID, CoopLoan::REFUSED, CoopLoan::REQUESTED], $loans->pluck('status')->all());
        $this->assertSame(1260_00 - 420_00, MemberLoans::owed($loans[0]->party));
    }
}
