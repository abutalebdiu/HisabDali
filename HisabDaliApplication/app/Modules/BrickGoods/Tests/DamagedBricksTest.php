<?php

namespace App\Modules\BrickGoods\Tests;

use App\Models\Voucher;
use App\Modules\BrickCosts\Support\Costs;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickSales\Models\BrickSale;
use App\Modules\BrickSales\Support\BrickSales;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\CoreReports\Support\StockReport;
use App\Modules\Items\Support\ItemBook;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Costing;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.04 Bricks written off or counted, a cost of their season taken back, and then the paper of the stock too: in whatever order, the books stand as if none of it had been written. Added by hand (batch 45). */
class DamagedBricksTest extends TestCase
{
    use BrickYard, RefreshDatabase;

    /** 10,000 good bricks and no cost yet. */
    private function kiln(): void
    {
        $this->yard(0);
        $this->takeOut(2000, 0);
    }

    private function spend(int $taka): Voucher
    {
        return Costs::write($this->business, $this->now, ['kind' => 'coal', 'paisa' => $taka * 100, 'day' => '2027-01-12', 'pay' => 'now', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], (string) $this->user->id);
    }

    private function back(Voucher $v): void
    {
        Vouchers::reverse($v->fresh(), 'written by mistake', (string) $this->user->id);
    }

    /** @param array<string, mixed> $more */
    private function paper(string $kind, int $n, string $grade = 'one', array $more = []): StockEntry
    {
        $item = $this->class[$grade]->item;

        return Adjustments::create($this->business, $kind, $more + ['item_id' => (string) $item->id, 'store_id' => (string) Stores::ensureDefault($this->business)->id, 'qty' => (string) $n, 'unit_id' => (string) $item->base_unit_id, 'reason' => 'the rain came in', 'date' => '2027-01-15']);
    }

    private function undo(StockEntry $entry): void
    {
        Adjustments::reverse($entry->fresh(), 'they were good');
    }

    private function sell(int $n, string $grade = 'one'): BrickSale
    {
        return BrickSales::write($this->business, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-15', 'pay' => 'now', 'rows' => [(string) $this->class[$grade]->id => ['pieces' => $n, 'rate' => '12000']]], (string) $this->user->id);
    }

    /** @return array<string, mixed> in paisa */
    private function state(): array
    {
        $stock = $this->net('1210') + $this->net('1200') + $this->net('1220');
        $this->assertSame([], Costing::reconcile($this->business), 'the stock is what the ledger says');
        $this->assertSame($stock, (int) array_sum(array_column(StockReport::items($this->business, '2027-01-16'), 'value')), 'the stock report too');
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->business->id)->selectRaw('sum(debit) - sum(credit) as n')->value('n'));
        $this->assertSame(-$this->net('5901'), KilnCosts::season($this->business, $this->now)['moved']);

