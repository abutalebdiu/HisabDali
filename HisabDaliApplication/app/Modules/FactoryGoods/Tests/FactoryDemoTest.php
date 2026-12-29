<?php

namespace App\Modules\FactoryGoods\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\FactoryGoods\Database\Seeders\FactoryDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M70 The demo of a factory: twice the same, also after its tables were emptied, books that agree, the first page. Added by hand (batch 41). */
class FactoryDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_factory(): void
    {
        $owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([\Database\Seeders\UnitSeeder::class, \App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder::class, \App\Modules\Categories\Database\Seeders\ProductCategorySeeder::class, \App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder::class, \App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder::class]);
        $n = [];

        foreach ([1, 2] as $time) {
            $this->seed(FactoryDemoSeeder::class);
            $shop = FactoryDemoSeeder::business();
            $this->assertNotNull($shop);
            // Batch 42: one more production order for a buyer, and the two orders of buyers.
            $this->assertSame([8, 3, 5, 4, 2, 1], array_map(fn (string $t) => DB::table($t)->where('business_id', $shop->id)->count(), ['factory_goods', 'factory_boms', 'factory_orders', 'factory_runs', 'factory_buyer_orders', 'factory_buyer_makes']), "run $time");
            $this->assertSame(['done' => 2, 'going' => 1, 'planned' => 2], DB::table('factory_orders')->where('business_id', $shop->id)->groupBy('state')->orderBy('state')->selectRaw('state, count(*) as n')->pluck('n', 'state')->all());
            $this->assertSame(0, DB::table('parties')->where('business_id', $shop->id)->where('name', 'not like', '%নমুনা%')->count());
            $sums = DB::table('ledger_lines')->where('business_id', $shop->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
            $this->assertSame((string) $sums->d, (string) $sums->c);
            $this->assertSame(0, DB::table('stock_balances')->where('business_id', $shop->id)->where('qty_base', '<', 0)->count());
            $n[] = Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count();
        }

        $this->assertSame($n[0], $n[1]);

        // The first page of such a business: its buttons, and no first step is left.
        $home = $this->actingAs($owner)->withSession(['business_id' => $shop->id])->get(route('panel.home'))->assertOk();

        foreach (['panel.factory_orders.index', 'panel.factory_orders.pick', 'panel.purchases.create', 'panel.sales.create', 'panel.factory_goods.index'] as $route) {
            $home->assertSee(route($route));
        }

        DB::statement('truncate factory_run_wastes, factory_runs, factory_order_lines, factory_orders, factory_bom_lines, factory_boms, factory_goods cascade');
        $this->seed(FactoryDemoSeeder::class);
        $this->assertSame($n[0], Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count());
        $this->assertSame(0, DB::table('factory_goods')->count());
        // Without its tables' rows the first steps are there again, in both languages.
        $this->actingAs($owner)->withSession(['business_id' => $shop->id, 'locale' => 'en'])->get(route('panel.home'))->assertOk()->assertSee('Add your raw materials')->assertDontSee('panel.dashboard.first');
    }
}
