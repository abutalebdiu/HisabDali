<?php

namespace App\Modules\BuildGoods\Tests;

use App\Models\UnitConversion;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Support\BuildBook;
use App\Modules\BuildGoods\Support\BuildException;
use App\Modules\BuildGoods\Support\BuildUnits;
use App\Modules\BuildGoods\Support\Reckoner;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M64.01 Building materials in tons, bags, thousands and feet. Added by hand (batch 38). */
class BuildGoodsTest extends TestCase
{
    use HardwareSetup;
    use RefreshDatabase;

    /** @return array<string, string> unit key => factor */
    private function factors(BuildGood $good): array
    {
        return collect(ItemUnits::options($good->item->fresh(['baseUnit', 'packUnit']), $this->business))->mapWithKeys(fn (array $o) => [$o['key'] => Num::format($o['factor'], 6)])->all();
    }

    public function test_rod_by_ton_kilo_foot_and_bar(): void
    {
        $rod = $this->good('rod', ['size' => '12', 'brand' => 'নমুনা', 'feet_piece' => '40', 'pieces_bundle' => '10'], ['buy_price' => '90000', 'sell_price' => '95000']);
        $this->assertSame('রড ১২ মিমি (নমুনা)', $rod->item->name);
        $this->assertSame(['95.00', '90.00'], [$rod->item->sell_price, $rod->item->buy_price]);
        $f = $this->factors($rod);
        $this->assertSame(['1000.000000', '0.270662', '10.826496', '108.264960'], [$f['ton'], $f['foot'], $f['piece'], $f['bundle']]);

        // Bought 2 ton, sold 500 feet: what is left in kilos, tons and feet.
        $this->buy($rod, '2', 'ton', '90000');
        $this->assertSame('2000.000', $this->here($rod));
        $this->sell([[$rod, '500', 'foot', '26']]);
        $this->assertSame('1864.669', $this->here($rod));
        $all = collect(BuildUnits::everywhere($this->business, $rod->item->fresh(['baseUnit', 'packUnit']), 1864669))->pluck('qty', 'key');
        $this->assertSame(['1864.669', '1.865', '6889.290'], [$all['kg'], $all['ton'], $all['foot']]);
        $this->assertSame('১ টন ৮৬৪.৬৬৯ কেজি', BuildUnits::spoken($rod->item->fresh(['baseUnit', 'packUnit']), '1864.669'));
        $this->balanced();
    }

    public function test_bricks_by_the_thousand(): void
    {
        $brick = $this->good('brick', [], ['sell_price' => '12500']);
        $this->assertSame('12.50', $brick->item->sell_price);
        $this->buy($brick, '5', 'thousand', '11000');
        $this->sell([[$brick, '750', 'piece', '12.5']]);
        $this->assertSame('4250.000', $this->here($brick));
        $this->assertSame('৪ হাজার ২৫০ পিস', BuildUnits::spoken($brick->item->fresh(['baseUnit', 'packUnit']), '4250'));
    }

    public function test_cement_tiles_and_pipe(): void
    {
        $f = $this->factors($this->good('cement'));
        $this->assertSame(['1.000000', '0.020000', '20.000000'], [$f['bag'], $f['kg'], $f['ton']]);
        $f = $this->factors($this->good('cement', ['kg_bag' => '40', 'brand' => 'অন্য']));
        $this->assertSame('0.025000', $f['kg']);
        $tile = $this->good('tile', ['size' => '24 x 24', 'sqft_piece' => '4', 'pieces_box' => '4']);
        $f = $this->factors($tile);
        $this->assertSame(['4.000000', '0.250000'], [$f['box'], $f['sqft']]);
        $this->buy($tile, '10', 'box', '1600');
        $this->sell([[$tile, '100', 'sqft', '110']]);
        $this->assertSame('15.000', $this->here($tile));
        $f = $this->factors($this->good('pipe', ['size' => '1 inch', 'feet_piece' => '20', 'pieces_bundle' => '12']));
        $this->assertSame(['0.050000', '12.000000'], [$f['foot'], $f['bundle']]);
        // Kept by the foot instead.
        $f = $this->factors($this->good('pipe', ['size' => '2 inch', 'feet_piece' => '20', 'pieces_bundle' => '6'], ['base' => 'foot']));
        $this->assertSame(['20.000000', '120.000000'], [$f['piece'], $f['bundle']]);
    }

