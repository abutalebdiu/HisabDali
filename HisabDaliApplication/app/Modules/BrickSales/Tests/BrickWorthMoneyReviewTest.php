<?php

namespace App\Modules\BrickSales\Tests;

use App\Models\Voucher;
use App\Modules\BrickCosts\Support\Costs;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickGoods\Models\BrickSorting;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickGoods\Tests\BrickYard;
use App\Modules\BrickSales\Support\BrickSales;
use App\Modules\CoreReports\Support\StockReport;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Costing;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.04 Review of the money: long odd orders of sorting, selling, giving back, taking back; the books are the same as if the cost had never been written. Added by hand (batch 44). */
class BrickWorthMoneyReviewTest extends TestCase
{
    use BrickYard, RefreshDatabase;

    private string $main;

    private string $far;

    private function spend(int $paisa): Voucher
    {
        return Costs::write($this->business, $this->now, ['kind' => 'coal', 'paisa' => $paisa, 'day' => '2027-01-12', 'pay' => 'now', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], (string) $this->user->id);
    }

    private function back(Voucher $v): void
    {
        Vouchers::reverse($v->fresh(), 'written by mistake', (string) $this->user->id);
    }

    private function mend(Voucher $v, int $less): void
    {
        if ($less === 0) {
            $this->back($v);

            return;
        }

        // First a slip of the pen, then the right sum.
        foreach ([intdiv((int) $v->total_paisa + $less, 2), $less] as $paisa) {
            $line = ['account_id' => (string) $v->fresh()->lines->firstWhere('line_kind', 'account')->account_id, 'amount_paisa' => $paisa];
            $v = Vouchers::correct($v->fresh(), 'a slip of the pen', ...[...CategoryVouchers::build('expense', ['voucher_date' => '2027-01-12', 'operation_id' => (string) $this->now->operation_id, 'lines' => [$line], 'payments' => [['account_id' => $this->cash(), 'amount_paisa' => $paisa]]]), (string) $this->user->id]);
        }
    }

