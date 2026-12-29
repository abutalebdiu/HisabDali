<?php

namespace App\Modules\BakeBatches\Tests;

use App\Models\Voucher;
use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\BakeBatches\Support\Batches;
use App\Modules\BakeGoods\Tests\BakeSetup;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67.02 Batches: materials by the recipe or as typed, worth exactly what went in, refusals, twice, taken back from any page. Added by hand (batch 40). */
class BatchesTest extends TestCase
{
    use BakeSetup, RefreshDatabase;

    public function test_a_batch_takes_the_materials_of_its_recipe_and_is_worth_what_went_in(): void
    {
        $this->stock('flour', 10, 601);
        $this->stock('sugar', 5, 640);
        $this->stock('milk', 20, 1600);
        $this->recipe('rasgulla', '100', ['flour' => ['250', 'gram'], 'sugar' => ['1.5', 'kg'], 'milk' => ['5', 'litre']]);

        $batch = $this->bake('rasgulla', 60);

        // 60 of 100: 150 gram of flour, 900 gram of sugar, 3 litres of milk.
        $this->assertSame([9850, 4100, 17000], [$this->held('flour')[0], $this->held('sugar')[0], $this->held('milk')[0]]);
        [$qty, $worth] = $this->held('rasgulla');
        $this->assertSame(60000, $qty);
        $this->assertSame(902 + 11520 + 24000, $worth);
        $voucher = $batch->voucher;
        $this->assertSame(['bake_run', 4], [$voucher->voucher_type, $voucher->lines()->count()]);
        $this->assertStringStartsWith('AU', $voucher->number);
        $this->assertBooksHoldTheStock();
        // No profit and no cost is made by baking.
        $this->assertSame(0, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->whereIn('a.account_type', ['expense', 'income'])->count());
    }

    public function test_typed_materials_stand_for_the_recipe_and_a_quantity_alone_is_refused(): void
    {
        $this->stock('flour', 10, 600);
        $this->stock('sugar', 5, 640);
        $this->assertSame('no_materials', $this->refusal(fn () => $this->bake('sandesh', 2)));
        $this->assertSame('no_materials', $this->refusal(fn () => $this->bake('sandesh', 2, ['lines' => []])));
        $this->bake('sandesh', 2, ['lines' => [['item_id' => $this->goods['sugar'], 'qty' => '800', 'unit_id' => DB::table('units')->where('key', 'gram')->value('id')]]]);
        $this->assertSame([2000, 10240], $this->held('sandesh'));

        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        $batch = $this->bake('sandesh', 1, ['lines' => [['item_id' => $this->goods['flour'], 'qty' => '1', 'unit_id' => DB::table('units')->where('key', 'kg')->value('id')], ['item_id' => '', 'qty' => '']]]);
        $this->assertSame([9000, 4200], [$this->held('flour')[0], $this->held('sugar')[0]]);
        $this->assertNotNull($batch->recipe_id);
    }

    public function test_a_unit_has_to_be_said_where_there_are_several(): void
    {
        $this->stock('flour', 10, 600);
        $this->assertSame('unit_needed', $this->refusal(fn () => $this->bake('sandesh', 1, ['lines' => [['item_id' => $this->goods['flour'], 'qty' => '1', 'unit_id' => null]]])));
        $this->assertSame('unit', $this->refusal(fn () => $this->bake('sandesh', 1, ['lines' => [['item_id' => $this->goods['flour'], 'qty' => '1', 'unit_id' => DB::table('units')->where('key', 'litre')->value('id')]]])));
        $this->assertSame('self', $this->refusal(fn () => $this->bake('sandesh', 1, ['lines' => [['item_id' => $this->goods['sandesh'], 'qty' => '1', 'unit_id' => DB::table('units')->where('key', 'kg')->value('id')]]])));
    }

    public function test_not_enough_is_refused_with_every_material_that_is_short_unless_the_shop_allows_it(): void
    {
        $this->stock('flour', 1, 60);
        $this->recipe('rasgulla', '10', ['flour' => ['2', 'kg'], 'sugar' => ['1', 'kg']]);

        try {
            $this->bake('rasgulla', 10);
            $this->fail('written');
        } catch (\App\Modules\BakeGoods\Support\BakeException $e) {
            $this->assertSame('short', $e->reason);
            $this->assertStringContainsString('Flour', $e->userMessage());
            $this->assertStringContainsString('Sugar', $e->userMessage());
        }

        $this->assertSame([0, 1000], [BakeBatch::query()->withoutGlobalScopes()->count(), $this->held('flour')[0]]);
        $this->business->forceFill(['settings' => ['allow_negative_stock' => true] + (array) $this->business->settings])->save();
        $this->bake('rasgulla', 10);
        $this->assertSame(-1000, $this->held('flour')[0]);
    }