    public function test_bought_and_sold_in_the_same_unit_ends_at_nothing(): void
    {
        $rod = $this->good('rod', ['size' => '12']);
        $this->buy($rod, '100', 'foot', '24');
        $this->assertSame('27.066', $this->here($rod));

        foreach (['33', '33', '34'] as $feet) { // 8.932 + 8.932 + 9.203 = 27.067
            $this->sell([[$rod, $feet, 'foot', '26']]);
        }

        $this->assertSame('0.000', $this->here($rod));
        $this->assertSame(0, (int) $rod->item->fresh()->stockCost->value_paisa);
        // By the ton it is exact without any help, and a real shortage is still refused.
        $this->buy($rod, '1.5', 'ton', '90000');
        $this->sell([[$rod, '0.7', 'ton', '95000']]);
        $this->sell([[$rod, '0.8', 'ton', '95000']]);
        $this->assertSame('0.000', $this->here($rod));
        $this->buy($rod, '10', 'foot', '24');
        $this->expectException(\App\Modules\Stock\Support\StockException::class);
        $this->sell([[$rod, '10.2', 'foot', '26']]);
    }

    public function test_the_last_foot_on_one_bill_and_all_of_it_comes_back(): void
    {
        $rod = $this->good('rod', ['size' => '12']);
        $this->buy($rod, '100', 'foot', '24');
        $sale = $this->sell([[$rod, '33', 'foot', '26'], [$rod, '33', 'foot', '26'], [$rod, '34', 'foot', '26']]);
        $this->assertSame('0.000', $this->here($rod));
        $lines = \App\Modules\Sales\Support\SalesBook::lines($sale, 'item');
        $give = fn (array $qty, string $taka) => \App\Modules\Sales\Support\SalesService::createReturn($this->business, $sale, ['voucher_date' => '2026-12-13', 'return_reason' => 'কাজে লাগেনি', 'lines' => $qty, 'refunds' => [['account_id' => $this->account('1010'), 'amount' => $taka]]], $this->by());
        $give([(string) $lines[0]->id => ['qty' => '33'], (string) $lines[1]->id => ['qty' => '33'], (string) $lines[2]->id => ['qty' => '10']], '1976');
        $give([(string) $lines[2]->id => ['qty' => '24']], '624');
        $this->assertSame('27.066', $this->here($rod));
        $this->assertSame(2400_00, (int) $rod->item->fresh()->stockCost->value_paisa);
        // Nobody gets more out of it than there is by writing it on two lines.
        $this->expectException(\App\Modules\Stock\Support\StockException::class);
        $this->sell([[$rod, '100', 'foot', '26'], [$rod, '0.04', 'foot', '26']]);
    }

    public function test_the_last_bit_takes_no_more_than_a_crumb(): void
    {
        $rod = $this->good('rod', ['size' => '12', 'feet_piece' => '40']);
        $this->buy($rod, '10.9', 'kg', '90');
        $this->sell([[$rod, '1', 'piece', '1000']]);
        $this->assertSame('0.074', $this->here($rod));
    }

    public function test_a_new_weight_counts_from_today_and_empty_stays(): void
    {
        $rod = $this->good('rod', ['size' => '12', 'feet_piece' => '40']);
        $sale = fn () => $this->sell([[$rod, '100', 'foot', '26']], day: '2026-12-26');
        $this->buy($rod, '1', 'ton', '90000');
        $old = $sale();
        BuildBook::change($this->business, $rod, ['kind' => 'rod', 'size' => '12', 'kg_metre' => '0.87'], $this->by());
        $f = $this->factors($rod->fresh('item'));
        $this->assertSame(['0.265176', '10.607040'], [$f['foot'], $f['piece']]); // the 40 feet stayed
        $this->assertSame('26.518', $sale()->lines()->where('line_kind', 'item')->value('qty_base'));
        $this->assertSame('27.066', $old->lines()->where('line_kind', 'item')->value('qty_base'));
        BuildBook::change($this->business, $rod, ['kind' => 'rod', 'size' => '12', 'kg_metre' => '0.88'], $this->by()); // once more the same day
        $this->assertSame(2, UnitConversion::query()->where('item_id', $rod->item_id)->where('from_unit_id', $this->unit('foot'))->count());
        $this->assertSame('0.268224', $this->factors($rod)['foot']);
        // A day before today still has the old one.
        $this->assertSame(270662, ItemUnits::factor($rod->item, $this->business, $this->unit('foot'), '2026-12-25'));
    }

