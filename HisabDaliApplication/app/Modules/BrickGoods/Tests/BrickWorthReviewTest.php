<?php

namespace App\Modules\BrickGoods\Tests;

use App\Models\Voucher;
use App\Modules\BrickCosts\Support\CoalUses;
use App\Modules\BrickCosts\Support\Costs;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickGoods\Support\GoodsSettings;
use App\Modules\BrickSales\Models\BrickSale;
use App\Modules\BrickSales\Support\BrickSales;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Costing;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.04 Bricks that left the store on another paper than a sale or a write-off, and two seasons that share a class, when a cost is taken back in between. Added by hand (batch 45, review). */
class BrickWorthReviewTest extends TestCase
{
    use BrickYard, RefreshDatabase;

    private function spend(int $taka, ?BrickSeason $season = null): Voucher
    {
        return Costs::write($this->business, $season ?? $this->now, ['kind' => 'coal', 'paisa' => $taka * 100, 'day' => '2027-01-12', 'pay' => 'now', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], (string) $this->user->id);
    }

    private function back(Voucher $v): void
    {
        Vouchers::reverse($v->fresh(), 'written by mistake', (string) $this->user->id);
    }

    private function paper(string $kind, int $n): StockEntry
    {
        $item = $this->class['one']->item;

        return Adjustments::create($this->business, $kind, ['item_id' => (string) $item->id, 'store_id' => (string) Stores::ensureDefault($this->business)->id, 'qty' => (string) $n, 'unit_id' => (string) $item->base_unit_id, 'reason' => 'the rain came in', 'date' => '2027-01-15']);
    }

