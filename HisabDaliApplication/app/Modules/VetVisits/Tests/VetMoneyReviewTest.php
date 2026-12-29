<?php

namespace App\Modules\VetVisits\Tests;

use App\Models\Voucher;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVisits\Models\VetBill;
use App\Modules\VetVisits\Models\VetVisit;
use App\Modules\VetVisits\Support\VisitBills;
use App\Modules\VetVisits\Support\Visits;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M78.02, M78.04 Odd ways of a visit and its bill: pressed late, twice, taken back in between, days written afterwards. Added by hand (batch 45, review). */
class VetMoneyReviewTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpVet();
    }

    /** @param array<string, mixed> $more */
    private function bill(VetVisit $visit, array $more = []): VetBill
    {
        return VisitBills::write($visit, $more + ['form_key' => (string) Str::uuid(), 'fees' => [['kind' => 'clinic', 'qty' => '1', 'paisa' => 30000]], 'pay' => 'now'], $this->by());
    }

    private function reason(callable $do): string
    {
        try {
            DB::transaction($do);
        } catch (VetException $e) {
            return $e->reason;
        }

        return 'done';
    }

    public function test_the_way_is_charged_by_all_its_kilometres(): void
    {
        $this->fee('way', 20);
        $visit = $this->visit($this->animal(), ['place' => 'farm', 'km' => '10']);
        $this->assertSame('10', VisitBills::proposal($visit)['fees'][1]['qty']);
        $this->assertSame('10', VisitBills::proposal($visit->fresh())['fees'][1]['qty']);
        $this->assertSame('100', VisitBills::proposal($this->visit($this->animal(), ['place' => 'farm', 'km' => '100'])->fresh())['fees'][1]['qty']);
    }

    /** The page of a bill that was taken back since is sent once more (the button "back" of the browser): it must not say that the visit is billed. */
    public function test_an_old_form_after_its_bill_was_taken_back(): void
    {
        $visit = $this->visit($this->animal());
        $key = (string) Str::uuid();
        $bill = $this->bill($visit, ['form_key' => $key]);
        Vouchers::reverse($bill->voucher, 'ভুল লেখা হয়েছিল', $this->by());
        $this->assertSame('form', $this->reason(fn () => $this->bill($visit->refresh(), ['form_key' => $key])));
        $this->assertNull(VisitBills::of($visit));
        $this->assertSame(1, VisitBills::waiting($this->clinic)->count());

        // Nor is the bill of one visit an answer for another.
        $other = $this->visit($this->animal('করিম'));
        $new = (string) Str::uuid();
        $this->bill($visit, ['form_key' => $new]);
        $this->assertSame('form', $this->reason(fn () => $this->bill($other, ['form_key' => $new])));
    }

    /** Written on the 12th: he was there on the 11th. */
    public function test_a_booked_visit_that_is_written_a_day_later_keeps_the_day_that_was_typed(): void
    {
        $cow = $this->animal();
        $visit = $this->visit($cow, ['day' => '2027-01-15']);
        $this->assertSame('booked', $visit->state);
        $done = Visits::save($this->clinic, $visit, ['day' => '2027-01-11', 'place' => 'clinic', 'animals' => [(string) $cow->getKey()], 'done' => true], $this->by());
        $this->assertSame(['done', '2027-01-11'], [$done->state, $done->day->toDateString()]);

        // Pressed "done" without a word about the day: it is of today.
        $visit = $this->visit($cow, ['day' => '2027-01-15']);
        $this->assertSame('2027-01-12', Visits::step($visit, 'done')->day->toDateString());
    }

    public function test_the_other_animal_of_an_owner_does_not_hide_who_should_come_again(): void
    {
        $cow = $this->animal();
        $goat = $this->animal('রহিম মিয়া', ['species' => 'goat']);
        $visit = $this->visit($cow, ['day' => '2027-01-05', 'done' => true, 'come_on' => '2027-01-12']);
        $this->visit($goat, ['day' => '2027-01-08', 'done' => true]);
        $this->assertSame([(string) $visit->getKey()], Visits::comingAgain($this->clinic, '2027-01-05', '2027-01-12')->map(fn (VetVisit $v) => (string) $v->getKey())->all());
        $this->visit($cow);
        $this->assertCount(0, Visits::comingAgain($this->clinic, '2027-01-05', '2027-01-12'));
    }

    public function test_less_part_paid_one_line_back_and_then_everything_undone(): void
    {
        $visit = $this->visit($this->animal());
        $med = $this->medicine();
        // 300 + 3 × 100, 10 percent less = 540; 200 paid.
        $bill = $this->bill($visit, ['goods' => [['item_id' => (string) $med->getKey(), 'qty' => '3', 'paisa' => null]], 'discount_type' => 'percent', 'discount_value' => '10', 'pay' => 'part', 'amount' => '200']);
        $sum = fn () => array_slice(array_values(VisitBills::figures($this->clinic, [$visit])[(string) $visit->getKey()]), 2);
        $this->assertSame([54000, 20000, 34000], $sum());
        $line = SalesBook::lines($bill->voucher, 'item')->firstWhere('item_id', $med->getKey());
        $return = SalesService::createReturn($this->clinic, $bill->voucher, ['voucher_date' => '2027-01-12', 'return_reason' => 'other', 'lines' => [(string) $line->getKey() => ['qty' => '3', 'stock_location_id' => (string) $line->stock_location_id]]], $this->by());
        $this->assertSame([27000, 20000, 7000], $sum());
        $this->assertEqualsWithDelta(10.0, $this->inStore($med), 0.001);
        Vouchers::reverse(is_array($return) ? $return[0] : $return, 'ফেরত ভুল ছিল', $this->by());
        $this->assertSame([54000, 20000, 34000], $sum());
        Vouchers::reverse($bill->voucher->fresh(), 'বিল ভুল ছিল', $this->by());
        $this->assertSame([0.0, 0.0, 0.0, 0.0], array_map($this->ledger(...), ['4990', '1100', '5010', '1010']));
        $this->assertSame('done', $this->reason(fn () => Visits::cancel($visit->refresh())));
    }

    public function test_too_much_less_a_closed_time_and_more_than_there_is(): void
    {
        $visit = $this->visit($this->animal(), ['day' => '2027-01-10', 'done' => true]);
        $med = $this->medicine(qty: 2);
        $post = fn (array $more) => $this->from(route('panel.vet_visits.bill', $visit))->post(route('panel.vet_visits.bill.store', $visit), $more + ['form_key' => (string) Str::uuid(), 'pay' => 'now', 'fees' => [['kind' => 'clinic', 'qty' => '১', 'rate' => '৩০০']]]);
        $post(['discount_type' => 'percent', 'discount_value' => '১৫০'])->assertRedirect(route('panel.vet_visits.bill', $visit))->assertSessionHas('error');
        $post(['discount_type' => 'amount', 'discount_value' => '৩০১'])->assertRedirect(route('panel.vet_visits.bill', $visit))->assertSessionHas('error');
        $post(['goods' => [['item_id' => (string) $med->getKey(), 'qty' => '৩']]])->assertRedirect(route('panel.vet_visits.bill', $visit))->assertSessionHas('error');
        $this->assertSame([0, 'done'], [Voucher::query()->where('voucher_type', 'sale')->count(), $visit->refresh()->state]);
        $this->assertEqualsWithDelta(2.0, $this->inStore($med), 0.001);
    }

    public function test_goods_given_for_nothing_and_a_lot_that_was_named(): void
    {
        $visit = $this->visit($this->animal());
        $med = $this->medicine();
        $lot = (string) DB::table('lots')->where('item_id', $med->getKey())->value('id');
        $bill = $this->bill($visit, ['fees' => [], 'goods' => [['item_id' => (string) $med->getKey(), 'qty' => '2', 'paisa' => 0, 'lot_id' => $lot]]]);
        $this->assertSame(0, (int) $bill->voucher->total_paisa);
        $this->assertEqualsWithDelta(8.0, (float) DB::table('lots')->where('id', $lot)->value('qty_balance'), 0.001);
        $this->assertSame(-120.0, $this->ledger('5010'));
        $this->assertSame('billed', $this->reason(fn () => Visits::cancel($visit->refresh())));
    }
}