    public function test_an_old_item_and_refusals(): void
    {
        $item = ItemBook::create(['item_type' => 'goods', 'name' => 'পুরোনো রড', 'category_id' => \App\Models\ProductCategory::query()->value('id'), 'base_unit_id' => $this->unit('kg'), 'pack_unit_id' => $this->unit('bundle'), 'pack_factor' => '50', 'track_stock' => true]);
        $good = BuildBook::adopt($this->business, (string) $item->id, ['kind' => 'rod', 'size' => '16'], $this->by());
        $f = $this->factors($good);
        $this->assertSame(['50.000000', '1000.000000', '0.480974'], [$f['bundle'], $f['ton'], $f['foot']]);

        foreach (['already' => fn () => BuildBook::adopt($this->business, (string) $item->id, ['kind' => 'rod'], $this->by()), 'name_taken' => fn () => $this->good('rod', [], ['name' => 'পুরোনো রড']), 'per' => fn () => $this->good('tin', [], ['per' => 'foot', 'sell_price' => '10']), 'base' => fn () => $this->good('brick', [], ['base' => 'kg'])] as $why => $do) {
            try {
                $do();
                $this->fail($why);
            } catch (BuildException $e) {
                $this->assertSame($why, $e->reason);
            }
        }
    }

    public function test_the_reckoner(): void
    {
        $rod = $this->good('rod', ['size' => '12', 'feet_piece' => '40'], ['sell_price' => '95000']);
        $r = Reckoner::of($this->business, $rod->load(['item.baseUnit', 'item.packUnit']), '100', $this->unit('foot'), '26.5');
        $this->assertSame('27.066', $r['base']);
        $this->assertSame(257100, $r['total']); // 25.71 a foot
        $this->assertSame([9500000, 9500, 2571], [collect($r['rows'])->firstWhere('key', 'ton')['one'], collect($r['rows'])->firstWhere('key', 'kg')['one'], collect($r['rows'])->firstWhere('key', 'foot')['one']]);
        $this->assertSame([27066, 26500, -566, '2.09'], [$r['book']['kg'], $r['book']['scale'], $r['book']['more'], $r['book']['percent']]);
        $this->assertSame('0.8694', $r['book']['metre']);
        $this->get(route('panel.build_goods.reckon', ['item' => $rod->item_id, 'qty' => '১০০', 'unit' => $this->unit('foot'), 'scale' => '২৬.৫']))->assertOk()->assertSee('২৭.০৬৬')->assertSee('২.০৯%');
        $this->get(route('panel.build_goods.reckon', ['item' => $rod->item_id, 'qty' => 'abc']))->assertOk()->assertSee(__('build_goods.errors.number'));
    }

    public function test_the_usual_goods_with_one_press(): void
    {
        $send = ['rods' => ['10', '12'], 'more' => ['cement', 'brick', 'sand'], 'rod_brand' => 'নমুনা', 'feet_piece' => '৪০', 'kg_bag' => '৫০', 'price' => ['rod' => '৯৫,০০০', 'brick' => '12500']];
        $this->post(route('panel.build_goods.usual.store'), $send)->assertRedirect(route('panel.build_goods.index'))->assertSessionHasNoErrors();
        $this->assertSame(5, BuildGood::query()->count());
        $this->assertSame(['95.00', '12.50', null], array_map(fn ($n) => Item::query()->where('name', $n)->firstOrFail()->sell_price, ['রড ১০ মিমি (নমুনা)', 'ইট', 'বালু']));
        // Again: only what is new is made.
        $this->post(route('panel.build_goods.usual.store'), ['rods' => ['16']] + $send)->assertSessionHas('success');
        $this->assertSame(6, BuildGood::query()->count());
        $this->post(route('panel.build_goods.usual.store'), ['rods' => ['13']])->assertSessionHasErrors('rods.0');
        $this->post(route('panel.build_goods.usual.store'), [])->assertSessionHasErrors('rods');
    }

