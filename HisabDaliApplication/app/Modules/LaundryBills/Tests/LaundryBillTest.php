<?php

namespace App\Modules\LaundryBills\Tests;

use App\Models\Voucher;
use App\Modules\LaundryBills\Models\LaundryBill;
use App\Modules\LaundryBills\Support\BillException;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryOrders\Tests\LaundrySetup;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M43.05 The bill of an order, money before and after it, and what happens when it is taken back. Added by hand (batch 27). */
class LaundryBillTest extends TestCase
{
    use LaundrySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
    }

    /** @return list<array{account_id: string, amount: string}> */
    private function cash(string $taka): array
    {
        return [['account_id' => $this->laundryCash, 'amount' => $taka]];
    }

    private function owes(?Party $party = null): int
    {
        return $this->laundryBalance('1100', (string) ($party ?? $this->rasheda)->getKey());
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (BillException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('laundry_bills.', $e->userMessage());
        }
    }

    public function test_a_bill_has_a_line_for_every_line_and_the_rest_stays_due(): void
    {
        $order = $this->laundryOrder([$this->clothes($this->shirt, $this->washIron, 3), $this->kilos('2.5', 2)]);
        Orders::setCarry($order, 5000);
        $bill = Bills::create($order->fresh(), $this->cash('200'), $this->laundryUserId);

        $this->assertSame([34000, 14000, 14000, 20000], [$bill->total_paisa, $this->owes(), Bills::figures($order->fresh())['due'], $this->laundryBalance('1010') ?: $this->laundryBalance('1011')]);
        $this->assertSame([['work', '3', 9000], ['work', '2.5 কেজি', 20000], ['carry', null, 5000]], $bill->lines->map(fn ($l) => [$l->kind, $l->qty_text, $l->net_paisa])->all());
        $lines = $bill->voucher->lines->where('line_kind', 'item')->values();
        $this->assertSame(['3.000', '2.500', '1.000'], $lines->pluck('qty')->all());
        $this->assertSame('শার্ট, ধোয়া ও ইস্ত্রি', $lines[0]->description);
        $this->assertSame((string) $bill->getKey(), $order->fresh()->bill_id);
        $this->assertSame((string) $this->washIron->item_id, (string) $lines[0]->item_id);
    }

    public function test_an_advance_comes_off_the_bill_and_the_change_is_of_the_rest(): void
    {
        $order = $this->laundryOrder();
        $advance = Bills::advance($order, $this->cash('100'), $this->laundryUserId);
        $this->assertSame([10000, -10000], [(int) $advance->total_paisa, $this->owes()]);
        $this->assertSame([], $advance->metaValue('allocations'));
        $f = Bills::figures($order->fresh());
        $this->assertSame([24000, 10000, 10000, 14000, false], [$f['total'], $f['advance'], $f['paid'], $f['due'], $f['billed']]);

        $bill = Bills::create($order->fresh(), $this->cash('200'), $this->laundryUserId);
        $this->assertSame([20000, 6000, 10000, 0], [$bill->tendered_paisa, $bill->change_paisa, $bill->advance_paisa, $this->owes()]);
        $f = Bills::figures($order->fresh());
        $this->assertSame([24000, 10000, 24000, 0, true], [$f['total'], $f['advance'], $f['paid'], $f['due'], $f['billed']]);
        $this->assertSame((string) $bill->voucher_id, $advance->fresh()->metaValue('allocations')[0]['voucher_id']);
    }

    public function test_all_of_it_with_one_press_and_the_same_form_twice(): void
    {
        $order = $this->laundryOrder();
        Bills::advance($order, $this->cash('40'), $this->laundryUserId, ['form_key' => $a = (string) Str::uuid()]);
        Bills::advance($order, $this->cash('40'), $this->laundryUserId, ['form_key' => $a]);
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'collection')->count());

        $data = ['form_key' => (string) Str::uuid(), 'auto_pay' => true];
        $pay = [['account_id' => $this->laundryCash, 'amount' => null]];
        $one = Bills::create($order, $pay, $this->laundryUserId, $data);
        $two = Bills::create($order, $pay, $this->laundryUserId, $data);
        $this->assertTrue($one->is($two));
        $this->assertSame([1, 20000, 0], [LaundryBill::query()->count(), (int) $one->voucher->paid_paisa, $this->owes()]);
        // Another person with another form: the money is not swallowed.
        $this->refused('billed', fn () => Bills::create($order, $this->cash('10'), $this->laundryUserId));
        $this->refused('billed', fn () => Bills::advance($order, $this->cash('10'), $this->laundryUserId));
        $this->refused('paid_already', fn () => Bills::take($order, $this->cash('10'), $this->laundryUserId));
        $this->assertNull(Bills::take($order, $pay, $this->laundryUserId, ['auto_pay' => true]));
    }

    public function test_money_after_the_bill_goes_on_that_bill_once(): void
    {
        // An older due is not touched by the money for this order.
        $old = $this->laundryOrder();
        Bills::create($old, [], $this->laundryUserId);
        $order = $this->laundryOrder();
        Bills::create($order, $this->cash('0'), $this->laundryUserId);
        $data = ['form_key' => (string) Str::uuid()];
        $paid = Bills::take($order, $this->cash('300'), $this->laundryUserId, $data);
        $this->assertInstanceOf(Voucher::class, $paid);
        $this->assertTrue($paid->is(Bills::take($order, $this->cash('300'), $this->laundryUserId, $data)));
        $this->assertSame([24000, 6000, 24000], [(int) $paid->total_paisa, $paid->metaValue('laundry_change_paisa'), $this->owes()]);
        $f = Bills::figuresOf($this->laundry, [$old->fresh(), $order->fresh()]);
        $this->assertSame([24000, 0], [$f[$old->id]['due'], $f[$order->id]['due']]);
        $this->assertNull(Bills::take($order, [], $this->laundryUserId));
    }

    public function test_a_customer_without_an_account(): void
    {
        $order = $this->laundryOrder(null, ['party_id' => null, 'name' => 'করিম']);
        $this->assertNull($order->party_id);
        $this->refused('advance_party', fn () => Bills::advance($order, $this->cash('100'), $this->laundryUserId));

        try {
            Bills::create($order, $this->cash('100'), $this->laundryUserId);
            $this->fail('a due without an account');
        } catch (SalesException $e) {
            $this->assertSame('party_id', $e->field);
        }

        $bill = Bills::create($order, $this->cash('240'), $this->laundryUserId);
        $this->assertSame([null, 'করিম', 0], [$bill->party_id, $bill->customerLabel(), $this->laundryBalance('1100')]);

        $other = $this->laundryOrder(null, ['party_id' => null, 'name' => 'সেলিম']);
        Bills::advance($other, $this->cash('100'), $this->laundryUserId, ['new_mobile' => '+8801711990011']);
        $party = Party::query()->where('mobile', '+8801711990011')->sole();
        $this->assertSame(['সেলিম', (string) $party->getKey(), -10000], [$party->name, (string) $other->fresh()->party_id, $this->owes($party)]);
    }

    public function test_taking_the_bill_back_from_the_sale_leaves_the_advance_for_the_next_one(): void
    {
        $order = $this->laundryOrder();
        $advance = Bills::advance($order, $this->cash('100'), $this->laundryUserId);
        $bill = Bills::create($order, [], $this->laundryUserId, ['form_key' => $key = (string) Str::uuid()]);
        Bills::take($order, $this->cash('40'), $this->laundryUserId);
        SalesService::reverseSale($bill->voucher, 'ভুল অর্ডারে বিল হয়েছিল', $this->laundryUserId);

        $this->assertSame([LaundryBill::REVERSED, null, []], [$bill->fresh()->state, $order->fresh()->bill_id, $advance->fresh()->metaValue('allocations')]);
        $f = Bills::figures($order->fresh());
        $this->assertSame([14000, 10000, false], [$f['advance'], $f['due'], $f['billed']]);
        $this->refused('old_form', fn () => Bills::create($order, [], $this->laundryUserId, ['form_key' => $key]));
        $this->refused('reversed', fn () => Bills::reverse($bill->fresh(), 'আবার বাতিল করা হচ্ছে', $this->laundryUserId));

        $again = Bills::create($order, $this->cash('100'), $this->laundryUserId);
        $this->assertSame([14000, 0], [$again->advance_paisa, Bills::figures($order->fresh())['due']]);
        $this->assertSame(0, $this->owes());
    }

    public function test_a_cancelled_order_leaves_its_advance_or_gives_it_back(): void
    {
        $order = $this->laundryOrder();
        Bills::advance($order, $this->cash('100'), $this->laundryUserId);
        $this->refused('waits', fn () => Bills::giveBack($order, 'গ্রাহক ফেরত চাইলেন', $this->laundryUserId));
        Orders::cancel($order, 'গ্রাহক কাপড় ফেরত নিলেন', $this->laundryUserId);
        $this->assertSame([10000, -10000], [Bills::credit($this->laundry, (string) $this->rasheda->getKey()), $this->owes()]);
        $this->refused('cancelled', fn () => Bills::create($order, [], $this->laundryUserId));

        // On the next bill by itself.
        $next = $this->laundryOrder();
        $bill = Bills::create($next, [], $this->laundryUserId);
        $this->assertSame([10000, 14000, 14000], [$bill->advance_paisa, Bills::figures($next->fresh())['due'], $this->owes()]);
        $this->refused('no_advance', fn () => Bills::giveBack($order, 'গ্রাহক ফেরত চাইলেন', $this->laundryUserId));

        // "All of it" is what is left after it.
        $third = $this->laundryOrder();
        Bills::advance($third, $this->cash('50'), $this->laundryUserId);
        Orders::cancel($third, 'গ্রাহক কাপড় ফেরত নিলেন', $this->laundryUserId);
        $paid = Bills::create($this->laundryOrder(), [['account_id' => $this->laundryCash, 'amount' => null]], $this->laundryUserId, ['auto_pay' => true]);
        $this->assertSame([19000, 14000], [(int) $paid->voucher->paid_paisa, $this->owes()]);

        $third = $this->laundryOrder();
        $last = Bills::advance($third, $this->cash('50'), $this->laundryUserId);
        Orders::cancel($third, 'গ্রাহক কাপড় ফেরত নিলেন', $this->laundryUserId);
        $this->laundryClock('2026-12-26 11:00');
        $this->assertSame(5000, Bills::giveBack($third, 'গ্রাহক ফেরত চাইলেন', $this->laundryUserId));
        $this->assertSame([14000, 0], [$this->owes(), Bills::credit($this->laundry, (string) $this->rasheda->getKey())]);
        $this->assertSame('2026-12-26', substr((string) DB::table('ledger_entries')->max('entry_date'), 0, 10));

        // Taken back from the page of the voucher it is the customer's again.
        $refund = Voucher::query()->where('voucher_type', 'laundry_refund')->sole();
        $this->assertStringStartsWith('LX-', $refund->number);

        try {
            SalesService::reverseCollection($last, 'ভুল করে লেখা হয়েছিল', $this->laundryUserId);
            $this->fail('money that went back is taken off twice');
        } catch (VoucherException $e) {
            $this->assertSame(__('laundry_bills.errors.given_back'), $e->getMessage());
        }
        Vouchers::reverse($refund, 'টাকা আসলে দেওয়া হয়নি', $this->laundryUserId);
        $this->assertSame([5000, 9000], [Bills::credit($this->laundry, (string) $this->rasheda->getKey()), $this->owes()]);
    }

    public function test_an_order_with_a_bill_is_not_cancelled(): void
    {
        $order = $this->laundryOrder();
        Bills::create($order, [], $this->laundryUserId);
        $this->refused('cancel_billed', fn () => Bills::cancelled($order->fresh()));
        $this->assertSame(LaundryOrder::PLANNED, $order->fresh()->state);
    }

    public function test_the_figures_before_the_bill_are_those_of_the_bill_with_vat_and_discount(): void
    {
        foreach ([false, true] as $inside) {
            $rate = VatRate::query()->first() ?? VatRate::query()->forceCreate(['business_id' => $this->laundry->getKey(), 'name' => '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
            $this->laundry->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => $inside]] + (array) $this->laundry->settings])->save();
            $this->assertTrue(VatBook::enabled($this->laundry->fresh()));
            $order = $this->laundryOrder([$this->clothes($this->shirt, $this->washIron, 3), $this->kilos('1.375')], ['discount_type' => 'percent', 'discount_value' => '7.5']);
            Orders::setCarry($order, 3333);
            $before = Bills::figures($order->fresh());
            $bill = Bills::create($order->fresh(), [], $this->laundryUserId);
            $this->assertGreaterThan(0, $bill->vat_paisa);
            $this->assertGreaterThan(0, $bill->discount_paisa);
            $this->assertSame([$bill->total_paisa, $bill->vat_paisa, $bill->total_paisa], [$before['total'], $before['vat'], $before['due']]);
            $this->assertSame($bill->total_paisa - $bill->vat_paisa, (int) $bill->lines->sum('net_paisa'));
        }
    }

    public function test_a_list_takes_a_fixed_number_of_queries(): void
    {
        $orders = collect(range(1, 6))->map(fn () => $this->laundryOrder());
        Bills::create($orders[0], [], $this->laundryUserId);
        Bills::advance($orders[1], $this->cash('10'), $this->laundryUserId);
        $count = function ($some) {
            $some = LaundryOrder::query()->whereIn('id', $some->pluck('id'))->get();
            DB::flushQueryLog();
            DB::enableQueryLog();
            Bills::figuresOf($this->laundry, $some);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->assertSame($count($orders->take(3)), $count($orders));
    }

    public function test_a_return_on_the_bill_counts(): void
    {
        $order = $this->laundryOrder();
        $bill = Bills::create($order, $this->cash('100'), $this->laundryUserId);
        $line = $bill->lines->first();
        SalesService::createReturn($this->laundry, $bill->voucher, ['voucher_date' => '2026-12-23', 'return_reason' => 'একটা ধোয়া হয়নি', 'lines' => [(string) $line->voucher_line_id => ['qty' => '1']], 'refunds' => []], $this->laundryUserId);
        $f = Bills::figures($order->fresh());
        $this->assertSame([21000, 10000, 11000], [$f['total'], $f['paid'], $f['due']]);
        $this->assertSame(11000, $this->owes());
    }

    public function test_a_discount_counts_against_who_agreed_to_it(): void
    {
        $order = $this->laundryOrder(null, ['discount_type' => 'percent', 'discount_value' => '60']);
        $this->assertSame($this->laundryUserId, (string) $order->discount_by);
        $other = $this->laundryOrder();
        $staff = (string) $this->asLaundryStaff()->getKey();
        $this->assertSame(9600, Bills::create($order, $this->cash('96'), $staff)->total_paisa);
        $this->expectException(SalesException::class);
        Bills::create($other, $this->cash('96'), $staff, ['bill_discount_type' => 'percent', 'bill_discount_value' => '60']);
    }
}
