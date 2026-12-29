<?php

namespace App\Modules\BrickSales\Tests;

use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\BrickCosts\Support\CoalUses;
use App\Modules\BrickCosts\Support\Costs;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickGoods\Models\BrickSorting;
use App\Modules\BrickGoods\Support\GoodsSettings;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickGoods\Tests\BrickYard;
use App\Modules\BrickSales\Models\BrickSale;
use App\Modules\BrickSales\Support\BrickSales;
use App\Modules\BrickSales\Support\SoldBricks;
use App\Modules\CoreReports\Support\StockReport;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Items\Support\ItemBook;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Costing;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\Trades;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.04 A cost of the season taken back after sorting: the books, the stock and the report stand as if it had never been written. Added by hand (batch 44). */
class BrickWorthRightTest extends TestCase
{
    use BrickYard, RefreshDatabase;

    /** 10,000 good bricks and no cost yet. */
    private function kiln(): void
    {
        $this->yard(0);
        $this->takeOut(2000, 0);
    }

    /** @param array<string, mixed> $more */
    private function spend(int $taka, array $more = []): Voucher
    {
        return Costs::write($this->business, $this->now, $more + ['kind' => 'coal', 'paisa' => $taka * 100, 'day' => '2027-01-12', 'pay' => 'now', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], (string) $this->user->id);
    }

    private function back(Voucher $v): void
    {
        Vouchers::reverse($v->fresh(), 'written by mistake', (string) $this->user->id);
    }

    /** @param array<string, int> $grades */
    private function sell(array $grades): BrickSale
    {
        return BrickSales::write($this->business, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-15', 'pay' => 'now', 'rows' => collect($grades)->mapWithKeys(fn (int $n, string $g) => [(string) $this->class[$g]->id => ['pieces' => $n, 'rate' => '12000']])->all()], (string) $this->user->id);
    }

    /** @return array<string, mixed> in paisa */
    private function state(): array
    {
        $stock = $this->net('1210') + $this->net('1200') + $this->net('1220');
        $f = KilnCosts::season($this->business, $this->now);
        $this->assertSame([], Costing::reconcile($this->business), 'the stock is what the ledger says');
        $this->assertLessThanOrEqual(max(0, $f['total']), $f['moved']);
        $this->assertSame(-$this->net('5901'), $f['moved']);
        $this->assertSame($stock, (int) array_sum(array_column(StockReport::items($this->business, '2027-01-16'), 'value')), 'the stock report too');
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->business->id)->selectRaw('sum(debit) - sum(credit) as n')->value('n'));

