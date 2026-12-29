<?php

namespace App\Modules\BakeOrders\Tests;

use App\Models\Voucher;
use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\BakeOrders\Support\BakeOrders;
use App\Modules\BakeOrders\Support\OrderBook;
use App\Modules\BakeOrders\Support\OrderMoney;
use App\Modules\Parties\Models\Party;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67.03 From the telephone to the last box, and orders that are called off. Added by hand (batch 40). */
class BakeOrdersTest extends TestCase
{
    use OrderSetup;
    use RefreshDatabase;

    public function test_an_order_is_an_ordinary_sales_order_with_its_advance_and_the_event_beside_it(): void
    {
        $order = $this->order(['paid' => '5000', 'given_how' => 'take', 'place' => 'House 7, Lake Road', 'carry' => '300', 'cake_words' => 'Happy day', 'discount_value' => '5']);
        $q = $order->quotation;
        // 100 x 20 + 10 x 600 = 8000 less 5% = 7600; the carriage has no discount.
        $this->assertSame([Quotation::ORDERED, 830000, 40000, 790000], [$q->status, (int) $q->subtotal_paisa, (int) $q->discount_paisa, (int) $q->total_paisa]);
        $of = $this->of($order);
        $this->assertSame(['new', false, true, 790000, 500000, 290000, 500000], [$of['state'], $of['late'], $of['soon'], $of['total'], $of['paid'], $of['due'], $of['free']]);
        // The advance stands on the account of the customer, it is no income.
        $this->assertSame([-500000, 0], [$this->owes($order), $this->net('4010')]);
        // The place and the words are never readable in the table, nor told in the log.
        $row = DB::table('bake_orders')->first();
        $this->assertStringNotContainsString('Lake Road', $row->place.json_encode(DB::table('audit_logs')->get()));
        $this->assertStringNotContainsString('Happy', (string) $row->cake_words);
        $this->assertSame(['House 7, Lake Road', 'Happy day'], [$order->fresh()->place, $order->fresh()->cake_words]);
    }

    public function test_a_form_sent_twice_is_one_order_and_a_name_alone_that_is_there_is_asked_about(): void
    {
        $key = (string) Str::uuid();
        $one = $this->order(['form_key' => $key, 'paid' => '100']);
        $this->assertSame((string) $one->id, (string) $this->order(['form_key' => $key, 'paid' => '100'])->id);
        $this->assertSame([1, 1], [BakeOrder::query()->count(), Voucher::query()->where('voucher_type', 'collection')->count()]);
        $this->assertSame('same_name', $this->refused(fn () => $this->order(['party_mobile' => null])));
        // The same mobile is the same customer, whatever the name.
        $two = $this->order(['party_name' => 'K. Uddin']);
        $this->assertSame([(string) $one->quotation->party_id, 1], [(string) $two->quotation->party_id, Party::query()->where('mobile', '+8801712345678')->count()]);
        $this->assertSame('no_lines', $this->refused(fn () => $this->order(['lines' => []])));
        $this->assertSame('paid_over', $this->refused(fn () => $this->order(['paid' => '8001'])));
    }

    public function test_goods_go_out_by_parts_the_advance_is_set_against_the_bills_and_the_rest_is_owed(): void
    {
        $order = $this->order(['paid' => '3000', 'given_how' => 'take', 'place' => 'x', 'carry' => '200']);
        // Half of the sweets first, with the carriage: 50 x 20 + 200 = 1200, all of it from the advance.
        $this->hand($order, ['rasgulla' => '50']);
        $of = $this->of($order);
        $this->assertSame(['part', 120000, 820000, 300000, 520000, 180000], [$of['state'], $of['billed'], $of['total'], $of['paid'], $of['due'], $of['free']]);
        $this->assertSame([150000, -180000], [$this->held('rasgulla')[0], $this->owes($order)]);

        // The rest, 2000 paid now, the rest is owed.
        $this->hand($order, ['rasgulla' => '50', 'sandesh' => '10'], ['paid' => '2000']);
        $of = $this->of($order);
        $this->assertSame(['done', 820000, 820000, 500000, 320000, 0], [$of['state'], $of['billed'], $of['total'], $of['paid'], $of['due'], $of['free']]);
        $this->assertSame([320000, [120000, 700000], [0, 320000]], [$this->owes($order), array_column($of['bills'], 'total'), array_column($of['bills'], 'open')]);
        $this->assertBooksHoldTheStock();
        $this->assertSame('all_given', $this->refused(fn () => $this->hand($order, ['rasgulla' => '1'])));

        // The rest is paid later, on the same button.
        $this->assertSame('paid_over', $this->refused(fn () => $this->pay($order, '3201')));
        $this->pay($order, '3200');
        $this->assertSame([0, 0, 820000], [$this->owes($order), ($of = $this->of($order))['due'], $of['paid']]);
    }

