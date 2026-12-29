<?php

namespace App\Modules\FactoryOrders\Tests;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FactoryGoods\Tests\FactorySetup;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\FactoryOrders\Support\FactoryFigures;
use App\Modules\FactoryOrders\Support\FactoryRuns;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M70.02 What was made: worth exactly what went in, spoilt pieces, all spoilt, something left over, refusals, twice, taken back from any page. Added by hand (batch 41). */
class FactoryRunsTest extends TestCase
{
    use FactorySetup, RefreshDatabase;

    /** What came out of every voucher is worth what went in, and the books say what is in the store. */
    private function assertWorth(): void
    {
        foreach (Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'factory_run')->with('lines')->get() as $v) {
            $side = fn (string $s) => (int) $v->lines->filter(fn (VoucherLine $l) => data_get($l->meta, 'side') === $s)->sum('amount_paisa');
            $this->assertSame($side('out'), $side('in'));
            $this->assertSame(0, (int) DB::table('stock_movements')->where('source_id', $v->getKey())->sum('total_cost_paisa'));
        }

        $this->assertBooksHoldTheStock();
    }

    private function kg(string $key, string $qty, string $unit = 'kg'): array
    {
        return ['item_id' => $this->goods[$key], 'qty' => $qty, 'unit_id' => $this->unit($unit)];
    }

    public function test_good_pieces_carry_the_spoilt_ones_and_every_paisa(): void
    {
        $this->stock('grain', 10, 1201);
        $this->stock('colour', 1, 333);
        $this->bom('bucket', '100', ['grain' => ['40', 'kg', '5'], 'colour' => ['250', 'gram']]);
        $order = $this->order('bucket', 20);
        $run = $this->make($order, 9, 1);

        // Ten pieces were worked on: 4.2 kilos and 25 gram.
        $this->assertSame([5800, 975], [$this->held('grain')[0], $this->held('colour')[0]]);
        [$qty, $worth] = $this->held('bucket');
        $this->assertSame([9000, 50442 + 833], [$qty, $worth]);
        $voucher = $run->voucher;
        $this->assertStringStartsWith('FN', $voucher->number);
        $this->assertSame([(string) $order->operation_id, 3], [(string) $voucher->operation_id, $voucher->lines()->count()]);
        $this->assertSame([FactoryOrder::GOING, 'active'], [$order->refresh()->state, $order->operation->status]);
        $f = FactoryFigures::order(Orders::find($this->business, (string) $order->id));
        $this->assertSame([9000, 1000, 11000, 51275, 5128, 0], [$f['good'], $f['spoilt'], $f['left'], $f['made'], $f['spoilt_share'], $f['waste']]);
        $this->assertSame([0, 0.0], [$f['materials'][0]['diff'], $f['materials'][0]['pct']]);
        // No profit and no cost is made by producing.
        $this->assertSame(0, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->whereIn('a.account_type', ['expense', 'income'])->count());
        $this->assertWorth();
    }

    public function test_a_part_goes_into_a_product_and_odd_paisa_stay_whole(): void
    {
        $this->stock('wire', 7, 10);
        $this->stock('grain', 3, 101);
        $this->bom('handle', '3', ['wire' => ['7', 'foot']]);
        $this->bom('bucket', '7', ['grain' => ['3', 'kg'], 'handle' => ['3', 'piece']]);
        $this->make($this->order('handle', 3), 3);
        $order = $this->order('bucket', 7);
        $this->make($order, 3);
        $this->make($order, 3, 1);
        $this->assertSame([[0, 0], [0, 0], [0, 0], [6000, 11100]], [$this->held('wire'), $this->held('grain'), $this->held('handle'), $this->held('bucket')]);
        $this->assertWorth();
    }

    public function test_what_was_really_used_can_differ_and_is_shown_beside_the_list(): void
    {
        $this->stock('grain', 10, 1200);
        $this->stock('carton', 5, 50);
        $this->bom('bucket', '1', ['grain' => ['400', 'gram']]);
        $order = $this->order('bucket', 10);
        $this->make($order, 5, 0, ['lines' => [$this->kg('grain', '2.5'), $this->kg('carton', '1', 'piece'), ['item_id' => '', 'qty' => '']]]);
        $f = FactoryFigures::order(Orders::find($this->business, (string) $order->id));
        [$grain, $carton] = $f['materials'];
        $this->assertSame([4000, 2000, 2500, 500, 25.0, 30000], [$grain['plan'], $grain['by_list'], $grain['used'], $grain['diff'], $grain['pct'], $grain['paisa']]);
        $this->assertSame([null, 1000, null, 1000], [$carton['plan'], $carton['used'], $carton['diff'], $carton['paisa']]);
        $this->assertSame('self', $this->refusal(fn () => $this->make($order, 1, 0, ['lines' => [$this->kg('bucket', '1', 'piece')]])));
        $this->assertSame('no_materials', $this->refusal(fn () => $this->make($order, 1, 0, ['lines' => []])));
        $this->assertSame('no_materials', $this->refusal(fn () => $this->make($this->order('mug', 5), 1)));
        $this->assertWorth();
    }

    public function test_something_of_worth_left_over_comes_in_too_and_never_for_more_than_went_in(): void
    {
        $this->stock('grain', 10, 1201);
        $this->bom('bucket', '1', ['grain' => ['400', 'gram']]);
        $order = $this->order('bucket', 10);
        $left = fn (string $key, int $qty, int $paisa) => ['leftover' => ['item_id' => $this->goods[$key], 'qty' => $qty, 'paisa' => $paisa]];
        $this->assertSame('leftover_more', $this->refusal(fn () => $this->make($order, 5, 0, $left('scrap', 300, 24021))));
        $this->assertSame('leftover_same', $this->refusal(fn () => $this->make($order, 5, 0, $left('grain', 300, 100))));
        $this->assertSame('leftover_same', $this->refusal(fn () => $this->make($order, 5, 0, $left('bucket', 1000, 100))));
        $this->assertSame('leftover_taka', $this->refusal(fn () => $this->make($order, 5, 0, $left('scrap', 300, 0))));
        $this->assertSame('leftover_qty', $this->refusal(fn () => $this->make($order, 5, 0, $left('scrap', 0, 100))));
        $this->assertSame('leftover_alone', $this->refusal(fn () => $this->make($order, 0, 2, $left('scrap', 300, 100))));
        $this->assertSame([10000, 0], [$this->held('grain')[0], FactoryRun::query()->withoutGlobalScopes()->count()]);

        $this->make($order, 5, 0, $left('scrap', 300, 1500));
        $this->assertSame([[300, 1500], [5000, 24020 - 1500]], [$this->held('scrap'), $this->held('bucket')]);
        $f = FactoryFigures::order(Orders::find($this->business, (string) $order->id));
        $this->assertSame([24020, 22520, 1500, 'Scrap'], [$f['in'], $f['made'], $f['leftover'], $f['leftovers'][0]['item']->name]);
        $this->assertWorth();
    }

    public function test_when_all_was_spoilt_the_materials_go_to_waste_and_come_back_together(): void
    {
        $this->stock('grain', 10, 1200);
        $this->stock('colour', 1, 300);
        $this->bom('bucket', '1', ['grain' => ['400', 'gram'], 'colour' => ['10', 'gram']]);
        $order = $this->order('bucket', 10);
        $this->assertSame('reason', $this->refusal(fn () => $this->make($order, 0, 5, ['spoilt_reason' => null])));
        $run = $this->make($order, 0, 5);
        $this->assertSame([null, 2, [8000, 96000], 24000 + 1500], [$run->voucher_id, $run->wastes()->count(), $this->held('grain'), $this->net('5230')]);
        $f = FactoryFigures::order(Orders::find($this->business, (string) $order->id));
        $this->assertSame([0, 5000, 25500, 25500, ['burnt' => 5000]], [$f['good'], $f['spoilt'], $f['waste'], $f['in'], $f['reasons']]);
        $this->assertSame(FactoryOrder::GOING, $order->refresh()->state);
        $this->assertStringContainsString((string) $order->operation->code, (string) $run->wastes()->first()->notes);
        $this->assertBooksHoldTheStock();

        // One of its papers is taken back on the pages of the stock: all of the run follows.
        Adjustments::reverse($run->wastes()->first(), 'Counted wrongly', userId: (string) $this->user->id);
        $this->assertSame([FactoryRun::UNDONE, 0, [10000, 120000], [1000, 30000], 0], [$run->refresh()->state, StockEntry::query()->withoutGlobalScopes()->where('status', 'posted')->count(), $this->held('grain'), $this->held('colour'), $this->net('5230')]);
        $this->assertSame([FactoryOrder::PLANNED, 'planned'], [$order->refresh()->state, $order->operation->status]);

        $again = $this->make($order, 0, 5);
        FactoryRuns::undo($again, 'Counted wrongly', (string) $this->user->id);
        $this->assertSame([10000, 120000], $this->held('grain'));
        $this->assertBooksHoldTheStock();
    }

    public function test_not_enough_is_refused_with_every_material_unless_the_business_allows_it(): void
    {
        $this->stock('grain', 1, 120);
        $this->bom('bucket', '1', ['grain' => ['400', 'gram'], 'colour' => ['10', 'gram']]);
        $order = $this->order('bucket', 10);

        try {
            $this->make($order, 10);
            $this->fail('written');
        } catch (\App\Modules\FactoryGoods\Support\FactoryException $e) {
            $this->assertSame('short', $e->reason);
            $this->assertStringContainsString('Grain', $e->userMessage());
            $this->assertStringContainsString('Colour', $e->userMessage());
        }

        $this->assertSame([0, FactoryOrder::PLANNED, 1000], [FactoryRun::query()->withoutGlobalScopes()->count(), $order->refresh()->state, $this->held('grain')[0]]);
        $this->business->forceFill(['settings' => ['allow_negative_stock' => true] + (array) $this->business->settings])->save();
        $one = $this->make($order, 10);
        $two = $this->make($order, 5);
        $this->assertSame([-5000, 15000], [$this->held('grain')[0], $this->held('bucket')[0]]);
        $this->assertWorth();
        FactoryRuns::undo($one, 'Counted twice', (string) $this->user->id);
        $this->assertBooksHoldTheStock();
        FactoryRuns::undo($two, 'Counted twice', (string) $this->user->id);
        $this->assertSame([0, 0], $this->held('bucket'));
        $this->assertBooksHoldTheStock();
    }

    public function test_the_same_form_twice_is_one_run_and_wrong_numbers_are_refused(): void
    {
        $this->stock('grain', 10, 1200);
        $this->bom('bucket', '1', ['grain' => ['400', 'gram']]);
        $order = $this->order('bucket', 10);
        $key = ['form_key' => (string) Str::uuid()];
        $a = $this->make($order, 2, 0, $key);
        $this->assertTrue($a->is($this->make($order, 2, 0, $key)));
        $this->assertSame(1, Orders::runs($order)->count());
        $this->assertSame('nothing', $this->refusal(fn () => $this->make($order, 0)));
        $this->assertSame('whole', $this->refusal(fn () => $this->make($order, 1.5)));
        $this->assertSame('day_ahead', $this->refusal(fn () => $this->make($order, 1, 0, [], '2027-01-15')));
        $this->assertSame('store', $this->refusal(fn () => $this->make($order, 1, 0, ['store_out_id' => (string) Str::uuid()])));
        Orders::finish($order, 'Enough');
        $this->assertSame('closed', $this->refusal(fn () => $this->make($order, 1)));
    }

    public function test_materials_come_from_one_store_and_the_goods_go_into_another(): void
    {
        $shop = (new StockLocation)->forceFill(['business_id' => $this->business->id, 'name' => 'Showroom', 'kind' => 'own_store']);
        $shop->save();
        $this->stock('grain', 10, 1200);
        $this->bom('bucket', '1', ['grain' => ['400', 'gram']]);
        $order = $this->order('bucket', 10);
        $this->assertSame('short', $this->refusal(fn () => $this->make($order, 5, 0, ['store_out_id' => $shop->id])));
        $this->make($order, 5, 0, ['store_in_id' => $shop->id]);
        $this->assertSame('5.000', (string) DB::table('stock_balances')->where('stock_location_id', $shop->id)->where('item_id', $this->goods['bucket'])->value('qty_base'));
        $this->assertWorth();
    }

    public function test_it_is_taken_back_here_or_on_the_general_page_and_not_when_it_is_sold(): void
    {
        $this->stock('grain', 10, 1200);
        $this->bom('bucket', '1', ['grain' => ['400', 'gram']]);
        $order = $this->order('bucket', 5);
        $a = $this->make($order, 2);
        $b = $this->make($order, 3);
        Orders::finish($order, null);
        $this->assertSame([FactoryOrder::DONE, 'completed'], [$order->refresh()->state, $order->operation->status]);

        // A closed order that loses a run goes on.
        Vouchers::reverse(Voucher::query()->withoutGlobalScope('business')->findOrFail($b->voucher_id), 'Wrong quantity', (string) $this->user->id);
        $this->assertSame([FactoryRun::UNDONE, 'Wrong quantity', FactoryOrder::GOING, 'active'], [$b->refresh()->state, $b->undo_reason, $order->refresh()->state, $order->operation->status]);
        $this->assertSame('undone', $this->refusal(fn () => FactoryRuns::undo($b, 'Wrong quantity', (string) $this->user->id)));
        FactoryRuns::undo($a, 'Written twice', (string) $this->user->id);
        $this->assertSame([[10000, 120000], [0, 0], FactoryOrder::PLANNED, 'planned'], [$this->held('grain'), $this->held('bucket'), $order->refresh()->state, $order->operation->refresh()->status]);

        $c = $this->make($order, 2);
        $piece = $this->unit('piece');
        Adjustments::create($this->business, 'adjust_out', ['item_id' => $this->goods['bucket'], 'store_id' => $this->store()->id, 'qty' => '1', 'unit_id' => $piece, 'reason' => 'Gone already', 'date' => '2027-01-14'], userId: (string) $this->user->id);

        try {
            FactoryRuns::undo($c, 'Sold already', (string) $this->user->id);
            $this->fail('taken back');
        } catch (StockException) {
            $this->assertSame([FactoryRun::DONE, FactoryOrder::GOING], [$c->refresh()->state, $order->refresh()->state]);
        }
    }

    public function test_the_report_agrees_with_what_moved_in_the_stock(): void
    {
        $this->stock('grain', 20, 2401);
        $this->stock('wire', 50, 100);
        $this->bom('handle', '1', ['wire' => ['1.5', 'foot']]);
        $this->bom('bucket', '1', ['grain' => ['400', 'gram', '3'], 'handle' => ['1', 'piece']]);
        $this->make($this->order('handle', 20), 20, 0, [], '2027-01-10');
        $order = $this->order('bucket', 12);
        $this->make($order, 7, 2, ['leftover' => ['item_id' => $this->goods['scrap'], 'qty' => 200, 'paisa' => 700]]);
        $this->make($order, 0, 1);
        FactoryRuns::undo($this->make($order, 1), 'Written twice', (string) $this->user->id);
        $this->make($order, 1, 0, [], '2027-01-02');

        $r = FactoryFigures::report($this->business, ReportPeriod::make('custom', '2027-01-05', '2027-01-14'));
        $bucket = collect($r['products'])->first(fn ($p) => $p['item']->name === 'Bucket');
        $this->assertSame([12000, 7000, 3000, 30.0, 2], [$bucket['planned'], $bucket['good'], $bucket['spoilt'], $bucket['pct'], $bucket['runs']]);
        $this->assertSame($r['in'], $r['made'] + $r['leftover'] + $r['waste']);

        $moved = fn (array $types) => DB::table('stock_movements')->where('business_id', $this->business->id)->whereIn('movement_type', $types)->whereBetween('occurred_on', ['2027-01-05', '2027-01-14'])->whereNotIn('source_id', DB::table('factory_runs')->where('state', 'undone')->whereNotNull('voucher_id')->pluck('voucher_id'));
        $this->assertSame($r['in'], -(int) $moved(['process_out', 'damage_out'])->sum('total_cost_paisa'));
        $this->assertSame($r['made'] + $r['leftover'], (int) $moved(['process_in'])->sum('total_cost_paisa'));
        $this->assertSame($bucket['good'], (int) round(1000 * (float) $moved(['process_in'])->where('item_id', $this->goods['bucket'])->sum('qty_base')));

        foreach ($r['materials'] as $m) {
            $this->assertSame($m['used'], -(int) round(1000 * (float) $moved(['process_out', 'damage_out'])->where('item_id', $m['item']->id)->sum('qty_base')), $m['item']->name);
        }

        $this->assertBooksHoldTheStock();
    }
}
