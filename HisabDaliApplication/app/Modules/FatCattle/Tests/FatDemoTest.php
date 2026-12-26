<?php

namespace App\Modules\FatCattle\Tests;

use App\Models\Business;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\FatCattle\Database\Seeders\FatDemoSeeder;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\FatWeights\Support\WeighNews;
use App\Modules\FatWeights\Support\Weights;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M59 The demo farm stands once, the first page of a fattening farm, the notice after a month, the data in the export. Added by hand (batch 36). */
class FatDemoTest extends TestCase
{
    use FatSetup;
    use RefreshDatabase;

    public function test_the_demo_farm_stands_once(): void
    {
        $this->seed(FatDemoSeeder::class);
        $this->assertNull(FatDemoSeeder::business());
        $this->user->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(FatDemoSeeder::class);
        $farm = FatDemoSeeder::business();
        $this->assertInstanceOf(Business::class, $farm);
        $state = fn () => [FatCattle::ofLot($farm, (string) array_key_first(FatCattle::lots($farm)))->count(), DB::table('livestock_records')->where('business_id', $farm->id)->count(), DB::table('vouchers')->where('business_id', $farm->id)->count()];
        $before = $state();
        $this->assertSame(5, $before[0]);
        $all = FatCattle::ofLot($farm, (string) array_key_first(FatCattle::lots($farm)));
        $figures = Weights::many($farm, $all->map(fn (LivestockUnit $u) => (string) $u->id)->all());
        $this->assertCount(5, array_filter($figures, fn (array $w) => $w['gain'] > 0));
        $this->seed(FatDemoSeeder::class);
        $this->assertSame($before, $state());
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $farm->id)->selectRaw('sum(debit) - sum(credit) as net')->value('net'));
    }

    public function test_the_first_page_of_a_fattening_farm(): void
    {
        $this->clean($this->get(route('panel.home')))->assertSee('হাট থেকে কেনা পশু লিখুন')->assertSee(route('panel.fat_weights.index'), false);
        $this->haat([50000]);
        $this->language('en');
        $this->clean($this->get(route('panel.home')))->assertSee('I bought animals');
    }

    public function test_one_notice_when_a_month_has_passed_since_the_last_weighing(): void
    {
        $told = fn () => DB::table('notifications')->where(['type' => 'fat.weigh', 'channel' => 'in_app'])->where('business_id', $this->business->id)->count();
        WeighNews::run();
        $this->assertSame(0, $told());
        $u = $this->bull('রাজা', ['got_on' => '2026-10-01', 'kg' => 200, 'how' => 'scale']);
        $this->weigh($u, 210, '2026-11-23');
        $this->assertSame('2026-11-23', WeighNews::last($this->business));
        WeighNews::run();
        $this->assertSame(0, $told());
        $this->clockAt('2026-12-23 08:20');
        WeighNews::run();
        WeighNews::run();
        $this->clockAt('2027-01-05 08:20');
        WeighNews::run();
        $this->assertSame(1, $told());
        // Weighed again, a month later once more; switched off, never.
        $this->weigh($u, 220, '2027-01-05');
        FatSettings::save($this->business, ['weigh_notice' => 0]);
        $this->clockAt('2027-02-10 08:20');
        WeighNews::run();
        $this->assertSame(1, $told());
        FatSettings::save($this->business, ['weigh_notice' => 1]);
        WeighNews::run();
        $this->assertSame(2, $told());
    }

    public function test_the_tables_are_in_the_export_of_the_business(): void
    {
        $this->haat([50000]);
        $keys = collect(ExportSets::business($this->business)['sets'])->pluck('key')->all();
        $this->assertSame([], array_diff(['fat_lots', 'fat_buys', 'fat_animals', 'livestock_trades'], $keys));
    }

    /** The migrations of batch 36 taken back and made again: the animals and their money are still there. */
    public function test_new_tables_do_not_sell_an_animal_of_the_demo_twice(): void
    {
        $this->user->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(FatDemoSeeder::class);
        $farm = FatDemoSeeder::business();
        $state = fn () => array_map(fn (string $table) => DB::table($table)->where('business_id', $farm->id)->count(), ['vouchers', 'livestock_trades', 'livestock_records', 'dairy_feedings', 'parties', 'assets']);
        $before = $state();

        foreach (['buyer_advance_moves', 'buyer_advances', 'fat_sales', 'fat_animals', 'fat_buys', 'fat_lots'] as $table) {
            DB::table($table)->delete();
        }

        $this->seed(FatDemoSeeder::class);
        $this->assertSame($before, $state());
    }
}