        return ['stock' => $stock, 'sold' => $this->net('5010'), 'damage' => $this->net('5230'), 'count' => $this->net('5910'), 'moved' => -$this->net('5901'), 'profit' => ProfitService::totals((string) $this->business->id, '2027-01-01', '2027-01-31')['profit'],
            'classes' => array_map(fn (string $g) => (int) ($this->class[$g]->item->fresh()->stockCost?->value_paisa ?? 0), ['one', 'two'])];
    }

    /** $do with the cost written and taken back leaves what it leaves when that cost never was. $do gets a closure that writes it (or not) and one that takes it back. @return array<string, mixed> */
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

    public function test_damage_then_the_cost_then_the_damage_taken_back(): void
    {
        $this->kiln();
        $this->spend(80000);
        $late = $this->spend(20000);
        $this->sorted(['one' => 10000]);
        $gone = $this->paper('damage', 1000);
        $this->back($late);
        // The share of the damaged bricks lies on 5010: together they cost 8,000.
        $s = $this->state();
        $this->assertSame([7200000, -200000, 1000000, 8000000, -800000], [$s['stock'], $s['sold'], $s['damage'], $s['moved'], $s['profit']]);
        $this->undo($gone);
        $s = $this->state();
        $this->assertSame(['stock' => 8000000, 'sold' => 0, 'damage' => 0, 'count' => 0, 'moved' => 8000000, 'profit' => 0, 'classes' => [8000000, 0]], $s);

        // One voucher of today that names the paper; its page opens.
        $right = Voucher::query()->ofType('brick_worth')->orderByDesc('journal_entry_id')->first();
        $this->assertSame([2, 200000, (string) $gone->id], [Voucher::query()->ofType('brick_worth')->count(), (int) $right->total_paisa, $right->metaValue('brick_worth.of')]);
        $this->assertStringContainsString($gone->number, (string) $right->notes);
        $this->cleanYard($this->get(route('panel.vouchers.show', $right)));

        // Not a second time.
        try {
            $this->undo($gone);
            $this->fail('undone twice');
        } catch (StockException $e) {
            $this->assertSame(StockException::ALREADY_REVERSED, $e->reason);
        }
        $this->assertSame($s, $this->state());

        // All bricks sold: what they cost is the season, nothing is left behind.
        $this->sell(10000);
        $s = $this->state();
        $this->assertSame([0, 8000000, 0], [$s['stock'], $s['sold'], $s['damage']]);
    }

    public function test_the_page_of_the_paper_and_the_other_order(): void
    {
        $this->kiln();
        $s = $this->asIfNever(function ($cost, $back) {
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 10000]);
            $gone = $this->paper('damage', 1000);
            $back();
            $this->post(route('panel.stock.paper_reverse', $gone), ['reason' => 'they were good'])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertTrue($gone->fresh()->isReversed());
        });
        $this->assertSame([8000000, 0, 0], [$s['stock'], $s['sold'], $s['damage']]);
        // First the damage, then the cost: nothing more to put right than the cost.
        $s = $this->asIfNever(function ($cost, $back) {
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 10000]);
            $this->undo($this->paper('damage', 1000));
            $back();
        });
        $this->assertSame([8000000, 0, 0], [$s['stock'], $s['sold'], $s['damage']]);
    }

    public function test_two_papers_a_sale_and_one_from_after(): void
    {
        $this->kiln();
        $s = $this->asIfNever(function ($cost, $back) {
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 10000]);
            $one = $this->paper('damage', 1000);
            $sale = $this->sell(4000);
            $two = $this->paper('adjust_out', 500);
            $back();
            $late = $this->paper('damage', 700);
            $this->undo($two);
            $this->undo($late);
            $this->undo($one);
            Vouchers::reverse($sale->voucher, 'they did not come', (string) $this->user->id);
        });
        $this->assertSame([8000000, 0, 0, 0], [$s['stock'], $s['sold'], $s['damage'], $s['count']]);

        // Everything is gone but the damaged ones, and one of two papers stays.
        $this->spend(80000);
        $late = $this->spend(20000);
        $this->sorted(['one' => 10000]);
        $one = $this->paper('damage', 1000);
        $two = $this->paper('damage', 2000);
        $this->sell(7000);
        $this->back($late);
        $this->undo($one);
        $s = $this->state();
        $this->assertSame([800000, 8000000 - 800000, 8000000], [$s['stock'], $s['sold'] + $s['damage'], $s['moved']]);
        $this->undo($two);
        $s = $this->state();
        $this->assertSame([2400000, 5600000, 0], [$s['stock'], $s['sold'], $s['damage']]);
    }

    public function test_counted_less_and_more_and_moved_to_another_store(): void
    {
        $this->kiln();
        $s = $this->asIfNever(function ($cost, $back) {
            $this->spend(80000);
            $cost(20000);
            $this->sorted(['one' => 10000]);
            $less = $this->paper('count', 9400);
            $far = new StockLocation(['name' => 'Second yard', 'kind' => 'own_store']);
            $far->forceFill(['business_id' => $this->business->id])->save();
            $moved = $this->paper('transfer', 3000, 'one', ['to_store_id' => (string) $far->id]);
            $back();
            $this->undo($moved);
            $this->undo($less);
        });
        $this->assertSame([8000000, 0, 0], [$s['stock'], $s['sold'], $s['count']]);

        // Found 1,000 more, sold all but a few: the paper goes, and the few are worth what they should be.
        foreach ([4000, 9950] as $sold) {
            $s = $this->asIfNever(function ($cost, $back) use ($sold) {
                $this->spend(80000);
                $cost(20000);
                $this->sorted(['one' => 10000]);
                $more = $this->paper('count', 11000);
                $this->sell($sold);
                $back();
                $this->undo($more);
            });
            $this->assertSame([800 * (10000 - $sold), 800 * $sold, 0], [$s['stock'], $s['sold'], $s['count']]);
        }
    }

    public function test_odd_sums_two_classes_and_a_sorting_that_goes(): void
    {
        $this->kiln();
        $s = $this->asIfNever(function ($cost, $back) {
            $this->spend(33333);
            $cost(7777);
            $first = $this->sorted(['one' => 1111, 'two' => 777]);
            $this->sorted(['one' => 3001, 'two' => 13]);
            $a = $this->paper('damage', 101);
            $b = $this->paper('adjust_out', 11, 'two');
            $this->undo($a);
            $c = $this->paper('damage', 303);
            $back();
            Sortings::undo($first->fresh(), 'wrong class', (string) $this->user->id);
            $this->undo($c);
            $this->undo($b);
        });
        $this->assertSame([0, 0, 0], [$s['sold'], $s['damage'], $s['count']]);
        $this->assertSame($s['stock'], $s['moved']);
    }

    public function test_after_the_season_is_closed(): void
    {
        $this->kiln();
        $this->spend(80000);
        $late = $this->spend(20000);
        $this->sorted(['one' => 10000]);
        $gone = $this->paper('damage', 1000);
        $this->back($late);
        Seasons::close($this->now->fresh(), 'the rain has begun');
        $this->undo($gone);
        $s = $this->state();
        $this->assertSame([8000000, 0, 0, 0], [$s['stock'], $s['sold'], $s['damage'], $s['profit']]);
    }

    /** Papers of the stock, sales and sortings in any order, with the cost or without it; the end is always the same to the paisa. */
    public function test_long_odd_stories(): void
    {
        $this->kiln();

        // Some 85 numbers were tried when this was written.
        foreach ([3, 8] as $seed) {
            $this->asIfNever(fn ($cost, $back) => $this->story($seed, $cost, $back));
        }
    }

    private function story(int $seed, \Closure $cost, \Closure $back): void
    {
        mt_srand($seed);
        $this->spend(mt_rand(20000, 90000));
        $cost(mt_rand(1000, 30000));
        $n = mt_rand(1000, 5000);
        $this->sorted(['one' => $n]);
        [$left, $open, $papers, $sales, $end] = [$n, 10000 - $n, [], [], mt_rand(4, 9)];

        for ($i = 0; $i < 13; $i++) {
            $i !== $end || $back();
            $n = mt_rand(1, 1500);
            $do = mt_rand(0, 9);

            if ($do === 0 && $open >= $n) {
                $this->sorted(['one' => $n]);
                [$left, $open] = [$left + $n, $open - $n];
            } elseif ($do <= 2 && $left >= $n) {
                $sales[] = [$this->sell($n)->voucher, $n];
                $left -= $n;
            } elseif ($do === 3 && $sales !== []) {
                [$v, $n] = array_pop($sales);
                $this->back($v);
                $left += $n;
            } elseif ($do >= 4 && $do <= 6) {
                $kind = ['damage', 'adjust_out', 'adjust_in'][$do - 4];
                $n = $kind === 'adjust_in' ? $n : min($n, $left);

                // Counted more while nothing is there comes in at the last known cost.
                if ($n > 0 && $left > 0) {
                    $papers[] = [$this->paper($kind, $n), $kind === 'adjust_in' ? -$n : $n];
                    $left += $kind === 'adjust_in' ? $n : -$n;
                }
            } elseif ($papers !== []) {
                $k = array_rand($papers);

                if ($left + $papers[$k][1] >= 0) {
                    $this->undo($papers[$k][0]);
                    $left += $papers[$k][1];
                    unset($papers[$k]);
                }
            }

            $this->state();
        }

        // In the end everything but the sortings is taken back, what leaves the store last.
        foreach ($sales as [$v]) {
            $this->back($v);
        }

        usort($papers, fn (array $a, array $b) => $b[1] <=> $a[1]);
        array_map(fn (array $p) => $this->undo($p[0]), $papers);
        $s = $this->state();
        $this->assertSame([$s['moved'], 0, 0, 0], [$s['stock'], $s['sold'], $s['damage'], $s['count']], "seed $seed");
    }

    public function test_who_has_no_bricks_is_done_with_one_look(): void
    {
        $this->yard(0);
        $brick = $this->class['one']->item;
        $item = ItemBook::create(['item_type' => 'goods', 'name' => 'Rope', 'category_id' => $brick->category_id, 'base_unit_id' => (string) $brick->base_unit_id, 'track_stock' => true, 'buy_price' => '10', 'sell_price' => '0', 'opening_qty' => '10', 'opening_rate' => '10']);
        $entry = Adjustments::create($this->business, 'damage', ['item_id' => (string) $item->id, 'store_id' => (string) Stores::ensureDefault($this->business)->id, 'qty' => '2', 'unit_id' => (string) $item->base_unit_id, 'reason' => 'it is torn', 'date' => '2027-01-15']);
        DB::enableQueryLog();
        $this->undo($entry);
        $asked = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_contains($q, 'brick_'));
        DB::disableQueryLog();
        $this->assertCount(2, $asked, implode("\n", $asked));
        $this->assertSame(0, $this->net('5230'));
    }
}