    private function sell(int $n): BrickSale
    {
        return BrickSales::write($this->business, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-15', 'pay' => 'now', 'rows' => [(string) $this->class['one']->id => ['pieces' => $n, 'rate' => '12000']]], (string) $this->user->id);
    }

    /** Bricks of the kiln's own used in the kiln (a wall is mended). */
    private function useOwn(int $n): Voucher
    {
        $item = $this->class['one']->item;

        return CoalUses::take($this->business, $this->now, ['day' => '2027-01-15', 'rows' => [['item_id' => (string) $item->id, 'qty' => (string) $n, 'unit_id' => (string) $item->base_unit_id]], 'form_key' => (string) Str::uuid()], (string) $this->user->id);
    }

    /** @return array<string, mixed> in paisa */
    private function state(): array
    {
        $this->assertSame([], Costing::reconcile($this->business), 'the stock is what the ledger says');

        return ['stock' => $this->net('1210') + $this->net('1200') + $this->net('1220'), 'sold' => $this->net('5010'), 'damage' => $this->net('5230'), 'moved' => -$this->net('5901'), 'used' => $this->net('5951'),
            'profit' => ProfitService::totals((string) $this->business->id, '2027-01-01', '2027-01-31')['profit'], 'season' => KilnCosts::total($this->business, $this->now)];
    }

    public function test_bricks_the_kiln_used_itself_come_back_at_what_they_are_worth_now(): void
    {
        $this->yard(0);
        $this->takeOut(2000, 0);
        $this->spend(80000);
        $late = $this->spend(20000);
        $this->sorted(['one' => 10000]);
        $used = $this->useOwn(1000);
        $this->back($late);
        $this->back($used);
        $s = $this->state();
        $this->assertSame([8000000, 0, 8000000, 0, 8000000], [$s['stock'], $s['sold'], $s['moved'], $s['profit'], $s['season']]);
    }

    public function test_used_bricks_with_a_later_sorting_and_a_sale(): void
    {
        $this->yard(0);
        $this->takeOut(2000, 0);
        $ends = [];

        foreach ([false, true] as $real) {
            DB::beginTransaction();
            $this->spend(80000);
            $late = $real ? $this->spend(20000) : null;
            $this->sorted(['one' => 6000]);
            $used = $this->useOwn(1000);
            $this->sorted(['one' => 3000]);
            $sale = $this->sell(2000);
            $late === null || $this->back($late);
            $this->back($used);
            $this->back($sale->voucher);
            $ends[] = $this->state();
            DB::rollBack();
        }

        $this->assertSame($ends[0], $ends[1]);
    }

    /** The kiln says itself what its bricks are worth: only the cost of the season holds that back, and used bricks are a cost too. */
    public function test_used_bricks_at_the_kilns_own_figure(): void
    {
        $this->yard(0);
        $this->takeOut(2000, 0);
        GoodsSettings::setWorth($this->business, 1000000);
        $this->spend(80000);
        $late = $this->spend(20000);
        $this->sorted(['one' => 10000]);
        $used = $this->useOwn(1000);
        $this->back($late);
        $this->assertSame(9000000, $this->state()['moved']);
        $this->back($used);
        $s = $this->state();
        $this->assertSame([8000000, 0, 8000000, 0], [$s['stock'], $s['sold'], $s['moved'], $s['profit']]);
    }

    /** Bricks of another kiln were bought into the same class; some go back, a cost is taken back, and the paper of the return is undone. */
    public function test_bought_bricks_that_went_back_to_the_seller(): void
    {
        $this->yard(0);
        $this->takeOut(2000, 0);
        $item = $this->class['one']->item;
        $store = (string) Stores::ensureDefault($this->business)->id;
        $ends = [];

        foreach ([false, true] as $real) {
            DB::beginTransaction();
            $this->spend(80000);
            $late = $real ? $this->spend(20000) : null;
            $this->sorted(['one' => 10000]);
            $bought = PurchaseBook::purchase($this->business, ['voucher_date' => '2027-01-15', 'store_id' => $store, 'lines' => [['item_id' => (string) $item->id, 'qty' => '2000', 'unit_id' => (string) $item->base_unit_id, 'rate' => '9']], 'pay_mode' => 'full', 'payments' => [['account_id' => $this->cash()]]], (string) $this->user->id);
            $line = $bought->lines()->where('line_kind', 'item')->firstOrFail();
            $return = PurchaseBook::purchaseReturn($this->business, $bought, ['voucher_date' => '2027-01-15', 'lines' => [(string) $line->id => ['qty' => '500']], 'refund_account_id' => $this->cash(), 'reason' => 'they were broken'], (string) $this->user->id);
            $late === null || $this->back($late);
            $this->back($return);
            $ends[] = $this->state();
            $this->back($bought);
            $ends[] = $this->state();
            DB::rollBack();
        }

        $this->assertSame($ends[0], $ends[2]);
        $this->assertSame($ends[1], $ends[3]);
        $this->assertSame([9800000, 0], [$ends[2]['stock'], $ends[2]['sold']]);
        $this->assertSame([8000000, 0], [$ends[3]['stock'], $ends[3]['sold']]);
    }

    public function test_goods_given_back_and_that_paper_undone_with_few_left(): void
    {
        $this->yard(0);
        $this->takeOut(2000, 0);
        $this->spend(80000);
        $late = $this->spend(20000);
        $this->sorted(['one' => 10000]);
        $sale = $this->sell(5000)->voucher;
        $this->back($late);
        $line = SalesBook::lines($sale, 'item')->first();
        $return = SalesService::createReturn($this->business, $sale, ['voucher_date' => '2027-01-15', 'return_reason' => 'other', 'lines' => [(string) $line->getKey() => ['qty' => (string) $line->qty, 'stock_location_id' => (string) $line->stock_location_id]], 'refunds' => [['account_id' => $this->cash(), 'amount' => '60000']]], (string) $this->user->id);
        $this->assertSame([8000000, 0], [$this->state()['stock'], $this->state()['sold']]);
        $this->sell(4990);
        $this->back(is_array($return) ? $return[0] : $return);
        $s = $this->state();
        $this->assertSame([8000, 7992000], [$s['stock'], $s['sold']]);
    }

    /** A second season sorts into the same class; the cost of each goes back in turn, papers of both days are undone. */
    public function test_two_seasons_in_one_class(): void
    {
        $this->yard(0);
        $this->takeOut(2000, 0);
        $first = $this->now;
        $lot = $this->lot;

        foreach ([[0, 1], [1, 0]] as $order) {
            $ends = [];

            foreach ([false, true] as $real) {
                DB::beginTransaction();
                [$this->now, $this->lot] = [$first, $lot];
                $this->spend(50000);
                $late = [$real ? $this->spend(20000) : null];
                $this->sorted(['one' => 10000]);
                $a = $this->paper('damage', 1000);
                Seasons::close($first->fresh(), 'the rain has begun');
                $this->now = $this->season('2027-28', '2027-01-02');
                $this->raw($this->now, 30000);
                $this->lot = $this->load($this->now, 20000);
                $this->takeOut(8000, 0);
                $this->spend(90000);
                $late[] = $real ? $this->spend(7000) : null;
                $this->sorted(['one' => 8000]);
                $b = $this->paper('damage', 700);
                $papers = [$a, $b];

                foreach ($order as $i) {
                    $late[$i] === null || $this->back($late[$i]);
                    Adjustments::reverse($papers[$i]->fresh(), 'they were good');
                    $this->state();
                }

                $ends[] = $this->state();
                DB::rollBack();
            }

            $this->assertSame($ends[0], $ends[1]);
            $this->assertSame([14000000, 0, 0], [$ends[1]['stock'], $ends[1]['sold'], $ends[1]['damage']]);
        }
    }
}