    private function sell(string $grade, int $n, ?string $store = null): Voucher
    {
        return BrickSales::write($this->business, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-15', 'pay' => 'now', 'store' => $store, 'rows' => [(string) $this->class[$grade]->id => ['pieces' => $n, 'rate' => '12000']]], (string) $this->user->id)->voucher;
    }

    private function giveBack(Voucher $sale, int $n): Voucher
    {
        $line = $sale->lines()->where('line_kind', 'item')->first();

        return SalesService::createReturn($this->business, $sale->fresh(), ['voucher_date' => '2027-01-16', 'return_reason' => 'they were broken', 'lines' => [(string) $line->id => ['qty' => (string) ($n * (float) $line->qty / (float) $line->qty_base)]], 'refunds' => [['account_id' => $this->cash(), 'amount' => (string) ($n * 12)]]], (string) $this->user->id);
    }

    /** @return array<string, int> */
    private function state(string $where): array
    {
        $stock = $this->net('1210') + $this->net('1200') + $this->net('1220');
        $f = KilnCosts::season($this->business, $this->now);
        $this->assertSame([], Costing::reconcile($this->business), $where);
        $this->assertSame($stock, (int) array_sum(array_column(StockReport::items($this->business, '2027-01-16'), 'value')), $where);
        $this->assertLessThanOrEqual(max(0, $f['total']), $f['moved'], $where);
        $out = ['stock' => $stock, 'sold' => $this->net('5010') + $this->net('5910') + $this->net('5230'), 'total' => $f['total'], 'moved' => $f['moved'], 'profit' => ProfitService::totals((string) $this->business->id, '2027-01-01', '2027-01-31')['profit']];

        foreach (['one', 'two'] as $g) {
            $c = $this->class[$g]->item->fresh()->stockCost;
            $out['q_'.$g] = (int) ($c?->qty_on_hand ?? 0);
            $out[$g] = (int) ($c?->value_paisa ?? 0);
        }

        return $out;
    }

    /** One story by its number, with the cost or without it. @return array<string, int> */
    private function story(int $seed, bool $real): array
    {
        mt_srand($seed);
        $log = [];
        $left = $far = ['one' => 0, 'two' => 0];
        $open = 10000;
        $sales = $returns = $sorts = $others = [];
        $extra = null;
        $less = 0;
        $gone = false;
        $this->spend(mt_rand(2000000, 9000000));
        $when = mt_rand(0, 2);
        $steps = 14;

        for ($i = 0; $i < $steps; $i++) {
            if ($i === $when) {
                $p = mt_rand(100000, 3000000);
                $log[] = "extra $p";
                $less = $seed % 2 === 0 ? 0 : mt_rand(1, $p); // odd ones: put right to less, not taken back
                $extra = $real ? $this->spend($p) : ($less > 0 ? $this->spend($less) : null);
            }

            if ($i > $when + 3 && ! $gone && mt_rand(0, 3) === 0) {
                $gone = true;
                $log[] = "extra back, $less of it stays";
                $real && $this->mend($extra, $less);
            }

            $g = mt_rand(0, 2) ? 'one' : 'two';
            $n = mt_rand(1, 3000);
            $do = mt_rand(0, 12);

            if ($sorts === [] || $do <= 2) {
                $n = min($n, $open);
                $n > 0 && ($log[] = "sort $g $n") && ($sorts[] = [$this->sorted([$g => $n]), $g, $n]) && ($left[$g] += $n) | ($open -= $n);
            } elseif ($do <= 5) {
                $n = min($n, $left[$g]);
                $n > 0 && ($log[] = "sell $g $n") && ($sales[] = [$this->sell($g, $n), $g, $n]) && $left[$g] -= $n;
            } elseif ($do === 6 && $sales !== []) {
                $k = array_rand($sales);
                [$v, $g, $n] = $sales[$k];
                $log[] = "sale back $g $n";
                $this->back($v);
                $left[$g] += $n;
                unset($sales[$k]);
            } elseif ($do === 7 && $sales !== []) {
                $k = array_rand($sales);
                [$v, $g, $n] = $sales[$k];
                $m = mt_rand(1, $n);
                $log[] = "return $g $m";
                $returns[] = [$this->giveBack($v, $m), $g, $m];
                $left[$g] += $m;
                unset($sales[$k]);
            } elseif ($do === 8 && $returns !== [] && mt_rand(0, 1)) {
                $k = array_rand($returns);
                [$v, $g, $n] = $returns[$k];

                if ($left[$g] >= $n) {
                    $log[] = "return back $g $n";
                    $this->back($v);
                    $left[$g] -= $n;
                    unset($returns[$k]);
                }
            } elseif ($do === 8) {
                $p = mt_rand(1000, 900000);
                $log[] = "other cost $p";
                $others[] = $this->spend($p);
            } elseif ($do === 9 && mt_rand(0, 1) && $others !== []) {
                $log[] = 'other cost back';
                $this->back(array_pop($others));
            } elseif ($do === 9) {
                $k = array_rand($sorts);
                [$s, $g, $n] = $sorts[$k];

                if ($left[$g] >= $n && count($sorts) > 1) {
                    $log[] = "sorting back $g $n";
                    Sortings::undo($s->fresh(), 'wrong class', (string) $this->user->id);
                    $left[$g] -= $n;
                    $open += $n;
                    unset($sorts[$k]);
                }
            }

            if ($do >= 10 && $sorts !== []) {
                $n = min($n, $left[$g]);
                $paper = fn (string $kind, int $n, string $from, ?string $to = null) => Adjustments::create($this->business, $kind, ['item_id' => (string) $this->class[$g]->item_id, 'store_id' => $from, 'to_store_id' => $to, 'qty' => (string) $n, 'unit_id' => (string) $this->class[$g]->item->base_unit_id, 'reason' => 'carried over', 'date' => '2027-01-15'], userId: (string) $this->user->id);

                if ($n > 0 && $do === 12) {
                    $log[] = "damage $g $n";
                    $paper('damage', $n, $this->main);
                    $left[$g] -= $n;
                } elseif ($n > 0 && $do === 11 && $far[$g] === 0) {
                    $log[] = "carry $g $n";
                    $paper('transfer', $n, $this->main, $this->far);
                    [$left[$g], $far[$g]] = [$left[$g] - $n, $n];
                } elseif ($far[$g] > 0) {
                    $log[] = "back from far $g";
                    $paper('transfer', $far[$g], $this->far, $this->main);
                    [$left[$g], $far[$g]] = [$left[$g] + $far[$g], 0];
                }
            }

            $this->state("seed $seed: ".implode('; ', $log));
        }

        if (! $gone) {
            $log[] = "extra back, $less of it stays";
            $real && $this->mend($extra, $less);
        }

        return $this->state("seed $seed: ".implode('; ', $log));
    }

    /** The kiln with 10,000 good bricks, a second store and no cost yet. */
    private function kiln(): void
    {
        $this->yard(0);
        $this->takeOut(2000, 0);
        $this->main = (string) Stores::ensureDefault($this->business)->getKey();
        $far = new StockLocation(['name' => 'By the road', 'kind' => 'own_store']);
        $far->forceFill(['business_id' => $this->business->id])->save();
        $this->far = (string) $far->getKey();
    }

    /** @param \Closure(bool): array<string, int> $do what is there at the end, with the cost (true) or without it */
    private function same(\Closure $do): array
    {
        $states = [];

        foreach ([false, true] as $real) {
            DB::beginTransaction();
            $states[] = $do($real);
            DB::rollBack();
        }

        $this->assertSame($states[0], $states[1]);

        return $states[1];
    }

    public function test_a_sorting_that_goes_when_few_bricks_are_left_beside_it(): void
    {
        $this->kiln();
        $s = $this->same(function (bool $real) {
            $this->spend(6000000);
            $extra = $real ? $this->spend(3000000) : null;
            $first = $this->sorted(['one' => 3000]);
            $this->sorted(['one' => 3000]);
            $this->sell('one', 2900);
            $real && $this->back($extra);
            Sortings::undo($first->fresh(), 'wrong class', (string) $this->user->id);

            return $this->state('few left');
        });
        // 100 bricks of ৳6.
        $this->assertSame([60000, 1740000], [$s['stock'], $s['sold']]);
    }

    public function test_bricks_sold_while_a_sorting_lay_there_that_was_taken_back(): void
    {
        $this->kiln();
        $s = $this->same(function (bool $real) {
            $this->spend(4000000);
            $this->sorted(['one' => 3000]);
            $extra = $real ? $this->spend(2000000) : null;
            $second = $this->sorted(['one' => 3000]);
            $this->sell('one', 1000);
            Sortings::undo($second->fresh(), 'wrong class', (string) $this->user->id);
            $real && $this->back($extra);

            return $this->state('sold meanwhile');
        });
        $this->assertSame([800000, 400000, 1200000], [$s['stock'], $s['sold'], $s['moved']]);
    }

    public function test_long_odd_stories(): void
    {
        $this->kiln();

        // An even number takes the cost back, an odd one puts it right to less; some 80 numbers were tried when this was written.
        foreach ([18, 23] as $seed) {
            $this->same(fn (bool $real) => $this->story($seed, $real));
        }
    }
}
