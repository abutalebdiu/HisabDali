<?php

namespace App\Modules\FishProfit\Tests;

use App\Modules\FishDaily\Support\BeforeFish;
use App\Modules\FishDaily\Support\PondCosts;
use App\Modules\FishProfit\Support\FarmProfit;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M85.06 Edges of the money of a cycle: fish sold without a weight, a cost of two ponds, and papers taken back that were said to be for a cycle. Added by hand (batch 48, review). */
class ProfitEdgeTest extends TestCase
{
    use ProfitSetup;
    use RefreshDatabase;

    private function adds(): void
    {
        $farm = FarmProfit::of($this->business);
        $this->assertSame(ProfitService::totals((string) $this->business->id, '2026-01-01', '2026-12-22')['expense'], array_sum(array_column($farm->books, 'cost')));
        $this->assertGreaterThanOrEqual(0, $farm->books['ponds']['cost']);
    }

    public function test_a_cost_of_two_ponds_is_for_the_cycle_of_one_with_its_own_part_only(): void
    {
        [$x, $y] = [$this->water('ক', 10), $this->water('খ', 23)];
        // 100.01 taka on 10 and 23 decimals before the fish came.
        $v = PondCosts::write($this->business, ['form_key' => $this->k(), 'done_on' => '2026-11-20', 'kind' => 'power', 'cost_paisa' => 10001, 'ponds' => [(string) $x->id, (string) $y->id], 'how' => 'size', 'pay' => 'now', 'payment_account_id' => $this->account('1010')], $this->me());
        [$a, $b] = [$this->began($x, '2026-12-01', [['name' => 'রুই', 'heads' => 100, 'kg' => 1, 'amount_paisa' => 5000]]), $this->began($y, '2026-12-01', [['name' => 'রুই', 'heads' => 100, 'kg' => 1, 'amount_paisa' => 5000]])];
        BeforeFish::say($a, [], [(string) $v->id], $this->me());
        BeforeFish::say($a, [], [(string) $v->id], $this->me());
        $one = $this->cycleOf($a)['extras']['linked']['paisa'];
        $this->assertNull($this->cycleOf($b)['extras']['linked']);
        $this->adds();
        BeforeFish::join($b, $this->me());
        $this->assertSame(10001, $one + $this->cycleOf($b)['extras']['linked']['paisa']);
        $this->assertSame(0, FarmProfit::of($this->business)->books['ponds']['cost']);
        $this->adds();
        // Taken back on the page of vouchers: gone from both.
        Vouchers::reverse($v, 'ভুল লেখা হয়েছে', $this->me());
        $this->assertSame([5000, 5000], [$this->cycleOf($a)['cost'], $this->cycleOf($b)['cost']]);
        $this->adds();
    }

    public function test_fish_sold_without_a_weight_have_no_price_of_a_kilo(): void
    {
        $a = $this->began($this->water('ক', 10), '2026-12-01', [['name' => 'রুই', 'heads' => 1000, 'kg' => 10, 'amount_paisa' => 5000]]);
        $this->harvest('retail', '2026-12-10', [$this->out($a, 'রুই', '100', 500, ['rate_paisa' => 20000, 'rate_by' => 'kg'])]);
        $this->assertSame(20000, $this->cycleOf($a)['price']);
        Trades::write($this->business, $a->fresh(['unit', 'operation', 'kinds']), ['form_key' => $this->k(), 'done_on' => '2026-12-11', 'kind' => 'sale', 'what' => 'heads', 'pay' => 'now', 'payment_account_id' => $this->account('1010'),
            'lines' => [['kind_id' => $this->kind($a, 'রুই'), 'heads' => 50, 'qty' => null, 'amount_paisa' => 500000]]], $this->me());
        $r = $this->cycleOf($a);
        $this->assertSame([2500000, null, null], [$r['income'], $r['per_kg'], $r['price']]);
    }
}
