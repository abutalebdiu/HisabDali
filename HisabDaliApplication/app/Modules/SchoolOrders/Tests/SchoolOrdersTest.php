<?php

namespace App\Modules\SchoolOrders\Tests;

use App\Models\Voucher;
use App\Modules\Challans\Models\Challan;
use App\Modules\Challans\Support\ChallanException;
use App\Modules\Challans\Support\Challans;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SchoolOrders\Models\SchoolOrder;
use App\Modules\SchoolOrders\Models\SchoolOrderLine;
use App\Modules\SchoolOrders\Support\OrderBook;
use App\Modules\SchoolOrders\Support\SchoolDues;
use App\Modules\SchoolOrders\Support\SchoolException;
use App\Modules\SchoolOrders\Support\SchoolOrders;
use App\Modules\SchoolOrders\Support\Schools;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M66.03 From the list of a class to delivery, bill and dues, and back. Added by hand (batch 39). */
class SchoolOrdersTest extends TestCase
{
    use RefreshDatabase;
    use SchoolSetup;

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (SchoolException|QuotationException|ChallanException|SalesException $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_an_order_is_an_ordinary_sales_order_with_the_classes_beside_it(): void
    {
        $this->goods();
        $order = $this->order();
        $q = $order->quotation;
        $this->assertSame([Quotation::ORDERED, 470000, 47000, 423000, (string) $this->school->party_id], [$q->status, $q->subtotal_paisa, $q->discount_paisa, $q->total_paisa, (string) $q->party_id]);
        $this->assertSame([['c6', 10], ['c6', 10], ['c6', 10]], $order->lines()->get()->map(fn (SchoolOrderLine $l) => [$l->class_key, $l->pupils])->all());
        $of = $this->of($order);
        $this->assertSame(['new', false, true, 423000, 0, 50000], [$of['state'], $of['late'], $of['soon'], $of['ordered'], $of['billed'], $of['pieces']]);
        // Nothing is in the books and no stock moved.
        $this->assertSame([0, 40], [$this->owes($this->school), $this->here($this->bangla)]);
        // The paper says for which class each good is.
        $this->assertStringContainsString('৬ষ্ঠ শ্রেণি', (string) $q->lines()->first()->description);
    }

    public function test_a_form_sent_twice_is_one_order(): void
    {
        $this->goods();
        $key = (string) Str::uuid();
        $one = $this->order(more: ['form_key' => $key]);
        $this->assertSame((string) $one->id, (string) $this->order(more: ['form_key' => $key])->id);
        $this->assertSame([1, 1], [SchoolOrder::query()->count(), Quotation::query()->count()]);
    }

    public function test_goods_go_out_by_parts_and_the_bill_follows_the_order(): void
    {
        $this->goods();
        $order = $this->order();
        [$b, $m, $c] = [(string) $this->bangla->item_id, (string) $this->maths->item_id, (string) $this->copy->item_id];

        // Challan only: no stock, no bill.
        $this->deliver($order, [$b => '6', $c => '18']);
        $of = $this->of($order);
        $this->assertSame(['part', 24000, 0, 40], [$of['state'], $of['out'], $of['billed'], $this->here($this->bangla)]);
        $this->assertSame([1, 1], [OrderBook::only(SchoolOrders::query($this->business), 'deliver')->count(), OrderBook::only(SchoolOrders::query($this->business), 'bill')->count()]);

        // The bill of what was delivered: 6 x 150 + 18 x 40 = 1620, less 10%.
        $move = $this->bill($order, [$b => '6', $c => '18']);
        $sale = Voucher::query()->findOrFail($move->voucher_id);
        $this->assertSame(['sale', 145800, 145800, 145800], [$sale->voucher_type, (int) $sale->total_paisa, (int) $sale->due_paisa, $this->owes($this->school)]);
        $this->assertSame([34, 182], [$this->here($this->bangla), $this->here($this->copy)]);
        $this->assertSame(0, OrderBook::only(SchoolOrders::query($this->business), 'bill')->count());

        // The rest with its bill in one press, once the maths books are there.
        $this->buy($this->maths, '10', '140');
        $this->deliver($order, [$b => '4', $m => '10', $c => '12'], bill: true);
        $of = $this->of($order);
        $this->assertSame(['done', 423000, 423000, 0, 423000], [$of['state'], $of['ordered'], $of['billed'], $of['paid'], $of['owed']]);
        $this->assertSame([423000, 2], [$this->owes($this->school), count($of['bills'])]);
        $this->assertSame([0, 0, 1], array_map(fn (string $t) => OrderBook::only(SchoolOrders::query($this->business), $t)->count(), ['deliver', 'bill', 'done']));
    }

    public function test_never_more_than_ordered_and_one_press_is_one_delivery(): void
    {
        $this->goods();
        $order = $this->order();
        $b = (string) $this->bangla->item_id;
        $this->refused('over_left', fn () => $this->deliver($order, [$b => '11']));
        $this->refused('over_left', fn () => $this->bill($order, [$b => '11']));
        $key = (string) Str::uuid();
        $one = $this->deliver($order, [$b => '3'], true, ['form_key' => $key]);
        $two = $this->deliver($order, [$b => '3'], true, ['form_key' => $key]);
        $this->assertSame([(string) $one->id, 1, 1], [(string) $two->id, Challan::query()->count(), Voucher::query()->where('voucher_type', 'sale')->count()]);
        // Billed before it goes out: the delivery bills only what is not billed yet.
        $this->bill($order, [$b => '7']);
        $this->refused('all_billed', fn () => $this->deliver($order, [$b => '2'], true));
        $this->assertSame(1, Challan::query()->count());
        $this->refused('over_left', fn () => $this->bill($order, [$b => '1']));
    }

    public function test_a_bill_or_challan_taken_back_from_any_page_gives_its_goods_back_to_the_order(): void
    {
        $this->goods();
        $order = $this->order();
        $b = (string) $this->bangla->item_id;
        $move = $this->deliver($order, [$b => '10'], bill: true);
        $this->refused('billed', fn () => SchoolOrders::cancel($this->business, $order, 'not wanted', $this->by()));

        SalesService::reverseSale(Voucher::query()->findOrFail($move->voucher_id), 'wrong bill, made again', $this->by());
        $of = $this->of($order);
        $this->assertSame(['part', 0, 0, 40, 0], [$of['state'], $of['billed'], $of['owed'], $this->here($this->bangla), $this->owes($this->school)]);
        $this->assertSame(1, OrderBook::only(SchoolOrders::query($this->business), 'bill')->count());

        // Still out on a challan: not called off here, nor on the common page of the order.
        $this->refused('delivered', fn () => SchoolOrders::cancel($this->business, $order, 'not wanted', $this->by()));
        $this->refused('school_challan', fn () => Quotations::cancel($order->quotation->fresh(), 'not wanted', $this->by()));
        Challans::cancel(Challan::query()->findOrFail($move->challan_id), 'came back', $this->by());
        SchoolOrders::cancel($this->business, $order, 'not wanted', $this->by());
        $this->assertSame('cancelled', $this->of($order)['state']);
        $this->refused('cancelled', fn () => $this->deliver($order, [$b => '1']));
        $this->refused('cancelled', fn () => $this->bill($order, [$b => '1']));
    }

    public function test_the_rest_is_not_wanted_and_comes_back(): void
    {
        $this->goods();
        $order = $this->order();
        $b = (string) $this->bangla->item_id;
        $this->bill($order, [$b => '2']);
        $this->refused('not_delivered', fn () => SchoolOrders::end($this->business, $order, 'fewer pupils'));
        $this->deliver($order, [$b => '5']);
        SchoolOrders::end($this->business, $order, 'fewer pupils');
        // Three were delivered and are not billed yet; those can be billed, no more.
        $this->assertSame('to_bill', $this->of($order)['state']);
        $this->refused('ended', fn () => $this->deliver($order, [$b => '1']));
        $this->refused('only_delivered', fn () => $this->bill($order, [$b => '4']));
        $this->bill($order, [$b => '3']);
        $this->assertSame(['ended', 0], [$this->of($order)['state'], OrderBook::only(SchoolOrders::query($this->business), 'deliver')->count()]);
        SchoolOrders::resume($this->business, $order);
        $this->assertSame('part', $this->of($order)['state']);
    }

    public function test_an_order_written_anew_takes_the_place_of_the_old_one(): void
    {
        $this->goods();
        $old = $this->order();
        $new = $this->order(12, ['replaces' => (string) $old->id]);
        $this->assertSame(['cancelled', 'new'], [$this->of($old)['state'], $this->of($new)['state']]);
        $this->deliver($new, [(string) $this->bangla->item_id => '1']);
        // Something went out: then the whole press is refused, and no third order stands.
        $this->refused('delivered', fn () => $this->order(9, ['replaces' => (string) $new->id]));
        $this->assertSame(2, SchoolOrder::query()->count());
    }

    public function test_the_discount_counts_against_who_agreed_to_it(): void
    {
        $this->goods();
        $order = $this->order();
        $staff = $this->signInStaff($this->business, 'data_entry'); // may give 5%
        $by = (string) $staff->id;
        $line = ['item_id' => (string) $this->bangla->item_id, 'qty' => '2', 'rate' => '150', 'list_id' => null, 'class_key' => 'c6'];
        $make = fn (string $percent) => SchoolOrders::make($this->business, $this->school, ['form_key' => (string) Str::uuid(), 'year' => 2027, 'lines' => [$line + ['percent' => $percent]]], $by);
        // The usual 10% of the school was set by the owner: anybody may take an order and bill it.
        $this->assertSame(27000, (int) $make('10')->quotation->total_paisa);
        $this->refused('discount_over_limit', fn () => $make('12'));
        $sale = Voucher::query()->withoutGlobalScope('business')->findOrFail(SchoolOrders::deliver($this->business, $order, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-28', 'to_name' => 'Office', 'lines' => $this->lines($order, [(string) $this->bangla->item_id => '10'])], true, true, $by)->voucher_id);
        $this->assertSame([135000, (string) $this->user->id], [(int) $sale->total_paisa, $sale->metaValue('discount_by')]);
        // Nobody sets a usual discount above their own limit, but may leave the one there is.
        $data = ['kind' => 'school', 'discount_percent' => '10'];
        Schools::change($this->business, $this->school, $data + ['note' => 'x'], $by);
        $this->assertSame((string) $this->user->id, (string) $this->school->fresh()->discount_by);
        $this->refused('discount', fn () => Schools::change($this->business, $this->school, ['discount_percent' => '11'] + $data, $by));
    }

    public function test_dues_by_bill_with_the_days_over_are_the_whole_debt(): void
    {
        $this->goods();
        $order = $this->order();
        $b = (string) $this->bangla->item_id;
        $this->clockAt('2027-01-05 12:00');
        $first = $this->deliver($order, [$b => '4'], bill: true); // 540
        $this->clockAt('2027-02-01 12:00');
        $second = $this->deliver($order, [$b => '6'], bill: true); // 810
        $other = $this->newSchool('Blue School');
        $this->clockAt('2027-02-10 12:00');

        // 200 for the second bill, chosen; then 100 with no bill named: the oldest first.
        $take = fn (string $sum, array $to = []) => SalesService::createCollection($this->business, ['party_id' => (string) $this->school->party_id, 'voucher_date' => '2027-02-10', 'payments' => [['account_id' => $this->account('1010'), 'amount' => $sum]], 'allocations' => $to], $this->by());
        $take('200', [(string) $second->voucher_id => '200']);
        $take('100');
        $dues = SchoolDues::of($this->business, Schools::query($this->business)->with('party')->get());
        $of = $dues[(string) $this->school->id];
        $this->assertSame([[(string) $first->voucher_id, 44000, 6], [(string) $second->voucher_id, 61000, 0]], array_map(fn (array $r) => [$r['voucher_id'], $r['open'], $r['over']], $of['bills']));
        $this->assertSame([105000, 0, 44000, 6], [$of['owed'], $of['rest'], $of['late'], $of['over']]);
        $this->assertSame([$this->owes($this->school), 0], [$of['owed'], $dues[(string) $other->id]['owed']]);
        $this->assertSame([135000, 30000, 105000], [($f = $this->of($order))['billed'], $f['paid'], $f['owed']]);

        // More than all bills: the rest stands apart, and it is still what the books say.
        $take('1500');
        $of = SchoolDues::of($this->business, collect([$this->school->load('party')]))[(string) $this->school->id];
        $this->assertSame([-45000, -45000, [], $this->owes($this->school)], [$of['owed'], $of['rest'], $of['bills'], -45000]);
    }

    public function test_what_to_buy_by_publisher(): void
    {
        $this->goods();
        $this->order(50); // 50 Bangla (40 there), 50 maths (none), 150 copies (200 there)
        $two = $this->order(10); // 10 more of each, 30 copies
        $list = OrderBook::toBuy($this->business);
        $this->assertSame(['North House' => [['Bangla One (2027)', 60000, 40000, 20000]], 'South House' => [['Maths One', 60000, 0, 60000]]], array_map(fn (array $g) => array_map(fn (array $r) => [$r['name'], $r['need'], $r['have'], $r['short']], $g), $list['groups']));
        $this->assertSame(1, $list['enough']);
        $this->assertSame(['South House'], array_keys(OrderBook::toBuy($this->business, $two)['groups']));
        // What is billed has left the stock and is not needed again.
        $this->deliver($two, [(string) $this->bangla->item_id => '10'], bill: true);
        $this->assertSame([50000, 30000, 20000], array_values(array_intersect_key(OrderBook::toBuy($this->business)['groups']['North House'][0], ['need' => 1, 'have' => 1, 'short' => 1])));
    }

    public function test_the_report_agrees_with_orders_and_bills(): void
    {
        $this->goods();
        $order = $this->order();
        $this->deliver($order, [(string) $this->bangla->item_id => '3', (string) $this->copy->item_id => '7'], bill: true);
        $gone = $this->order(4);
        SchoolOrders::cancel($this->business, $gone, 'not wanted', $this->by());
        $billed = (int) Voucher::query()->where('voucher_type', 'sale')->where('status', 'posted')->sum('total_paisa');

        foreach (['school' => ['Green School'], 'class' => ['৬ষ্ঠ শ্রেণি'], 'publisher' => ['North House', 'প্রকাশক লেখা নেই', 'South House']] as $by => $names) {
            $sum = OrderBook::summary($this->business, '2026-12-01', '2026-12-31', $by);
            $this->assertSame([423000, $billed], [$sum['ordered'], $sum['billed']], $by);
            $this->assertEqualsCanonicalizing($names, array_column($sum['rows'], 'name'));
        }

        $this->assertSame([], OrderBook::summary($this->business, '2027-01-01', '2027-01-31', 'school')['rows']);
        $this->assertSame([2027 => ['n' => 1, 'sum' => 423000]], OrderBook::years($this->business, (string) $this->school->id));
    }

    public function test_a_discount_agreed_by_somebody_who_may_no_longer_give_it_does_not_stop_the_owner(): void
    {
        $this->goods();
        $clerk = (string) $this->signInStaff($this->business, 'data_entry')->id; // may give 5%
        $this->school->forceFill(['discount_by' => $clerk])->save(); // 10%, from a time when that person might
        $order = $this->order();
        $this->assertSame((string) $this->user->id, (string) $order->discount_by);
        $this->refused('discount_over_limit', fn () => SchoolOrders::make($this->business, $this->school->fresh(), ['form_key' => (string) Str::uuid(), 'year' => 2027, 'lines' => [['item_id' => (string) $this->bangla->item_id, 'qty' => '2', 'rate' => '150', 'percent' => '10']]], $clerk));
        // The owner saves the school as it is: now it is his word.
        Schools::change($this->business, $this->school, ['kind' => 'school', 'discount_percent' => '10'], (string) $this->user->id);
        $this->assertSame((string) $this->user->id, (string) $this->school->fresh()->discount_by);
    }

    public function test_a_bill_of_only_the_goods_with_the_higher_discount_is_not_stuck(): void
    {
        $this->goods();
        $clerk = (string) $this->signInStaff($this->business, 'data_entry')->id;
        $row = fn (string $qty, string $percent, $good) => ['item_id' => (string) $good->item_id, 'qty' => $qty, 'rate' => '100', 'percent' => $percent];
        // 8% of one line is 4% of the whole: within the 5% of who takes the order.
        $order = SchoolOrders::make($this->business, $this->school, ['form_key' => (string) Str::uuid(), 'year' => 2027, 'lines' => [$row('10', '8', $this->bangla), $row('10', '0', $this->copy)]], $clerk);
        $order->forceFill(['discount_by' => $clerk])->save();
        $sale = Voucher::query()->withoutGlobalScope('business')->findOrFail($this->bill($order, [(string) $this->bangla->item_id => '10'])->voucher_id);
        $this->assertSame([92000, (string) $this->user->id], [(int) $sale->total_paisa, $sale->metaValue('discount_by')]);
    }

    public function test_what_was_billed_ahead_is_taken_off_the_bill_of_a_delivery(): void
    {
        $this->goods();
        $order = $this->order();
        $b = (string) $this->bangla->item_id;
        $this->bill($order, [$b => '3']);
        // Five go out, three of them are billed already: the bill is for two.
        $sale = Voucher::query()->findOrFail($this->deliver($order, [$b => '5'], bill: true)->voucher_id);
        $this->assertSame([27000, 67500], [(int) $sale->total_paisa, $this->owes($this->school)]);
        $this->assertSame([[5000, 5000]], array_values(array_map(fn (array $l) => [$l['delivered'], $l['billed']], array_filter(OrderBook::lines($this->business, collect([$order]))[(string) $order->id], fn (array $l) => $l['item_id'] === $b))));
    }
}