    public function test_one_press_is_one_bill_and_never_more_than_ordered(): void
    {
        $order = $this->order();
        $key = (string) Str::uuid();
        $one = $this->hand($order, ['rasgulla' => '30'], ['form_key' => $key, 'paid' => '100']);
        $two = $this->hand($order, ['rasgulla' => '30'], ['form_key' => $key, 'paid' => '100']);
        $this->assertSame([(string) $one->id, 1, 1], [(string) $two->id, Voucher::query()->where('voucher_type', 'sale')->count(), Voucher::query()->where('voucher_type', 'collection')->count()]);
        $this->assertSame('over_left', $this->refused(fn () => $this->hand($order, ['rasgulla' => '71'])));
        $this->assertSame('none', $this->refused(fn () => $this->hand($order, ['rasgulla' => '0'])));
    }

    public function test_a_bill_taken_back_from_any_page_gives_the_goods_and_the_advance_back_to_the_order(): void
    {
        $order = $this->order(['paid' => '1000']);
        $move = $this->hand($order, ['rasgulla' => '100']);
        $this->assertSame([100000, 0], [$this->owes($order), $this->of($order)['free']]);
        SalesService::reverseSale(Voucher::query()->findOrFail($move->voucher_id), 'wrong bill, made again', $this->by());
        $of = $this->of($order);
        $this->assertSame(['new', 0, 100000, 100000, 700000, -100000], [$of['state'], $of['billed'], $of['paid'], $of['free'], $of['due'], $this->owes($order)]);
        $this->hand($order, ['rasgulla' => '100', 'sandesh' => '10']);
        $this->assertSame([700000, 700000], [$this->owes($order), $this->of($order)['due']]);
    }

    /** Batch 42: the advance that had been set against the bill can go back. */
    public function test_called_off_after_the_only_bill_was_taken_back(): void
    {
        $order = $this->order(['paid' => '1000']);
        $move = $this->hand($order, ['rasgulla' => '100']);
        SalesService::reverseSale(Voucher::query()->findOrFail($move->voucher_id), 'wrong bill, made again', $this->by());
        $this->off($order, ['back' => '900', 'keep' => '100']);
        $this->assertSame(['cancelled', 0, 0], [($of = $this->of($order))['state'], $of['over'], $this->owes($order)]);
    }

