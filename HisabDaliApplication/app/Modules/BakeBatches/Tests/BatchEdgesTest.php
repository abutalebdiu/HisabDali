<?php

namespace App\Modules\BakeBatches\Tests;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BakeBatches\Support\Batches;
use App\Modules\BakeGoods\Tests\BakeSetup;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M67.02 What was made is worth exactly what went in, also with odd paisa, an empty shelf and undoing in the wrong order: found by the review of money and stock. Added by hand (batch 40). */
class BatchEdgesTest extends TestCase
{
    use BakeSetup;
    use RefreshDatabase;

    private function assertWorth(): void
    {
        foreach (Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'bake_run')->with('lines')->get() as $v) {
            $side = fn (string $s) => (int) $v->lines->filter(fn (VoucherLine $l) => data_get($l->meta, 'side') === $s)->sum('amount_paisa');
            $this->assertSame($side('out'), $side('in'));
            $this->assertSame(0, (int) DB::table('stock_movements')->where('source_id', $v->getKey())->sum('total_cost_paisa'));
        }

        $this->assertBooksHoldTheStock();
    }

    public function test_every_paisa_of_the_materials_is_in_what_was_made(): void
    {
        $this->stock('flour', 3, 100);
        $this->stock('sugar', 7, 101);
        $this->stock('milk', 0.333, 10);
        $this->recipe('rasgulla', '99', ['flour' => ['1', 'kg'], 'sugar' => ['2.333', 'kg'], 'milk' => ['111', 'ml']]);
        $this->recipe('sandesh', '3', ['rasgulla' => ['7', 'piece'], 'flour' => ['1', 'kg']]);
        $one = $this->bake('rasgulla', 99);
        $this->bake('rasgulla', 99);
        $this->bake('sandesh', 3); // out of what the shop makes itself: the flour is all gone now
        $this->assertSame([0, 0], $this->held('flour'));
        $this->assertSame(21100, array_sum(array_map(fn (string $k) => $this->held($k)[1], array_keys($this->goods))));
        $this->assertWorth();

        // The first one is taken back when a part of it is in another good already.
        Batches::undo($one, 'Counted twice', (string) $this->user->id);
        $this->assertSame(21100, array_sum(array_map(fn (string $k) => $this->held($k)[1], array_keys($this->goods))));
        $this->assertBooksHoldTheStock();
    }

    public function test_a_shop_that_lets_its_stock_go_below_zero_keeps_books_and_stock_even(): void
    {
        $this->business->forceFill(['settings' => ['allow_negative_stock' => true] + (array) $this->business->settings])->save();
        $this->stock('flour', 2, 101);
        $this->recipe('rasgulla', '100', ['flour' => ['1.5', 'kg'], 'sugar' => ['1', 'kg']]);
        $one = $this->bake('rasgulla', 100);
        $two = $this->bake('rasgulla', 100);
        $this->assertSame(-1000, $this->held('flour')[0]);
        $this->assertWorth();
        Batches::undo($one, 'Counted twice', (string) $this->user->id);
        $this->assertBooksHoldTheStock();
        Vouchers::reverse($two->voucher, 'Counted twice', (string) $this->user->id);
        $this->assertFalse($two->fresh()->isDone());
        $this->assertSame([0, 0], $this->held('rasgulla'));
        $this->assertBooksHoldTheStock();
    }
}
