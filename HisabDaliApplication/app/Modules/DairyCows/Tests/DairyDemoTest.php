<?php

namespace App\Modules\DairyCows\Tests;

use App\Models\Business;
use App\Modules\DairyCows\Database\Seeders\DairyDemoSeeder;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyMilk\Support\MilkFigures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M58 The demo farm stands once, the first page of a dairy farm, and the data of the farm in the export. Added by hand (batch 35). */
class DairyDemoTest extends TestCase
{
    use DairySetup;
    use RefreshDatabase;

    public function test_the_demo_farm_stands_once(): void
    {
        $this->seed(DairyDemoSeeder::class);
        $this->assertNull(DairyDemoSeeder::business());
        $this->user->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(DairyDemoSeeder::class);
        $farm = DairyDemoSeeder::business();
        $this->assertInstanceOf(Business::class, $farm);
        $groups = fn () => Cows::all($farm)->countBy(fn ($u) => Cows::group($u))->sortKeys()->all();
        $this->assertSame(['calf' => 2, 'dry' => 1, 'heifer' => 1, 'milking' => 2], $groups());
        $sum = fn () => count(MilkFigures::days($farm, null, '2026-12-02', '2026-12-21'), COUNT_RECURSIVE);
        $before = $sum();
        $this->seed(DairyDemoSeeder::class);
        $this->assertSame([['calf' => 2, 'dry' => 1, 'heifer' => 1, 'milking' => 2], $before], [$groups(), $sum()]);
    }

    /** One name for a cow on every page: the tag in her ear; and the common page of sales leads back to the farm. */
    public function test_a_cow_goes_by_her_tag_and_the_page_of_sales_has_the_tabs_of_the_farm(): void
    {
        $this->assertSame('লালী · N-07', $this->dairyCow('লালী', ['tag' => 'N-07'])->label());
        $this->assertStringContainsString('AN-', $this->dairyCow('কালী')->label());
        $this->clean($this->get(route('panel.dairy_health.index')))->assertSee('লালী · N-07');
        $this->clean($this->get(route('panel.livestock_books.trades.index')))->assertSee(__('dairy_cows.nav.label'))->assertDontSee('href="'.route('panel.livestock.index').'"', false);
    }

    public function test_the_first_page_of_a_dairy_farm(): void
    {
        $this->clean($this->get(route('panel.home')))->assertSee('প্রথম গাভী যোগ করুন')->assertSee(route('panel.dairy_milk.index'), false);
        $cow = $this->dairyCow();
        $this->milk($cow, '2026-12-21', 'morning', 6);
        $this->milk($cow, '2026-12-22', 'morning', 5.5);
        $this->clean($this->get(route('panel.home')))->assertSee('আজকের দুধ')->assertSee('৫.৫ লিটার')->assertSee(__('dairy_milk.card.open'));
        $this->language('en');
        $this->clean($this->get(route('panel.home')))->assertSee('5.5 litres');
    }

    /** The migrations of batch 36 taken back and made again: the bill of the sweet shop is still in the books. */
    public function test_new_tables_of_milk_customers_do_not_bill_the_same_milk_twice(): void
    {
        $this->user->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(DairyDemoSeeder::class);
        $farm = DairyDemoSeeder::business();
        $state = fn () => array_map(fn (string $table) => DB::table($table)->where('business_id', $farm->id)->count(), ['vouchers', 'livestock_trades', 'parties', 'milk_customers']);
        $before = $state();
        $this->assertSame([1, 5], [DB::table('milk_bills')->where('business_id', $farm->id)->count(), $before[3]]);
        $billed = (string) DB::table('milk_bills')->where('business_id', $farm->id)->value('to_on');

        DB::table('milk_deliveries')->delete();

        foreach (['livestock_milk_kept', 'milk_bills', 'milk_round_days', 'milk_pauses', 'milk_prices', 'milk_customers'] as $table) {
            DB::table($table)->delete();
        }

        $this->seed(DairyDemoSeeder::class);
        $this->assertSame($before, $state());
        // What was billed is not given a second time.
        $this->assertGreaterThan(substr($billed, 0, 10), substr((string) DB::table('milk_deliveries')->where('business_id', $farm->id)->min('day'), 0, 10));
    }
}