    public function test_called_off_with_money_given_back_and_kept(): void
    {
        $order = $this->order(['paid' => '3000']);
        $this->assertSame('back_over', $this->refused(fn () => $this->off($order, ['back' => '2000', 'keep' => '1001'])));
        $this->assertSame('new', $this->of($order)['state']);
        $key = (string) Str::uuid();
        $this->off($order, ['back' => '2000', 'keep' => '500', 'form_key' => $key]);
        $this->off($order, ['back' => '2000', 'keep' => '500', 'form_key' => $key]);
        $of = $this->of($order);
        $this->assertSame(['cancelled', 0, 50000, 50000, 0], [$of['state'], $of['total'], $of['paid'], $of['over'], $of['due']]);
        $this->assertSame([['taken', 300000], ['back', 200000], ['kept', 50000]], array_map(fn (array $r) => [$r['type'], $r['total']], $of['money']));
        // 500 still stand for the customer; 500 are an income; the drawer has 1000.
        $this->assertSame([-50000, -50000, 100000], [$this->owes($order), $this->net('4090'), $this->net('1010')]);
        $this->assertSame('off', $this->refused(fn () => $this->hand($order, ['rasgulla' => '1'])));

        OrderMoney::settleLater($this->business, $order, ['form_key' => (string) Str::uuid(), 'back' => '500'], $this->by());
        $this->assertSame([0, 0], [$this->owes($order), $this->of($order)['over']]);
        $this->assertSame('back_over', $this->refused(fn () => OrderMoney::settleLater($this->business, $order, ['form_key' => (string) Str::uuid(), 'back' => '1'], $this->by())));

        // The money that went back cannot be taken off a second time; a "given back" taken back leaves it with the order.
        $paid = Voucher::query()->where('voucher_type', 'collection')->sole();
        $this->assertSame('bake_given_back', $this->refused(fn () => SalesService::reverseCollection($paid, 'wrong entry', $this->by())));
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'advance_back')->where('total_paisa', 200000)->sole(), 'he did not come', $this->by());
        $this->assertSame([200000, -200000], [$this->of($order)['over'], $this->owes($order)]);
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'income')->sole(), 'not agreed', $this->by());
        $this->assertSame([250000, 0], [$this->of($order)['over'], $this->net('4090')]);
    }

    public function test_the_rest_is_called_off_after_a_part_and_can_come_back(): void
    {
        $order = $this->order(['paid' => '3000']);
        $this->hand($order, ['rasgulla' => '100']);
        $this->off($order, ['back' => '1000']);
        $of = $this->of($order);
        $this->assertSame(['ended', 200000, 200000, 0, 0, 0], [$of['state'], $of['total'], $of['paid'], $of['due'], $of['over'], $this->owes($order)]);
        $this->assertSame([[], [], [(string) $order->id]], array_map(fn (string $t) => OrderBook::only(BakeOrders::query($this->business), $t)->pluck('id')->all(), OrderBook::TABS));
        BakeOrders::resume($this->business, $order);
        $this->assertSame(['part', 600000], [($of = $this->of($order))['state'], $of['due']]);
    }

    public function test_what_has_to_be_made_by_day_with_the_first_hour(): void
    {
        $this->order(['needed_on' => '2027-01-15', 'needed_at' => '17:00']);
        $two = $this->order(['needed_on' => '2027-01-15', 'needed_at' => '10:30', 'given_how' => 'take', 'place' => 'x', 'carry' => '50', 'lines' => [['item_id' => $this->goods['rasgulla'], 'qty' => '40', 'rate' => '20']]]);
        $this->order(['needed_on' => '2027-01-20']);
        $off = $this->order(['needed_on' => '2027-01-15']);
        $this->off($off);
        $this->hand($two, ['rasgulla' => '15']);
        $rows = OrderBook::toMake($this->business, null, '2027-01-15');
        $this->assertSame([['Rasgulla', 125000, '10:30', 2, 185000], ['Sandesh', 10000, '17:00', 1, 50000]], array_map(fn (array $r) => [$r['name'], $r['qty'], $r['first'], $r['orders'], $r['have']], $rows));
        $this->assertCount(4, OrderBook::toMake($this->business, null, '2027-01-20'));
        $this->clockAt('2027-01-16 09:00');
        $this->assertSame([true, true], array_column(OrderBook::toMake($this->business, null, '2027-01-16'), 'late'));
        $this->assertSame([], OrderBook::toMake($this->business, '2027-01-16', '2027-01-16'));
        $this->assertTrue($this->of($two)['late']);
    }

    public function test_the_day_is_changed_and_the_discount_counts_against_who_agreed_to_it(): void
    {
        $order = $this->order(['discount_value' => '10']);
        $clerk = (string) $this->signInStaff($this->business, 'data_entry')->id; // may give 5%
        $this->assertSame('discount_over_limit', $this->refused(fn () => $this->order(['discount_value' => '10'], $clerk)));
        BakeOrders::change($this->business, $order, ['occasion' => 'holud', 'needed_on' => '2027-01-18', 'needed_at' => null, 'given_how' => 'take', 'place' => 'New place', 'cake_words' => null, 'packing' => '10 boxes']);
        $this->assertSame(['2027-01-18', null, 'New place', 'holud'], [$order->fresh()->needed_on->toDateString(), $order->fresh()->hour(), $order->fresh()->place, $order->fresh()->occasion]);
        // The helper may hand over what the owner agreed to.
        $sale = Voucher::query()->withoutGlobalScope('business')->findOrFail($this->hand($order, ['sandesh' => '10'], by: $clerk)->voucher_id);
        $this->assertSame([540000, (string) $this->user->id], [(int) $sale->total_paisa, $sale->metaValue('discount_by')]);
    }

    public function test_sums_by_month_and_occasion_are_those_of_the_orders(): void
    {
        $one = $this->order(['paid' => '1000']);
        $this->order(['occasion' => 'birthday', 'needed_on' => '2027-02-02']);
        $this->off($gone = $this->order());
        $this->hand($one, ['rasgulla' => '100']);
        $sum = OrderBook::summary($this->business, '2027-01-01', '2027-02-28', 'month');
        $this->assertSame([['2027-01', 1, 800000, 100000, 700000], ['2027-02', 1, 800000, 0, 800000]], array_map(array_values(...), $sum['rows']));
        $this->assertSame([2, 1600000, 100000, 1500000], [$sum['orders'], $sum['total'], $sum['paid'], $sum['due']]);
        $this->assertEqualsCanonicalizing(['wedding', 'birthday'], array_column(OrderBook::summary($this->business, '2027-01-01', '2027-02-28', 'occasion')['rows'], 'name'));
    }

    public function test_goods_that_are_not_there_are_not_handed_over(): void
    {
        $order = $this->order(['lines' => [['item_id' => $this->goods['sandesh'], 'qty' => '60', 'rate' => '600']], 'paid' => '100']);
        $this->assertNotNull($this->refused(fn () => $this->hand($order, ['sandesh' => '60'], ['paid' => '500'])));
        // All or nothing: the money of that press is not there either.
        $this->assertSame([10000, 0], [$this->of($order)['paid'], $this->of($order)['billed']]);
    }
}
