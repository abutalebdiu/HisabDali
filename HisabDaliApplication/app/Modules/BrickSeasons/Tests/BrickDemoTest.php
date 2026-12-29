<?php

namespace App\Modules\BrickSeasons\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickSeasons\Database\Seeders\BrickDemoSeeder;
use App\Modules\BrickSeasons\Support\Kiln;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\WorkWages\Support\People;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M72 The demo of a kiln: twice the same, also after its tables were emptied, books that agree, the first page. Added by hand (batch 42). */
class BrickDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_kiln(): void
    {
        $owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        $n = [];

        foreach ([1, 2] as $time) {
            $this->seed(BrickDemoSeeder::class);
            $kiln = BrickDemoSeeder::business();
            $this->assertNotNull($kiln);
            $this->assertFalse(People::hrOn($kiln));
            $this->assertSame([2, 3, 4], array_map(fn (string $t) => DB::table($t)->where('business_id', $kiln->id)->count(), ['brick_seasons', 'brick_lots', 'brick_outs']), "run $time");
            $this->assertSame(0, DB::table('parties')->where('business_id', $kiln->id)->where('name', 'not like', '%নমুনা%')->count());
            $sums = DB::table('ledger_lines')->where('business_id', $kiln->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
            $this->assertSame((string) $sums->d, (string) $sums->c);
            $n[] = Voucher::query()->withoutGlobalScope('business')->where('business_id', $kiln->id)->count();
        }

        $this->assertSame($n[0], $n[1]);
        // Batch 43 (M72.04): classes, one sorting, two trucks.
        $this->assertSame([4, 1, 2], array_map(fn (string $t) => DB::table($t)->where('business_id', $kiln->id)->count(), ['brick_goods', 'brick_sortings', 'brick_sales']));
        $now = Seasons::running($kiln);
        $bricks = Kiln::now($now);
        $this->assertSame([73500, 77500], [$bricks['kiln'], $bricks['good']]);
        $this->assertGreaterThan(0, $bricks['field']);
        $old = Seasons::before($now);
        $this->assertSame(['field' => 0, 'kiln' => 0], array_intersect_key(Kiln::now($old), ['field' => 1, 'kiln' => 1]));
        $this->assertGreaterThan(0, KilnCosts::season($kiln, $old)['ready']);

        // The first page of such a business: its buttons, the card, and no first step is left.
        $home = $this->actingAs($owner)->withSession(['business_id' => $kiln->id])->get(route('panel.home'))->assertOk()->assertSee(__('brick_seasons.card.kiln'));

        foreach (['panel.brick_seasons.raw', 'panel.brick_seasons.load', 'panel.brick_seasons.out', 'panel.brick_costs.create', 'panel.brick_goods.sort', 'panel.brick_sales.create'] as $route) {
            $home->assertSee(route($route));
        }

        foreach (['panel.brick_seasons.index', 'panel.brick_costs.index', 'panel.brick_costs.report', 'panel.brick_goods.index', 'panel.brick_goods.sortings', 'panel.brick_sales.index', 'panel.brick_sales.report', 'panel.licences.index'] as $route) {
            $this->get(route($route))->assertOk();
        }

        DB::statement('truncate brick_outs, brick_lots, brick_raws, brick_seasons cascade');
        $this->seed(BrickDemoSeeder::class);
        $this->assertSame($n[0], Voucher::query()->withoutGlobalScope('business')->where('business_id', $kiln->id)->count());
        $this->assertSame(0, DB::table('brick_seasons')->count());
        $this->actingAs($owner)->withSession(['business_id' => $kiln->id, 'locale' => 'en'])->get(route('panel.home'))->assertOk()->assertSee('Open a season')->assertDontSee('panel.dashboard.first')->assertDontSee('brick_seasons.');
    }
}
