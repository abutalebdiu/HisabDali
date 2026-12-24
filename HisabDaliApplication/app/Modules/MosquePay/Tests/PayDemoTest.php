<?php

namespace App\Modules\MosquePay\Tests;

use App\Models\User;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\CommunityPeople\Database\Seeders\MosqueDemoSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\MosqueAssets\Models\MosqueAsset;
use App\Modules\MosqueAssets\Support\AssetsBook;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Models\MosqueWage;
use App\Modules\MosquePay\Support\MosquePay;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M48.03, M48.07 The demo mosque has its people, months, assets and rent once, also when seeded twice; no money account is below zero. Added by hand (batch 30). */
class PayDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_is_made_once(): void
    {
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, AssetTypeSeeder::class, UnitSeeder::class]);
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(MosqueDemoSeeder::class);
        $this->seed(MosqueDemoSeeder::class);
        $mosque = MosqueDemoSeeder::business();
        $this->assertSame([3, 6, 6], [MosqueStaff::query()->withoutGlobalScopes()->count(), MosqueWage::query()->withoutGlobalScopes()->count(), MosqueAsset::query()->withoutGlobalScopes()->count()]);
        $this->assertSame(9000_00, MosquePay::owed($mosque));
        $this->assertSame(4000_00, array_sum(AssetsBook::income($mosque, '2000-01-01', '2100-01-01')));
        $lowest = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.is_payment_account', true)->groupBy('a.id')->selectRaw('sum(l.debit - l.credit) as n')->pluck('n')->min();
        $this->assertGreaterThanOrEqual(0, (int) $lowest);
    }
}