        return ['stock' => $stock, 'sold' => $this->net('5010'), 'total' => $f['total'], 'moved' => $f['moved'], 'profit' => ProfitService::totals((string) $this->business->id, '2027-01-01', '2027-01-31')['profit'],
            'classes' => array_map(fn (string $g) => (int) ($this->class[$g]->item->fresh()->stockCost?->value_paisa ?? 0), ['one', 'two', 'picket', 'broken'])];
    }

    /** What $do leaves when the cost is written and taken back is what it leaves when it never was. $do gets a closure that writes the cost (or not) and one that takes it back. */
    private function asIfNever(\Closure $do): array
    {
        $states = [];

        foreach ([false, true] as $real) {
            DB::beginTransaction();
            $v = null;
            $do(function (int $taka) use (&$v, $real) {
                $real && $v = $this->spend($taka);
            }, function () use (&$v, $real) {
                $real && $this->back($v);
            });
            $states[] = $this->state();
            DB::rollBack();
        }

        $this->assertSame($states[0], $states[1]);

        return $states[1];
    }

    public function test_a_cost_taken_back_after_sorting_and_selling(): void
    {
        $this->kiln();
        $s = $this->asIfNever(function ($cost, $back) {
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 10000]);
            $this->sell(['one' => 4000]);
            $back();
        });
        $this->assertSame([4800000, 3200000, 8000000, 8000000], [$s['stock'], $s['sold'], $s['total'], $s['moved']]);
        $this->assertSame(4800000 - 3200000, $s['profit'], '4,000 bricks for 48,000 that cost 32,000');

        // One voucher of its own, of today, that nobody takes back alone.
        $this->spend(80000);
        $late = $this->spend(20000);
        $row = $this->sorted(['one' => 10000]);
        $this->sell(['one' => 4000]);
        Costs::undo($late, 'wrong', (string) $this->user->id);
        $right = Voucher::query()->ofType('brick_worth')->with('lines')->sole();
        $this->assertSame(['2027-01-16', 2000000, (string) $this->now->operation_id, (string) $late->id], [$right->voucher_date->toDateString(), (int) $right->total_paisa, (string) $right->operation_id, $right->metaValue('brick_worth.of')]);
        $this->assertStringNotContainsString('20,000', (string) DB::table('audit_logs')->where('event', 'commerce.brick.stock.worth_right.created')->value('summary'));

        try {
            $this->back($right);
            $this->fail('taken back alone');
        } catch (VoucherException $e) {
            $this->assertStringNotContainsString('.errors.', $e->getMessage());
        }

        $this->assertSame(-2000000, $row->fresh()->put_right_paisa);
        $f = SoldBricks::figures($this->business, '2027-01-01', '2027-01-31', 'class');
        $this->assertSame([4000000, -800000], [$f['cost'], $f['right']]);
        $this->get(route('panel.vouchers.show', $right))->assertOk();
        $this->get(route('panel.brick_goods.sortings'))->assertOk()->assertSee('৳১,০০,০০০')->assertSee('৳৮০,০০০')->assertSee('ঠিক হয়ে');
        $this->get(route('panel.brick_sales.report', ['from' => '2027-01-01', 'to' => '2027-01-31']))->assertOk()->assertSee('৳৮,০০০');
        $this->english(route('panel.brick_goods.sortings'));
        $this->english(route('panel.brick_sales.report'));
        $this->only(['commerce.brick.stock.view', 'commerce.brick.view']);
        $this->get(route('panel.brick_goods.sortings'))->assertOk()->assertDontSee('৳৮০,০০০');
    }

    public function test_two_sortings_a_mixed_store_and_everything_sold(): void
    {
        $this->kiln();
        $s = $this->asIfNever(function ($cost, $back) {
            $this->spend(60000);
            $cost(10000);
            $this->sorted(['one' => 3000, 'two' => 1000]);
            $this->sell(['one' => 1500]);
            $this->spend(30000);
            $this->sorted(['one' => 5000]);
            $this->sell(['one' => 2500, 'two' => 300]);
            $back();
        });
        $this->assertSame(9000000, $s['total']);

        $s = $this->asIfNever(function ($cost, $back) {
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 6000, 'picket' => 4000]);
            $this->sell(['one' => 6000, 'picket' => 4000]);
            $back();
        });
        $this->assertSame([0, 8000000, 8000000], [$s['stock'], $s['sold'], $s['moved']]);

        // Sold, given back, sold again.
        $this->asIfNever(function ($cost, $back) {
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 10000]);
            $sale = $this->sell(['one' => 2000]);
            Vouchers::reverse($sale->voucher, 'they did not come', (string) $this->user->id);
            $this->sell(['one' => 5000]);
            $back();
        });
    }

    public function test_bricks_that_come_back_after_their_worth_was_put_right(): void
    {
        $this->kiln();
        $by = (string) $this->user->id;
        $return = function (Voucher $sale, int $n) use ($by) {
            $line = $sale->lines()->where('line_kind', 'item')->first();

            return SalesService::createReturn($this->business, $sale->fresh(), ['voucher_date' => '2027-01-16', 'return_reason' => 'they were broken', 'lines' => [(string) $line->id => ['qty' => (string) ($n * (float) $line->qty / (float) $line->qty_base)]], 'refunds' => [['account_id' => $this->cash(), 'amount' => (string) ($n * 12)]]], $by);
        };
        // A sale from before, taken back afterwards; one from after it as well.
        $s = $this->asIfNever(function ($cost, $back) use ($by) {
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 10000]);
            $sale = $this->sell(['one' => 4000]);
            $back();
            $late = $this->sell(['one' => 1000]);
            Vouchers::reverse($sale->voucher, 'they did not come', $by);
            Vouchers::reverse($late->voucher, 'they did not come', $by);
        });
        $this->assertSame([8000000, 0], [$s['stock'], $s['sold']]);
        // Goods given back, that taken back again, and once more.
        $this->asIfNever(function ($cost, $back) use ($return, $by) {
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 10000]);
            $sale = $this->sell(['one' => 4000]);
            $back();
            $r = $return($sale->voucher, 1000);
            Vouchers::reverse($r, 'counted the wrong way', $by);
            $return($sale->voucher, 500);
        });
    }

    public function test_an_own_figure_and_a_cost_written_after_the_sorting(): void
    {
        $this->kiln();
        // Half of the good bricks: what was not in the stock yet covers it, nothing changes.
        $s = $this->asIfNever(function ($cost, $back) {
            GoodsSettings::setWorth($this->business, 900000);
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 5000]);
            $back();
        });
        $this->assertSame([4500000, 4500000], [$s['stock'], $s['moved']]);
        // More than the season has cost now: the newest gives way first.
        $s = $this->asIfNever(function ($cost, $back) {
            GoodsSettings::setWorth($this->business, 900000);
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 5000]);
            $this->sorted(['two' => 5000]);
            $this->sell(['two' => 1000]);
            $back();
        });
        $this->assertSame([8000000, [4500000, 2800000, 0, 0]], [$s['moved'], $s['classes']]);
        GoodsSettings::setWorth($this->business, null);

        // Written after: it was never in the bricks.
        $s = $this->asIfNever(function ($cost, $back) {
            $this->spend(80000);
            $this->sorted(['one' => 5000]);
            $cost(20000);
            $back();
        });
        $this->assertSame([4000000, 4000000], [$s['stock'], $s['moved']]);
        $this->assertSame(0, Voucher::query()->ofType('brick_worth')->count());
    }

    public function test_sorted_before_batch_44_and_all_costs_gone(): void
    {
        $this->kiln();
        $first = $this->spend(80000);
        $late = $this->spend(20000);
        $this->sorted(['one' => 10000]);
        DB::table('brick_sortings')->update(['basis' => null]);
        $this->sell(['one' => 4000]);
        $this->back($late);
        $s = $this->state();
        $this->assertSame([4800000, 3200000, 8000000], [$s['stock'], $s['sold'], $s['moved']]);
        $this->back($first);
        $s = $this->state();
        $this->assertSame([0, 0, 0, 0], [$s['stock'], $s['sold'], $s['moved'], $s['total']]);
    }

    public function test_the_sorting_itself_is_taken_back_later(): void
    {
        $this->kiln();
        // With what else is in the store, sold bricks between them.
        $this->asIfNever(function ($cost, $back) {
            $this->spend(80000);
            $cost(20000);
            $first = $this->sorted(['one' => 4000, 'two' => 500]);
            $this->sorted(['one' => 5000]);
            $this->sell(['one' => 1000]);
            $back();
            Sortings::undo($first->fresh(), 'wrong class', (string) $this->user->id);
        });

        $this->spend(80000);
        $late = $this->spend(20000);
        $row = $this->sorted(['one' => 6000, 'broken' => 400]);
        $this->back($late);
        Sortings::undo($row->fresh(), 'wrong class', (string) $this->user->id);
        $s = $this->state();
        $this->assertSame([0, 0, 0, [0, 0, 0, 0], 8000000], [$s['stock'], $s['sold'], $s['moved'], $s['classes'], $s['total']]);
        // Sorted once more, all is as it should be.
        $this->sorted(['one' => 10000]);
        $this->assertSame([8000000, 8000000], [$this->state()['stock'], $this->state()['moved']]);
    }

    public function test_a_cost_put_right_on_the_common_page(): void
    {
        $this->kiln();
        $this->spend(80000);
        $late = $this->spend(20000);
        $row = $this->sorted(['one' => 10000]);
        $this->sell(['one' => 4000]);
        $before = $this->state();
        $again = fn (Voucher $old, int $taka) => Vouchers::correct($old->fresh(), 'a slip of the pen', ...[...CategoryVouchers::build('expense', $this->typed($old, $taka)), (string) $this->user->id]);

        // Only the words: nothing of the bricks changes.
        $v = $again($late, 20000);
        $this->assertSame($before, $this->state());
        $this->assertSame(0, $row->fresh()->put_right_paisa);
        // To less: as if it had been written so.
        $v = $again($v, 15000);
        $s = $this->state();
        $this->assertSame([5700000, 3800000, 9500000, 9500000], [$s['stock'], $s['sold'], $s['moved'], $s['total']]);
        // To more than before: what is above stays a cost of the season for the next sorting.
        $v = $again($v, 30000);
        $s = $this->state();
        $this->assertSame([5700000, 3800000, 9500000, 11000000], [$s['stock'], $s['sold'], $s['moved'], $s['total']]);
        // Taken back in the end: only what of it was in the bricks leaves them.
        $this->back($v);
        $s = $this->state();
        $this->assertSame([4800000, 3200000, 8000000, 8000000], [$s['stock'], $s['sold'], $s['moved'], $s['total']]);
        $this->assertSame(1, BrickSorting::query()->count());
    }

    public function test_whatever_page_wrote_the_cost(): void
    {
        $this->kiln();
        $by = (string) $this->user->id;
        $op = (string) $this->now->operation_id;
        $this->spend(80000);
        // Coal out of the stock, wages of a sardar, and a common expense that names the season on its line only.
        $coal = ItemBook::create(['item_type' => 'goods', 'name' => 'Coal', 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'ton')->value('id'), 'track_stock' => true, 'buy_price' => '10000', 'sell_price' => '0', 'opening_qty' => '10', 'opening_rate' => '10000']);
        $burnt = CoalUses::take($this->business, $this->now, ['day' => '2027-01-12', 'rows' => [['item_id' => (string) $coal->id, 'qty' => '1', 'unit_id' => (string) $coal->base_unit_id]], 'form_key' => (string) Str::uuid()], $by);
        $sardar = $this->sardar();
        Entries::write($this->business, Trades::BRICK, ['party_id' => $sardar, 'contract' => true, 'day' => '2027-01-11', 'kind' => 'job', 'step' => 'fire', 'sum' => '6000', 'amount_paisa' => 600000, 'sum_paisa' => 600000, 'operation_id' => $op], $by);
        DB::table('work_entries')->where('party_id', $sardar)->update(['amount_paisa' => 600000]);
        Reckon::save($this->business, Trades::BRICK, '2027-01-12', [$sardar => ['seen' => 600000]], (string) Str::uuid(), $by);
        $run = WorkWageRun::query()->sole();
        $common = CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2027-01-12', 'lines' => [['account_id' => (string) DB::table('accounts')->where('business_id', $this->business->id)->where('code', '5290')->value('id'), 'amount_paisa' => 400000, 'operation_id' => $op]], 'payments' => [['account_id' => $this->cash(), 'amount_paisa' => 400000]]], $by);
        $this->sorted(['one' => 10000]);
        $this->sell(['one' => 5000]);
        $at = function () {
            $f = KilnCosts::season($this->business, $this->now);
            $this->assertSame([], Costing::reconcile($this->business));

            return [$f['total'], $f['moved'], $this->net('5010')];
        };
        $this->assertSame([10000000, 10000000, 5000000], $at());
        Costs::undo($burnt, 'wrong', $by);
        $this->assertSame([9000000, 9000000, 4500000], $at());
        Reckon::undo($run, 'written by mistake', $by);
        $this->assertSame([8400000, 8400000, 4200000], $at());
        $this->back($common);
        $this->assertSame([8000000, 8000000, 4000000], $at());
        $this->assertSame(3, Voucher::query()->ofType('brick_worth')->count());
    }

    public function test_odd_sums_never_leave_a_paisa_behind(): void
    {
        $this->kiln();
        $this->spend(33333);
        $costs = [$this->spend(7777), $this->spend(1001), $this->spend(12345)];
        $this->sorted(['one' => 1111, 'two' => 777, 'picket' => 333]);
        $this->sell(['one' => 101, 'two' => 77]);
        $costs[] = $this->spend(999);
        $this->sorted(['one' => 3001, 'two' => 13]);
        $this->sell(['one' => 1501]);

        foreach ($costs as $v) {
            $this->back($v);
            $this->state();
        }

        $this->sell(['one' => 2510, 'two' => 713, 'picket' => 333]);
        $s = $this->state();
        $this->assertSame([0, [0, 0, 0, 0]], [$s['stock'], $s['classes']]);
        $this->assertSame($s['moved'], $s['sold']);
        $this->assertEqualsWithDelta(3333300 * (2221 + 3014) / 10000, $s['moved'], 2);
    }

    /** What the common form of expenses sends. @return array<string, mixed> */
    private function typed(Voucher $old, int $taka): array
    {
        $lines = $old->fresh()->lines;

        return ['voucher_date' => '2027-01-12', 'operation_id' => (string) $this->now->operation_id, 'notes' => 'words',
            'lines' => [['account_id' => (string) $lines->firstWhere('line_kind', 'account')->account_id, 'amount_paisa' => $taka * 100]], 'payments' => [['account_id' => $this->cash(), 'amount_paisa' => $taka * 100]]];
    }
}
