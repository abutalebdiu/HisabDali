<?php

namespace App\Modules\Stock\Tests;

use App\Models\Business;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\CoreReports\Support\StockReport;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Harvests\Support\HarvestService;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Support\LotException;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Models\CostAdjustment;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\CameBack;
use App\Modules\Stock\Support\Costing;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M13.07 Goods that come back after their cost was put right: a completed crop cycle, and sales below nothing. Written by hand (batch 46). */
class CameBackTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private string $user;

    private StockLocation $home;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, CropSeeder::class, EntityTypeSeeder::class]);
        $owner = $this->signInOwner('farm');
        $this->business = $owner['business'];
        $this->business->forceFill(['settings' => ['allow_negative_stock' => true] + (array) $this->business->settings])->save();
        $this->user = (string) $owner['user']->id;
        BusinessBooks::setUp($this->business);
        $this->home = Stores::ensureDefault($this->business);
    }

    // ------------------------------------------------------------------ a crop whose cycle was completed

    public function test_a_crop_sold_before_the_cycle_ended_comes_back_at_what_it_is_worth_now(): void
    {
        [$cycle, $item] = $this->crop();
        $sale = $this->sell($item, '200');
        $this->complete($cycle);
        // ৳5,000 more for 500 kg; 300 kg of them were there.
        $this->assertBooks($item, 300, 600000, ['5010' => 200000, '5900' => -800000]);

        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 500, 1000000, ['5010' => 0, '5900' => -1000000, '5910' => 0]);

        // Opened again: only the first estimate is left, and completing once more gives the whole cost.
        $this->reopen($cycle);
        $this->assertBooks($item, 500, 500000, ['5010' => 0, '5900' => -500000]);
        $this->complete($cycle);
        $this->assertBooks($item, 500, 1000000, ['5010' => 0, '5900' => -1000000]);
    }

    public function test_the_same_when_the_estimate_was_too_high(): void
    {
        [$cycle, $item] = $this->crop();
        $sale = $this->sell($item, '200');
        $this->spend($cycle, -800000); // ৳8,000 of the cost was taken back: C 2,000, estimate 5,000
        $this->complete($cycle);
        $this->assertBooks($item, 300, 300000 - 180000, ['5900' => -500000 + 180000]);

        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 500, 200000, ['5010' => 0, '5900' => -200000]);
    }

    public function test_part_returns_take_their_share_and_a_return_taken_back_gives_it_up(): void
    {
        [$cycle, $item] = $this->crop(cost: 1000001);
        $sale = $this->sell($item, '200');
        $this->complete($cycle);
        $all = Costing::reconcile($this->business);
        $this->assertSame([], $all);
        $before = $this->worth($item);

        $first = $this->giveBack($sale, '70');
        $this->assertSame([370000, $before + 70000 + 70000], [$this->onHand($item), $this->worth($item)]);
        $second = $this->giveBack($sale, '130');
        $this->assertBooks($item, 500, 1000001, ['5010' => 0, '5900' => -1000001]);

        SalesService::reverseReturn($second, 'ফেরতটি ভুলে লেখা হয়েছিল');
        SalesService::reverseReturn($first, 'ফেরতটি ভুলে লেখা হয়েছিল');
        $this->assertSame([300000, $before], [$this->onHand($item), $this->worth($item)]);
        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 500, 1000001, ['5010' => 0, '5900' => -1000001, '4900' => 0]);
    }

    public function test_papers_of_the_stock_undone_after_the_end_of_the_cycle(): void
    {
        [$cycle, $item] = $this->crop();
        $damage = $this->paper($item, 'damage', '50');
        $less = $this->paper($item, 'count', '430');
        $sale = $this->sell($item, '100');
        $more = $this->paper($item, 'count', '350');
        $this->complete($cycle);
        $this->assertBooks($item, 350, 700000, ['5230' => 50000, '5910' => 20000 - 20000]);

        Adjustments::reverse($more, 'গোনাটি ভুল হয়েছিল');
        $this->assertBooks($item, 330, 660000, ['5910' => 20000, '5900' => -830000]);
        Adjustments::reverse($damage, 'ভুল করে নষ্ট লেখা হয়েছিল');
        $this->assertBooks($item, 380, 760000, ['5230' => 0]);
        Adjustments::reverse($less, 'গোনাটি ভুল হয়েছিল');
        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 500, 1000000, ['5010' => 0, '5230' => 0, '5910' => 0, '5900' => -1000000]);
    }

    public function test_goods_moved_to_another_store_or_sold_after_the_end_change_nothing(): void
    {
        [$cycle, $item] = $this->crop();
        $store = new StockLocation;
        $store->forceFill(['business_id' => $this->business->id, 'name' => 'হাটের গুদাম', 'kind' => 'rented_store', 'status' => StockLocation::ACTIVE])->save();
        $moved = $this->paper($item, 'transfer', '100', ['to_store_id' => $store->id]);
        $this->complete($cycle);
        $sale = $this->sell($item, '100');
        $this->assertBooks($item, 400, 800000, ['5010' => 200000]);

        Adjustments::reverse($moved, 'ভুল গুদামে লেখা হয়েছিল');
        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 500, 1000000, ['5010' => 0, '5900' => -1000000]);
        $this->assertSame(0, CostAdjustment::query()->where('kind', CostAdjustment::PUT_RIGHT)->count());
    }

    public function test_an_old_crop_that_left_before_this_harvest_takes_no_share(): void
    {
        $item = $this->crop()[1];
        $old = $this->sell($item, '100');
        [$cycle] = $this->crop();
        $new = $this->sell($item, '400');
        $this->complete($cycle);
        // 500 of the 900 kg are at most of this cycle, all of them lie there.
        $this->assertSame(500000, $this->onHand($item));
        $worth = $this->worth($item);

        SalesService::reverseSale($old, 'ভুল ক্রেতার নামে লেখা');
        $this->assertSame($worth + 100000, $this->worth($item));
        SalesService::reverseSale($new, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 1000, 500000 + 1000000, ['5010' => 0, '5900' => -1500000]);
    }

    public function test_what_was_sold_on_since_takes_the_share_along(): void
    {
        [$cycle, $item] = $this->crop();
        $sale = $this->sell($item, '500');
        $this->complete($cycle);
        $back = $this->giveBack($sale, '500');
        $this->assertBooks($item, 500, 1000000, ['5010' => 0]);
        $again = $this->sell($item, '500');
        $this->assertBooks($item, 0, 0, ['5010' => 1000000]);

        SalesService::reverseSale($again, 'ভুল ক্রেতার নামে লেখা');
        SalesService::reverseReturn($back, 'ফেরতটি ভুলে লেখা হয়েছিল');
        $this->assertBooks($item, 0, 0, ['5010' => 500000, '5900' => -500000]);
        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 500, 1000000, ['5010' => 0, '5900' => -1000000, '5910' => 0]);
    }

    public function test_a_cycle_opened_again_after_its_crop_was_sold(): void
    {
        [$cycle, $item] = $this->crop();
        $this->complete($cycle);
        $sale = $this->sell($item, '450');
        $this->assertBooks($item, 50, 100000, ['5010' => 900000]);

        // The 50 kg left give up their ৳500; what the sold ones had comes out of their cost.
        $this->reopen($cycle);
        $this->assertBooks($item, 50, 50000, ['5010' => 450000, '5900' => -500000]);
        $this->spend($cycle, 100000);
        $this->complete($cycle);
        $this->assertBooks($item, 50, 50000 + 60000, ['5010' => 450000, '5900' => -560000]);

        $this->giveBack($sale, '150');
        $this->assertBooks($item, 200, 440000, ['5010' => 300000, '5900' => -740000]);
        $this->giveBack($sale, '300');
        $this->assertBooks($item, 500, 1100000, ['5010' => 0, '5900' => -1100000, '5910' => 0]);
    }

    public function test_sold_goods_that_come_back_while_the_cycle_is_open_again(): void
    {
        [$cycle, $item] = $this->crop();
        $this->complete($cycle);
        $sale = $this->sell($item, '500');
        $this->reopen($cycle);
        $this->assertBooks($item, 0, 0, ['5010' => 500000, '5900' => -500000]);
        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 500, 500000, ['5010' => 0, '5900' => -500000]);
        $this->complete($cycle);
        $this->assertBooks($item, 500, 1000000, ['5010' => 0, '5900' => -1000000, '5910' => 0]);
    }

    public function test_nobody_but_the_cycle_is_touched_and_the_report_of_the_stock_agrees(): void
    {
        [$cycle, $item] = $this->crop();
        $sale = $this->sell($item, '200');
        $this->complete($cycle);
        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');

        $row = CostAdjustment::query()->where('kind', CostAdjustment::PUT_RIGHT)->sole();
        $this->assertSame([200000, 200000, (string) $cycle->id], [$row->amount_paisa, $row->inputs['full'], (string) $row->operation_id]);
        $this->assertSame(200000, (int) DB::table('ledger_lines')->where('entry_id', $row->journal_entry_id)->where('operation_id', $cycle->id)->sum('debit'));
        $this->assertSame(1000000, Costing::movedToStock($this->business, (string) $cycle->id));

        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->assertStringNotContainsString('stock.memo', __('stock.memo.crop_back', ['cycle' => 'ধান', 'item' => 'ধান']));
        }
    }

    // ------------------------------------------------------------------ sold when there was none

    public function test_a_sale_below_nothing_takes_its_difference_back(): void
    {
        $item = $this->item();
        $this->comes($item, '10', '10');
        $sale = $this->sell($item, '15');
        $this->assertBooks($item, -5, -5000, ['5010' => 15000, '5910' => 0]);
        $this->comes($item, '20', '12');
        $this->assertBooks($item, 15, 18000, ['5910' => 1000]);

        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 30, 10000 + 24000, ['5010' => 0, '5910' => 0]);
    }

    public function test_undone_before_anything_came_in_there_is_no_difference(): void
    {
        $item = $this->item();
        $this->comes($item, '3', '3.3333');
        $sale = $this->sell($item, '7');
        $back = $this->giveBack($sale, '7');
        $this->assertSame([0, 3000], [$this->balance('5910'), $this->onHand($item)]);
        SalesService::reverseReturn($back, 'ফেরতটি ভুলে লেখা হয়েছিল');
        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');

        $this->assertBooks($item, 3, 1000, ['5010' => 0, '5910' => 0]);
        $this->assertSame(0, CostAdjustment::query()->count());
    }

    public function test_only_a_part_of_the_shortage_was_covered(): void
    {
        $item = $this->item();
        $this->comes($item, '10', '10');
        $sale = $this->sell($item, '20');
        $this->comes($item, '4', '13');
        $this->assertBooks($item, -6, -6000, ['5910' => 1200]);

        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 14, 10000 + 5200, ['5010' => 0, '5910' => 0]);
    }

    public function test_what_is_returned_in_parts_takes_the_part_that_was_not_there_first(): void
    {
        $item = $this->item();
        $this->comes($item, '10', '10');
        $sale = $this->sell($item, '15');
        $this->comes($item, '20', '12');

        // As if 12 had been sold: two of them cost ৳2 more than thought.
        $back = $this->giveBack($sale, '3');
        $this->assertBooks($item, 18, 18 * 1200, ['5910' => 400]);
        $rest = $this->giveBack($sale, '12');
        $this->assertBooks($item, 30, 34000, ['5910' => 0, '5010' => 0]);

        SalesService::reverseReturn($rest, 'ফেরতটি ভুলে লেখা হয়েছিল');
        SalesService::reverseReturn($back, 'ফেরতটি ভুলে লেখা হয়েছিল');
        $this->assertBooks($item, 15, 18000, ['5910' => 1000, '5010' => 15000]);
        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 30, 34000, ['5910' => 0, '5010' => 0]);
    }

    public function test_two_sales_below_nothing_in_either_order(): void
    {
        foreach ([[0, 1], [1, 0]] as $order) {
            $item = $this->item();
            $was = $this->balance('5910');
            $this->comes($item, '10', '10');
            $sales = [$this->sell($item, '15'), $this->sell($item, '5')];
            $this->comes($item, '20', '12.35');
            $this->assertSame($was + 2350, $this->balance('5910'));

            SalesService::reverseSale($sales[$order[0]], 'ভুল ক্রেতার নামে লেখা');
            // Without the first, the second had goods to take; without the second, five of the first are still short.
            $this->assertSame($was + ($order[0] === 0 ? 0 : 1175), $this->balance('5910'));
            SalesService::reverseSale($sales[$order[1]], 'ভুল ক্রেতার নামে লেখা');
            $this->assertSame([$was, 30000, 10000 + 24700], [$this->balance('5910'), $this->onHand($item), $this->worth($item)]);
            $this->assertSame([], Costing::reconcile($this->business));
        }
    }

    public function test_cheaper_goods_that_come_back_under_a_dearer_shortage(): void
    {
        foreach ([true, false] as $asReturn) {
            $item = $this->item();
            $was = $this->balance('5910');
            $this->comes($item, '6', '4');
            $cheap = $this->sell($item, '6');
            $this->comes($item, '10', '10');
            $dear = $this->sell($item, '15');
            // One of the six is left; the five others were sold at 10.
            $asReturn ? $back = $this->giveBack($cheap, '6') : SalesService::reverseSale($cheap, 'ভুল ক্রেতার নামে লেখা');
            $this->assertSame([1000, 400, $was - 3000], [$this->onHand($item), $this->worth($item), $this->balance('5910')]);
            $this->assertSame([], Costing::reconcile($this->business));

            SalesService::reverseSale($dear, 'ভুল ক্রেতার নামে লেখা');
            $this->assertSame([16000, 12400, $was], [$this->onHand($item), $this->worth($item), $this->balance('5910')]);
        }
    }

    public function test_dear_goods_taken_back_after_a_mixed_sale_do_not_stop_the_page(): void
    {
        $item = $this->item();
        $dear = $this->comes($item, '10', '20');
        $this->comes($item, '30', '5');
        $sale = $this->sell($item, '10');
        $more = $this->sell($item, '25');
        $this->giveBack($sale, '10');
        Adjustments::reverse($dear, 'ভুলে দুবার লেখা');
        $this->assertBooks($item, 5, 0, ['5910' => -6875]);
        SalesService::reverseSale($more, 'ভুল ক্রেতার নামে লেখা');
        $this->assertBooks($item, 30, 15000, ['5910' => 0, '5010' => 0]);
    }

    public function test_a_damage_below_nothing_and_an_item_of_another_business(): void
    {
        $item = $this->item();
        $this->comes($item, '2', '10');
        $damage = $this->paper($item, 'damage', '6');
        $this->comes($item, '10', '8');
        $this->assertSame(-800, $this->balance('5910'));
        Adjustments::reverse($damage, 'ভুল করে নষ্ট লেখা হয়েছিল');
        $this->assertBooks($item, 12, 10000, ['5910' => 0, '5230' => 0]);

        // Asked again there is nothing to do.
        $rows = StockMovement::withoutGlobalScope('business')->where('item_id', $item->id)->whereNotNull('reverses_movement_id')->get()->all();
        $cost = [(string) $item->id => ['qty' => 12000, 'value' => 10000, 'rate' => null, 'dirty' => false]];
        CameBack::settle($this->business, $rows, $cost, now()->toDateString());
        $this->assertFalse($cost[(string) $item->id]['dirty']);
    }

    public function test_a_shop_without_any_of_this_is_asked_one_question_more(): void
    {
        $item = $this->item();
        $this->comes($item, '10', '10');
        $sale = $this->sell($item, '5');
        DB::enableQueryLog();
        SalesService::reverseSale($sale, 'ভুল ক্রেতার নামে লেখা');
        $asked = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_contains($q, 'cost_adjustments'));
        DB::disableQueryLog();
        $this->assertCount(1, $asked);
    }

    /** Papers in any order, taken back in any order: at every step the stock is worth what the books say, and at the end nothing is left. */
    public function test_whatever_is_written_and_undone_nothing_is_left(): void
    {
        foreach ([3, 11, 29] as $seed) {
            mt_srand($seed);
            [$cycle, $item] = $this->crop(cost: 1000007, kg: '130');
            $start = array_map(fn (string $code) => $this->balance($code), $codes = ['3030', '5010', '5230', '5910', '4900']);
            $open = [];

            for ($i = 0; $i < 24; $i++) {
                $qty = (string) mt_rand(5, 60);
                $sales = array_values(array_filter($open, fn ($p) => $p instanceof Voucher && $p->voucher_type === 'sale' && ! isset($p->back)));

                if (in_array($i, [9, 17], true)) {
                    $this->complete($cycle);
                } elseif ($i === 14) {
                    $this->reopen($cycle);
                } elseif (($kind = mt_rand(0, 5)) <= 1) {
                    $open[] = $this->sell($item, $qty);
                } elseif ($kind === 2) {
                    $open[] = $this->comes($item, $qty, (string) (mt_rand(700, 1500) / 100));
                } elseif ($kind === 3) {
                    $open[] = $this->paper($item, 'damage', $qty);
                } elseif ($sales !== []) {
                    $sale = $sales[mt_rand(0, count($sales) - 1)];
                    $open[] = $this->giveBack($sale, '2.5');
                    $sale->back = true;
                }

                $this->assertSame([], Costing::reconcile($this->business), "seed {$seed}, step {$i}");
            }

            // As it falls; what has to wait (goods sold on since, a sale with a return) is asked again later.
            shuffle($open);

            for ($asked = 0; $open !== []; $asked++) {
                $this->assertLessThan(400, $asked, "seed {$seed}: papers that wait for each other");
                $paper = array_shift($open);

                try {
                    match (true) {
                        $paper instanceof StockEntry => Adjustments::reverse($paper, 'এটি ভুলে লেখা হয়েছিল'),
                        $paper->voucher_type === 'sale' => SalesService::reverseSale($paper->fresh(), 'এটি ভুলে লেখা হয়েছিল'),
                        default => SalesService::reverseReturn($paper->fresh(), 'এটি ভুলে লেখা হয়েছিল'),
                    };
                } catch (LotException|SalesException) {
                    $open[] = $paper;
                }

                $this->assertSame([], Costing::reconcile($this->business), "seed {$seed}");
            }

            $this->assertSame($start, array_map(fn (string $code) => $this->balance($code), $codes), "seed {$seed}");
            $this->assertSame([130000, 1000007], [$this->onHand($item), $this->worth($item)]);

            // Off the shelf again, for the next round has the same rice.
            $this->paper($item, 'damage', '130');
        }
    }

    // ------------------------------------------------------------------ helpers

    /** A rice cycle that cost ৳10,000 and gave 500 kg of the 1,000 it was planned for: estimate ৳5,000. @return array{0: Operation, 1: Item} */
    private function crop(int $cost = 1000000, string $kg = '500'): array
    {
        $cycle = new Operation;
        $cycle->forceFill([
            'business_id' => $this->business->id, 'operation_type' => Operation::CROP_CYCLE, 'code' => 'CC-'.Str::upper(Str::random(6)), 'title' => 'বোরো ধান, পূর্বের জমি', 'status' => 'active',
            'starts_on' => now()->subMonths(4)->toDateString(), 'crop_id' => Crop::where('key', 'rice')->value('id'), 'planned_qty' => '1000', 'planned_qty_unit' => 'kg',
        ])->save();
        $this->spend($cycle, $cost);
        $harvest = HarvestService::create($this->business, ['operation_id' => $cycle->id, 'line_role' => Harvest::MAIN, 'qty' => $kg, 'unit_id' => $this->kg(), 'store_id' => $this->home->id, 'harvested_on' => now()->toDateString()], userId: $this->user);

        return [$cycle, Item::withoutGlobalScope('business')->findOrFail($harvest->item_id)];
    }

    private function spend(Operation $cycle, int $paisa): void
    {
        [$a, $b] = $paisa > 0 ? ['5110', '1010'] : ['1010', '5110'];
        Posting::post($this->business, now()->toDateString(), [$a => ['debit' => abs($paisa)], $b => ['credit' => abs($paisa)]], ['type' => 'test_cost', 'id' => (string) Str::uuid()], dimensions: ['operation_id' => $cycle->id]);
    }

    private function complete(Operation $cycle): void
    {
        $this->assertNotNull(Costing::completeCycle($cycle));
        $cycle->forceFill(['status' => 'completed'])->save();
    }

    private function reopen(Operation $cycle): void
    {
        $this->assertNotNull(Costing::reopenCycle($cycle));
        $cycle->forceFill(['status' => 'harvesting'])->save();
    }

    private function item(): Item
    {
        $item = new Item;
        $item->forceFill(['business_id' => $this->business->id, 'item_type' => 'goods', 'name' => 'মসুর ডাল '.Str::random(5), 'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->kg(), 'buy_price' => 10, 'sell_price' => 20, 'track_stock' => true])->save();

        return $item;
    }

    private function comes(Item $item, string $qty, string $rate): StockEntry
    {
        return OpeningStock::create($this->business, [['item_id' => $item->id, 'store_id' => $this->home->id, 'qty' => $qty, 'unit_id' => $this->kg(), 'rate' => $rate]], now()->toDateString(), userId: $this->user);
    }

    private function sell(Item $item, string $qty): Voucher
    {
        $sale = SalesService::createSale($this->business, [
            'voucher_date' => now()->toDateString(), 'party_id' => null, 'confirm_below_cost' => '1',
            'items' => [['item_id' => $item->id, 'stock_location_id' => $this->home->id, 'qty' => $qty, 'unit_id' => $this->kg(), 'rate' => '20', 'discount_type' => 'amount', 'discount_value' => '']],
            'payments' => [['account_id' => SalesBook::cashAccountId($this->business), 'amount' => (string) ((float) $qty * 20)]],
        ], $this->user);

        return $sale[0];
    }

    private function giveBack(Voucher $sale, string $qty): Voucher
    {
        $line = SalesBook::lines($sale, 'item')->first();

        return SalesService::createReturn($this->business, $sale, [
            'voucher_date' => now()->toDateString(), 'return_reason' => 'বস্তা ভেজা', 'lines' => [(string) $line->id => ['qty' => $qty, 'stock_location_id' => $this->home->id]],
            'refunds' => [['account_id' => SalesBook::cashAccountId($this->business), 'amount' => (string) ((float) $qty * 20)]],
        ], $this->user);
    }

    private function paper(Item $item, string $kind, string $qty, array $more = []): StockEntry
    {
        return Adjustments::create($this->business, $kind, ['item_id' => $item->id, 'store_id' => $this->home->id, 'qty' => $qty, 'unit_id' => $this->kg(), 'reason' => 'গুনে দেখা হয়েছে', 'date' => now()->toDateString()] + $more, userId: $this->user);
    }

    private function kg(): string
    {
        return (string) Unit::where('key', 'kg')->value('id');
    }

    private function onHand(Item $item): int
    {
        return (int) round((float) DB::table('item_costs')->where('item_id', $item->id)->value('qty_on_hand') * 1000);
    }

    private function worth(Item $item): int
    {
        return (int) DB::table('item_costs')->where('item_id', $item->id)->value('value_paisa');
    }

    private function balance(string $code): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    /** @param array<string, int> $accounts code => debit less credit */
    private function assertBooks(Item $item, int $kg, int $worth, array $accounts): void
    {
        $this->assertSame(['kg' => $kg * 1000, 'worth' => $worth] + $accounts, ['kg' => $this->onHand($item), 'worth' => $this->worth($item)] + array_combine(array_keys($accounts), array_map(fn ($c) => $this->balance((string) $c), array_keys($accounts))));
        $this->assertSame([], Costing::reconcile($this->business));
        // The report of the stock counts movements and changes of worth, and comes to the same.
        $this->assertSame($worth, (int) DB::table('stock_movements')->where('item_id', $item->id)->whereNull('transfer_group_id')->sum('total_cost_paisa') + array_sum(array_column(StockReport::adjustmentLines((string) $this->business->id, (string) $item->id, now('Asia/Dhaka')->toDateString()), 'value')));
    }
}
