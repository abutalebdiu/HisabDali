<?php

namespace App\Modules\PressStock\Tests;

use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\PressOutside\Models\PressOutsideBill;
use App\Modules\PressOutside\Models\PressOutsideWork;
use App\Modules\PressRates\Database\Seeders\PressDemoSeeder;
use App\Modules\PressStock\Models\PressUse;
use App\Modules\PressStock\Support\PaperStock;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M46.04, M46.05 The demo press has paper, ink and work outside, made once. Added by hand (batch 29). */
class PressStockDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_is_made_once(): void
    {
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(PressDemoSeeder::class);
        $this->seed(PressDemoSeeder::class);
        $count = fn (string $class) => $class::query()->withoutGlobalScopes()->count();
        $this->assertSame([1, 2, 1], [$count(PressUse::class), $count(PressOutsideWork::class), $count(PressOutsideBill::class)]);
        $rows = collect(PaperStock::rows(PressDemoSeeder::business()));
        $this->assertSame([1620000, 55000, 5800], $rows->sortByDesc('now')->pluck('now')->values()->all());
    }
}