    public function test_the_form_the_pages_and_the_paper(): void
    {
        $this->english(route('panel.build_goods.index'));
        $this->post(route('panel.build_goods.store'), ['kind' => 'rod', 'size' => '১২ মিমি', 'brand' => 'Demo', 'sell_price' => '৯৫,০০০', 'buy_price' => '90000', 'opening_qty' => '১.৫', 'feet_piece' => '৪০'])->assertSessionHasNoErrors()->assertRedirect();
        $rod = BuildGood::query()->firstOrFail();
        $this->assertSame(['12', '0.8880', '1500.000'], [$rod->size, $rod->kg_metre, $this->here($rod)]);
        $this->assertSame(-13500000, $this->holds('3030'));
        $this->post(route('panel.build_goods.store'), ['kind' => 'cement', 'opening_qty' => '10'])->assertSessionHasErrors('buy_price');
        $this->post(route('panel.build_goods.store'), ['kind' => 'gold'])->assertSessionHasErrors('kind');
        $rod->item->forceFill(['name' => 'Rod 12 mm', 'name_en' => 'Rod 12 mm'])->save();

        foreach ([route('panel.build_goods.index'), route('panel.build_goods.create'), route('panel.build_goods.usual'), route('panel.build_goods.tie'), route('panel.build_goods.show', $rod->item_id), route('panel.build_goods.edit', $rod->item_id), route('panel.build_goods.reckon', ['item' => $rod->item_id, 'qty' => '100', 'unit' => $this->unit('foot'), 'scale' => '27']), route('panel.build_goods.index', ['export' => 'pdf'])] as $url) {
            $this->english($url);
        }

        $this->withSession(['locale' => 'bn'])->get(route('panel.build_goods.index'))->assertSee('১ টন ৫০০ কেজি')->assertSee('৯৫,০০০');
        $this->put(route('panel.build_goods.update', $rod->item_id), ['kind' => 'rod', 'size' => '12', 'kg_metre' => '০.৮৭'])->assertSessionHasNoErrors();
        $this->assertSame('0.8700', $rod->fresh()->kg_metre);
        $this->delete(route('panel.build_goods.destroy', $rod->item_id))->assertRedirect();
        $this->assertTrue(Item::query()->whereKey($rod->item_id)->exists());
    }

    public function test_who_may_and_of_whom(): void
    {
        $rod = $this->good('rod', ['size' => '12'], ['buy_price' => '90000', 'sell_price' => '95000']);
        $this->buy($rod, '1', 'ton', '90123');
        $this->only(['core.inventory.item.view']);
        $this->get(route('panel.build_goods.index'))->assertOk()->assertDontSee('৯০,১২৩');
        $this->get(route('panel.build_goods.create'))->assertForbidden();
        $this->put(route('panel.build_goods.update', $rod->item_id), ['kind' => 'rod'])->assertForbidden();
        $this->owner('hardware');
        $this->hardwareOn(\App\Support\Access\CurrentBusiness::get());
        $this->get(route('panel.build_goods.show', $rod->item_id))->assertNotFound();
        $this->get(route('panel.build_goods.index'))->assertOk()->assertDontSee('রড ১২ মিমি');
    }

    /** Batch 46: the units a pharmacy and a restaurant brought (a strip, a plate) have no value of their own: a shop that sells by the bag looks nothing up for them. */
    public function test_units_without_a_value_cost_a_hardware_shop_no_look_up(): void
    {
        $item = $this->good('cement', [], ['sell_price' => '550'])->item->fresh(['baseUnit', 'packUnit']);
        $asked = function () use ($item): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            ItemUnits::options($item, $this->business);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $with = $asked();
        $this->assertSame(2, \App\Models\Unit::query()->whereIn('key', ['strip', 'plate'])->delete());
        $this->assertSame($asked(), $with);
    }
}
