<?php

namespace App\Modules\FlatCosts\Tests;

use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FlatCosts\Models\FlatAsk;
use App\Modules\FlatNotices\Models\FlatMonthAccount;
use App\Modules\FlatNotices\Models\FlatNotice;
use App\Modules\Flats\Database\Seeders\BuildingDemoSeeder;
use App\Modules\Funds\Support\Funds;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** M50.03 to M50.05 The demo building has costs, a repair, notices and an account, on any day of a month and only once. Added by hand (batch 31). */
class FlatCostDemoTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string}> */
    public static function days(): array
    {
        return ['first day' => ['2026-12-01 10:00'], 'middle' => ['2026-12-23 11:00']];
    }

    #[DataProvider('days')]
    public function test_the_demo_is_made_once(string $now): void
    {
        Carbon::setTestNow(Carbon::parse($now, 'Asia/Dhaka')->utc());
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(BuildingDemoSeeder::class);
        $this->seed(BuildingDemoSeeder::class);
        $id = (string) BuildingDemoSeeder::business()->getKey();
        $this->assertSame([1, 2, 1], [FlatAsk::query()->withoutGlobalScopes()->count(), FlatNotice::query()->withoutGlobalScopes()->count(), FlatMonthAccount::query()->withoutGlobalScopes()->where('state', 'published')->count()]);
        $this->assertGreaterThanOrEqual(0, min(Funds::moneys($id)));
    }
}
