<?php

namespace App\Modules\BakeGoods\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\BakeDays\Support\DayFigures;
use App\Modules\BakeGoods\Database\Seeders\BakeryDemoSeeder;
use App\Modules\BakeGoods\Support\BakeBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M67 The demo of a bakery: twice the same, also after its tables were emptied, books that agree, the first page. Added by hand (batch 40). */
class BakeryDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_shop(): void
    {
        $owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([\Database\Seeders\UnitSeeder::class, \App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder::class, \App\Modules\Categories\Database\Seeders\ProductCategorySeeder::class, \App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder::class, \App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder::class]);
        $n = [];

        foreach ([1, 2] as $time) {
            $this->seed(BakeryDemoSeeder::class);
            $shop = BakeryDemoSeeder::business();
            $this->assertNotNull($shop);
            $this->assertSame([14, 6, 11, 1], [DB::table('bake_goods')->where('business_id', $shop->id)->count(), DB::table('bake_recipes')->where('business_id', $shop->id)->count(), DB::table('bake_batches')->where('business_id', $shop->id)->count(), DB::table('bake_day_lines')->where('business_id', $shop->id)->count()], "run $time");
            $this->assertSame(0, DB::table('parties')->where('business_id', $shop->id)->where('name', 'not like', '%নমুনা%')->count());
            $sums = DB::table('ledger_lines')->where('business_id', $shop->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
            $this->assertSame((string) $sums->d, (string) $sums->c);
            $this->assertSame(0, DB::table('stock_balances')->where('business_id', $shop->id)->where('qty_base', '<', 0)->count());
            $n[] = Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count();
        }

        $this->assertSame($n[0], $n[1]);
        $jilapi = BakeBook::made($shop)->first(fn ($g) => str_starts_with($g->item->name, 'জিলাপি'));
        $f = DayFigures::of($shop, [(string) $jilapi->item_id], '2000-01-01', now('Asia/Dhaka')->toDateString())[(string) $jilapi->item_id];
        $this->assertSame([20000, 1000], [$f['made'], $f['waste']]);

        // The first page of such a shop: its buttons and first steps.
        $this->actingAs($owner)->withSession(['business_id' => $shop->id])->get(route('panel.home'))->assertOk()->assertSee(route('panel.bake_batches.index'))->assertSee(route('panel.bake_days.index'));

        foreach (['bake_day_lines', 'bake_recipe_lines'] as $table) {
            DB::table($table)->delete();
        }
        DB::statement('truncate bake_batches, bake_recipes, bake_goods cascade');
        $this->seed(BakeryDemoSeeder::class);
        $this->assertSame($n[0], Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count());
        $this->assertSame(0, DB::table('bake_goods')->count());
    }
}
