<?php

namespace App\Modules\WorkWages\Tests;

use App\Modules\FactoryCosts\Support\ProductCosts;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Rates;
use App\Modules\WorkWages\Support\WageBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M70.03 Nobody is paid twice or not at all for the same day, and every page says the same sum for the wages of an order. Added by hand (batch 42). */
class WorkWageBooksTest extends TestCase
{
    use RefreshDatabase;
    use WorkSetup;

    public function test_a_day_wage_that_is_written_late_has_the_pieces_of_these_days_in_it(): void
    {
        $this->rate(5);
        $before = $this->work($this->karim, ['day' => '2027-01-11']);
        $piece = $this->work($this->karim, ['day' => '2027-01-13']);
        $other = $this->work($this->rahim, ['day' => '2027-01-13']);
        $this->came($this->karim, ['2027-01-13' => 'present']);
        $day = fn (int $taka, string $from) => $this->rate($taka, null, ['basis' => 'day', 'party_id' => (string) $this->karim->id, 'starts_on' => $from]);
        $day(500, '2027-01-12');
        $this->assertSame([5000, 0, 5000], [$before->fresh()->amount_paisa, $piece->fresh()->amount_paisa, $other->fresh()->amount_paisa]);
        $this->reckon([$this->karim]);
        $this->assertSame(550_00, $this->owedTo($this->karim));
        $this->booksAgree();

        // By the piece again from the 14th, said a little late.
        $late = $this->work($this->karim, ['day' => '2027-01-14']);
        $this->assertSame(0, $late->amount_paisa);
        $day(0, '2027-01-14');
        $this->assertSame(5000, $late->fresh()->amount_paisa);
        $this->assertSame(0, $piece->fresh()->amount_paisa);
    }

    public function test_a_piece_rate_of_his_own_counts_beside_the_day_from_its_first_day(): void
    {
        $this->rate(500, null, ['basis' => 'day', 'party_id' => (string) $this->karim->id]);
        $piece = $this->work($this->karim, ['step' => 'Packing']);
        $rate = $this->rate(1, '1', ['party_id' => (string) $this->karim->id, 'step' => 'Packing']);
        $this->assertSame(1000, $piece->fresh()->amount_paisa);
        Rates::delete($rate);
        $this->assertSame(0, $piece->fresh()->amount_paisa);
    }

    public function test_more_or_less_by_hand_for_one_order_is_a_cost_of_this_order_on_every_page(): void
    {
        $order = $this->order('bucket', 100);
        $this->make($order, 40, 0, [], '2027-01-12');
        $this->rate(2);
        $this->work($this->karim, ['operation_id' => (string) $order->operation_id, 'item_id' => $this->goods['bucket'], 'qty' => '40', 'day' => '2027-01-12']);
        $this->reckon([$this->karim], ['less' => 1500, 'less_words' => 'ten were bent']);
        $op = (string) $order->operation_id;
        $books = Entries::byOperation($this->business, [$op])[$op]['reckoned'];
        $this->assertSame(65_00, $books);
        $this->assertSame($books, ProductCosts::order($this->business, $order->fresh())['wages']);
        $report = ProductCosts::report($this->business);
        $this->assertSame([$books, 0], [$report['products'][0]['wages'], $report['common']['hand']]);
        $this->assertSame(65_00, WageBook::owedTo((string) $this->business->id, 'factory', (string) $this->karim->id));
        // By the day of the reckoning, as the wages by hand always were.
        $this->assertSame([80_00, 0], [($r = ProductCosts::report($this->business, '2027-01-01', '2027-01-13'))['products'][0]['wages'], $r['common']['hand']]);
    }
}