    public function test_the_same_form_twice_is_one_batch_and_a_day_ahead_is_refused(): void
    {
        $this->stock('sugar', 5, 640);
        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        $key = ['form_key' => (string) Str::uuid()];
        $a = $this->bake('sandesh', 1, $key);
        $this->assertTrue($a->is($this->bake('sandesh', 1, $key)));
        $this->assertSame(1, Batches::query($this->business)->count());
        $this->assertSame('day_ahead', $this->refusal(fn () => $this->bake('sandesh', 1, [], '2027-01-15')));
        $this->assertSame('good', $this->refusal(fn () => $this->bake('sugar', 1)));
        $this->assertSame('maker', $this->refusal(fn () => $this->bake('sandesh', 1, ['maker_party_id' => (string) Str::uuid()])));
    }

    public function test_many_goods_are_written_together_or_not_at_all(): void
    {
        $this->stock('sugar', 2, 256);
        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        $this->recipe('rasgulla', '10', ['sugar' => ['100', 'gram']]);
        $all = fn () => ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14'];
        $g = $this->goods;
        $no = null;

        try {
            // 1.6 for the first, so 0.5 for the second is too much.
            Batches::writeMany($this->business, [$g['sandesh'] => ['qty' => 4000], $g['rasgulla'] => ['qty' => 50000]], $all(), (string) $this->user->id);
        } catch (\App\Modules\BakeGoods\Support\BakeException $e) {
            $no = $e;
        }

        $this->assertSame(['short', 'rows.'.$g['rasgulla'].'.qty'], [$no?->reason, $no?->field]);
        $this->assertSame([0, 2000], [Batches::query($this->business)->count(), $this->held('sugar')[0]]);
        $this->assertCount(2, Batches::writeMany($this->business, [$g['sandesh'] => ['qty' => 4000], $g['rasgulla'] => ['qty' => 40000]], $all(), (string) $this->user->id));
        $this->assertSame([0, 0], $this->held('sugar'));
        $this->assertBooksHoldTheStock();
    }

    public function test_it_is_taken_back_here_or_on_the_general_page_and_not_when_it_is_sold(): void
    {
        $this->stock('sugar', 5, 640);
        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        $a = $this->bake('sandesh', 1);
        Batches::undo($a, 'Written twice', (string) $this->user->id);
        $this->assertSame([[5000, 64000], [0, 0], BakeBatch::UNDONE], [$this->held('sugar'), $this->held('sandesh'), $a->state]);
        $this->assertSame('undone', $this->refusal(fn () => Batches::undo($a, 'Written twice', (string) $this->user->id)));

        $b = $this->bake('sandesh', 2);
        Vouchers::reverse(Voucher::query()->withoutGlobalScope('business')->findOrFail($b->voucher_id), 'Wrong quantity', (string) $this->user->id);
        $this->assertSame([BakeBatch::UNDONE, 'Wrong quantity'], [$b->refresh()->state, $b->undo_reason]);
        $this->assertSame([], Batches::made($this->business, '2027-01-01', '2027-01-31'));

        $c = $this->bake('sandesh', 2);
        $item = \App\Modules\Items\Models\Item::query()->withoutGlobalScope('business')->findOrFail($this->goods['sandesh']);
        \App\Modules\Stock\Support\Adjustments::create($this->business, 'adjust_out', ['item_id' => $item->id, 'store_id' => $this->store()->id, 'qty' => '1', 'unit_id' => $item->base_unit_id, 'reason' => 'Gone already', 'date' => '2027-01-14'], userId: (string) $this->user->id);
        $this->expectException(StockException::class);
        Batches::undo($c, 'Sold already', (string) $this->user->id);
    }

    public function test_what_is_needed_for_many_goods_together(): void
    {
        $this->stock('sugar', 5, 640);
        $this->recipe('sandesh', '1', ['sugar' => ['400', 'gram']]);
        $this->recipe('rasgulla', '10', ['sugar' => ['100', 'gram'], 'milk' => ['500', 'ml']]);
        $need = Recipes::need($this->business, [$this->goods['sandesh'] => 40000, $this->goods['rasgulla'] => 100000, $this->goods['flour'] => 1000]);
        $this->assertSame([17000, 5000], [$need['materials'][$this->goods['sugar']]['base'], $need['materials'][$this->goods['sugar']]['have']]);
        $this->assertSame([5000, [$this->goods['flour']]], [$need['materials'][$this->goods['milk']]['base'], $need['without']]);
    }
}
