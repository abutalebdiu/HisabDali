<?php

namespace App\Modules\FurnitureGoods\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FurnitureGoods\Database\Seeders\FurnitureDemoSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M71 The demo of a furniture workshop: twice the same, also after its tables were emptied, books that agree, the first page. Added by hand (batch 42). */
class FurnitureDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_workshop(): void
    {
        $owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        $n = [];

        foreach ([1, 2] as $time) {
            $this->seed(FurnitureDemoSeeder::class);
            $shop = FurnitureDemoSeeder::business();
            $this->assertNotNull($shop);
            $of = fn (string $t) => DB::table($t)->where('business_id', $shop->id);
            $this->assertSame([9, 1, 1, 2], [$of('furniture_goods')->count(), $of('furniture_tallies')->count(), $of('furniture_makes')->where('kind', 'saw')->count(), $of('furniture_makes')->where('kind', 'show')->count()], "run $time");
            $this->assertGreaterThan(0, $of('furniture_orders')->count());
            $this->assertGreaterThan(0, $of('work_entries')->count());
            $this->assertSame(0, $of('parties')->where('name', 'not like', '%নমুনা%')->count());
            $sums = $of('ledger_lines')->selectRaw('sum(debit) as d, sum(credit) as c')->first();
            $this->assertSame((string) $sums->d, (string) $sums->c);
            $this->assertSame(0, $of('stock_balances')->where('qty_base', '<', 0)->count());
            $n[] = Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count();
        }

        $this->assertSame($n[0], $n[1]);

        // The first page of such a business: its buttons, and no first step is left.
        $home = $this->actingAs($owner)->withSession(['business_id' => $shop->id])->get(route('panel.home'))->assertOk();

        foreach (['panel.furniture_orders.index', 'panel.furniture_orders.create', 'panel.furniture_goods.measure', 'panel.furniture_goods.showroom', 'panel.sale_plans.index'] as $name) {
            $home->assertSee(route($name));
        }

        $home->assertSee(route('panel.furniture_makes.create', ['kind' => 'use']))->assertDontSee('panel.dashboard.first');

        // Rolled back and migrated again: its goods are there, so nothing is made twice.
        DB::table('furniture_goods')->where('business_id', $shop->id)->delete();
        $this->seed(FurnitureDemoSeeder::class);
        $this->assertSame($n[0], Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count());
    }
}
