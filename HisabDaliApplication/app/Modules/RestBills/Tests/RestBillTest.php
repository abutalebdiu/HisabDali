<?php

namespace App\Modules\RestBills\Tests;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Pos\Support\PosException;
use App\Modules\RestBills\Models\RestBill;
use App\Modules\RestBills\Support\BillMath;
use App\Modules\RestBills\Support\Bills;
use App\Modules\RestBills\Support\ServiceCharge;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestSettings\Support\RestSettings;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82.05 Bills of a restaurant: every sum to the paisa. Added by hand (batch 46). */
class RestBillTest extends TestCase
{
    use BillSetup;

    public function test_the_sums_round_half_up_and_a_fixed_charge_is_shared_exactly(): void
    {
        $this->assertSame(3334, BillMath::service('percent', 1000, 33335, 40000, 40000, 0, true)); // 3333.5
        $this->assertSame(3333, BillMath::service('percent', 1000, 33334, 40000, 40000, 0, true)); // 3333.4
        $this->assertSame(0, BillMath::service('none', 0, 33334, 40000, 40000, 0, true));
        $first = BillMath::service('fixed', 5000, 100, 10000, 30000, 0, false);
        $second = BillMath::service('fixed', 5000, 100, 10000, 30000, $first, false);
        $this->assertSame([1667, 1667, 1666], [$first, $second, BillMath::service('fixed', 5000, 100, 10000, 30000, $first + $second, true)]);
        $this->assertSame(['each' => 33333, 'last' => 33334], BillMath::equal(100000, 3));
        $this->assertSame(['each' => 25000, 'last' => 25000], BillMath::equal(100000, 4));
    }

    public function test_a_bill_without_vat_and_service_charge_is_one_sale_of_the_counter(): void
    {
        $order = $this->order(['kacchi' => 2, 'cola' => 1]);
        $bill = $this->bill($order);

        $this->assertSame([42500, 0, 0, 0, 42500], $this->sums($bill));
        $this->assertSame(['billed', 1, 'Karim', '1', 'table'], [$order->fresh()->state, $bill->part, $bill->waiter->name, $bill->table_name, $bill->order_kind]);
        $this->assertSame('pos', $bill->voucher->origin);
        // Food and drinks are the ordinary sale of goods; the bottle at 15, the rice of two plates at 16.
        $this->assertSame([-42500, 0, 1500, 3200, 42500], [$this->net('4020'), $this->net('4949'), $this->net('5010'), $this->net('5945'), $this->net('1010')]);
        $this->assertSame([99000, 148500], $this->held('cola'));
        $this->assertBooksHoldTheStock();
        // No item for a charge nobody asked for.
        $this->assertNull(RestSettings::of($this->business->fresh())['service_item_id']);
    }

    public function test_the_discount_is_for_the_food_and_the_service_charge_is_worked_out_after_it(): void
    {
        $this->charge('percent', '10');
        $bill = $this->bill($this->order(['kacchi' => 2, 'dal' => 1, 'cola' => 1]), ['less_type' => 'percent', 'less_value' => '7.5']);

        // 455.00 - 34.13 (34.125) = 420.87; 10% = 42.087.
        $this->assertSame([45500, 3413, 4209, 0, 46296], $this->sums($bill));
        $this->assertSame([-42087, -4209, 46296], [$this->net('4020'), $this->net('4949'), $this->net('1010')]);
        $charge = VoucherLine::query()->withoutGlobalScopes()->where('voucher_id', $bill->voucher_id)->where('item_id', ServiceCharge::item($this->business)->id)->sole();
        $this->assertSame([4209, 0, 'সার্ভিস চার্জ'], [(int) $charge->amount_paisa, (int) $charge->discount_paisa, $charge->description]);
        $this->assertSame(3413, (int) $bill->voucher->discount_paisa);
        // Nothing on a parcel: only the table is ticked.
        $this->assertSame([20000, 0, 0, 0, 20000], $this->sums($this->bill($this->order(['kacchi' => 1], ['kind' => 'parcel', 'table_id' => null]))));
        // A sum in taka; the bill of before keeps its charge when the rule changes.
        $this->charge('fixed', '30');
        $this->assertSame([20000, 1550, 3000, 0, 21450], $this->sums($this->bill($this->order(['kacchi' => 1]), ['less_type' => 'amount', 'less_value' => '15.50'])));
        $this->assertSame(4209, $bill->fresh()->service_paisa);
    }

    public function test_quote_and_bill_come_to_the_same(): void
    {
        $this->vat('7.5', false, ['service_kind' => 'percent', 'service_percent' => '12.5', 'service_vat' => true]);
        $order = $this->order(['kacchi' => 1, 'kacchi_half' => 3, 'cola' => 2]);
        $data = ['less_type' => 'percent', 'less_value' => '3'];
        $quote = Bills::quote($this->business, $order, $data, (string) $this->user->id);
        $bill = $this->bill($order, $data);
        $this->assertSame([$quote['food'], $quote['less'], $quote['service'], $quote['vat'], $quote['total']], $this->sums($bill));
        $this->assertSame([false, true, '১২.৫%'], [$quote['inside'], $quote['all'], $quote['service_text']]);
        $this->assertSame($quote['total'], $quote['food'] - $quote['less'] + $quote['service'] + $quote['vat']);
    }

    public function test_vat_on_top_with_and_without_the_service_charge(): void
    {
        $this->vat('5', false, ['service_kind' => 'percent', 'service_percent' => '10', 'service_vat' => true]);
        // 400 food, 40 charge, 5% of both.
        $this->assertSame([40000, 0, 4000, 2200, 46200], $this->sums($this->bill($this->order(['kacchi' => 2]))));
        $this->assertSame([-40000, -4000, -2200, 46200], [$this->net('4020'), $this->net('4949'), $this->net('2050'), $this->net('1010')]);

        $this->vat('5', false, ['service_kind' => 'percent', 'service_percent' => '10', 'service_vat' => false]);
        $this->assertSame([40000, 0, 4000, 2000, 46000], $this->sums($this->bill($this->order(['kacchi' => 2]))));
        // And back again: the rate of 0% is taken off the charge.
        $this->vat('5', false, ['service_kind' => 'percent', 'service_percent' => '10', 'service_vat' => true]);
        $this->assertSame([40000, 0, 4000, 2200, 46200], $this->sums($this->bill($this->order(['kacchi' => 2]))));
        // Only his own rates are there, not the usual ones.
        $this->assertSame(['0.00', '5.00'], VatRate::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->orderBy('percent')->pluck('percent')->all());
    }

    public function test_vat_inside_the_prices_leaves_the_bill_as_it_was(): void
    {
        $this->vat('15', true, ['service_kind' => 'fixed', 'service_fixed' => '23', 'service_vat' => true]);
        $bill = $this->bill($this->order(['kacchi' => 2]), ['less_type' => 'amount', 'less_value' => '55']);
        // 345.00 holds 45.00, 23.00 holds 3.00.
        $this->assertSame([40000, 5500, 2300, 4800, 36800], $this->sums($bill));
        $this->assertTrue($bill->vat_inside);
        $this->assertSame([-30000, -2000, -4800, 36800], [$this->net('4020'), $this->net('4949'), $this->net('2050'), $this->net('1010')]);

        $this->vat('15', true, ['service_kind' => 'fixed', 'service_fixed' => '23', 'service_vat' => false]);
        $this->assertSame([40000, 5500, 2300, 4500, 36800], $this->sums($this->bill($this->order(['kacchi' => 2]), ['less_type' => 'amount', 'less_value' => '55'])));
    }

    public function test_no_bill_with_a_charge_before_he_says_whether_vat_falls_on_it(): void
    {
        $this->charge('percent', '10');
        // VAT comes on from the common page: he was not asked here.
        $this->business->refresh()->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered'], 'bin' => '123456789'] + $this->business->settings])->save();
        $order = $this->order(['kacchi' => 1]);
        $this->assertTrue(RestSettings::open($this->business, 'table'));
        $this->assertSame('service_vat', $this->refusal(fn () => $this->bill($order)));
        // A parcel has no charge, so nothing is open there.
        $this->assertSame(20000, (int) $this->bill($this->order(['kacchi' => 1], ['kind' => 'parcel', 'table_id' => null]))->voucher->total_paisa);
    }

    public function test_a_table_pays_in_parts_and_the_fixed_charge_comes_to_its_sum(): void
    {
        $this->charge('fixed', '50.01');
        $order = $this->order(['kacchi' => 2, 'kacchi_half' => 1, 'dal' => 1, 'cola' => 3]); // 400 + 110 + 30 + 75 = 615
        $one = $this->bill($order, ['lines' => $this->some($order, ['kacchi' => 1, 'cola' => 1])]);  // 225
        $two = $this->bill($order, ['lines' => $this->some($order, ['kacchi' => 1, 'dal' => 1]), 'less_type' => 'percent', 'less_value' => '10']); // 230

        $this->assertSame([22500, 0, 1830, 0, 24330], $this->sums($one));   // 5001 * 225 / 615 = 1829.6
        $this->assertSame([23000, 2300, 1870, 0, 22570], $this->sums($two)); // 1870.3, by the worth before the discount
        $this->assertSame(['open', 1, 2], [$order->fresh()->state, $one->part, $two->part]);

        // The rule changes in between: this order keeps the one of its first bill.
        $this->charge('percent', '20');
        $three = $this->bill($order);
        $this->assertSame([16000, 0, 1301, 0, 17301], $this->sums($three));
        $this->assertSame([5001, 'billed'], [$one->service_paisa + $two->service_paisa + $three->service_paisa, $order->fresh()->state]);
        $this->assertSame(-5001, $this->net('4949'));
        $this->assertSame([1, 2], $two->lines->pluck('qty')->push(1)->unique()->values()->push(2)->all());

        // The middle one is taken back and made again: it takes what is missing, no paisa more.
        Bills::undo($two, 'ভুল টেবিল, আবার করা হবে', (string) $this->user->id);
        $this->assertSame(['open', -3131], [$order->fresh()->state, $this->net('4949')]);
        $again = $this->bill($order);
        $this->assertSame([23000, 0, 1870, 0, 24870], $this->sums($again));
        $this->assertSame(-5001, $this->net('4949'));

        // Not more than was ordered, and nothing twice.
        $this->assertSame('not_open', $this->refusal(fn () => $this->bill($order)));
        $new = $this->order(['dal' => 2]);
        $this->assertSame('too_many', $this->refusal(fn () => $this->bill($new, ['lines' => $this->some($new, ['dal' => 3])])));
        $this->assertSame('nothing', $this->refusal(fn () => $this->bill($new, ['lines' => $this->some($new, ['dal' => 0])])));
        $this->assertSame('old_form', $this->refusal(fn () => $this->bill($new, ['lines' => $this->some($order, ['dal' => 1]) + $this->some($new, ['dal' => 1])])));
    }

    public function test_a_bill_taken_back_from_any_page_leaves_nothing_in_the_books(): void
    {
        $this->vat('5', false, ['service_kind' => 'percent', 'service_percent' => '10', 'service_vat' => true]);
        $before = $this->books();
        $order = $this->order(['kacchi' => 2, 'cola' => 2]);

        foreach ([
            fn (RestBill $b) => Bills::undo($b, 'ভুল হয়েছে, আবার করব', (string) $this->user->id),
            fn (RestBill $b) => SalesService::reverseSale($b->voucher, 'ভুল হয়েছে, আবার করব', (string) $this->user->id),
            fn (RestBill $b) => Vouchers::reverse($b->voucher, 'ভুল হয়েছে, আবার করব', (string) $this->user->id),
        ] as $undo) {
            $bill = $this->bill($order);
            $this->assertNotSame($before, $this->books());
            $undo($bill);
            $this->assertSame([false, 'open', 2], [$bill->fresh()->stands, $order->fresh()->state, (int) Orders::owed($order)->first()->open()]);
            $this->assertSame($before, $this->books());
            $this->assertSame([[100000, 150000], [100000, 800000]], [$this->held('cola'), $this->held('rice')]);
        }

        $this->assertSame('undone', $this->refusal(fn () => Bills::undo($bill, 'ভুল হয়েছে, আবার করব', (string) $this->user->id)));
        $this->assertSame(3, RestBill::query()->withoutGlobalScopes()->where('stands', false)->count());
    }

    public function test_a_form_sent_twice_makes_one_bill_and_an_old_one_none(): void
    {
        $order = $this->order(['kacchi' => 1]);
        $key = (string) Str::uuid();
        $one = $this->bill($order, ['form_key' => $key]);
        $this->assertTrue($one->is($this->bill($order, ['form_key' => $key])));
        $this->assertSame([1, 1], [RestBill::query()->withoutGlobalScopes()->count(), Voucher::query()->withoutGlobalScopes()->where('voucher_type', 'sale')->count()]);
        $this->assertSame('old_form', $this->refusal(fn () => $this->bill($this->order(['dal' => 1]), ['form_key' => $key])));
        Bills::undo($one, 'ভুল হয়েছে, আবার করব', (string) $this->user->id);
        $this->assertSame('old_form', $this->refusal(fn () => $this->bill($order, ['form_key' => $key])));
    }

    public function test_several_ways_of_paying_change_and_a_customer_who_owes(): void
    {
        $bkash = (string) DB::table('accounts')->where('business_id', $this->business->id)->where('is_payment_account', true)->where('id', '!=', $this->cash())->value('id');
        $bill = $this->bill($this->order(['kacchi' => 2]), ['payments' => [['account_id' => $bkash, 'amount' => '150'], ['account_id' => $this->cash(), 'amount' => '300']], 'auto_pay' => false]);
        $this->assertSame([25000, 15000, 5000], [$this->net('1010'), (int) DB::table('ledger_lines')->where('account_id', $bkash)->sum('debit'), (int) data_get($bill->voucher->meta, 'pos.change_paisa')]);

        // A walk-in pays all of it; nothing of the refused bill stays.
        $order = $this->order(['kacchi' => 1]);
        $this->assertSame('buyer_needed', $this->refusal(fn () => $this->bill($order, ['payments' => [['account_id' => $this->cash(), 'amount' => '100']], 'auto_pay' => false])));
        $this->assertSame(['open', 1], [$order->fresh()->state, RestBill::query()->withoutGlobalScopes()->count()]);
        $due = $this->bill($order, ['customer_name' => 'Rahim', 'customer_mobile' => '01711000222', 'payments' => [['account_id' => $this->cash(), 'amount' => '100']], 'auto_pay' => false]);
        $this->assertSame([10000, 'Rahim'], [(int) $due->voucher->due_paisa, $due->voucher->party->name]);
        $this->assertSame(10000, $this->net('1100'));
    }

    public function test_the_discount_limit_of_the_role_is_held_against_the_food_alone(): void
    {
        $this->charge('fixed', '500');
        $this->business->refresh()->forceFill(['settings' => ['discount_limits' => ['data_entry' => 5]] + $this->business->settings])->save();
        $helper = $this->signInStaff($this->business, 'data_entry');
        $order = $this->order(['kacchi' => 1]);
        $make = fn (string $less) => Bills::make($this->business->fresh(), $order, ['form_key' => (string) Str::uuid(), 'less_type' => 'amount', 'less_value' => $less, 'payments' => [['account_id' => $this->cash(), 'amount' => null]], 'auto_pay' => true], (string) $helper->id);
        // 5% of 200 is 10; 5% of 700 would have been 35.
        $this->assertSame('discount_over_limit', $this->refusal(fn () => $make('10.01')));
        $this->assertSame(1000, $make('10')->less_paisa);
    }

    public function test_a_parcel_in_one_go_and_food_given_back(): void
    {
        $data = ['form_key' => (string) Str::uuid(), 'order' => ['kind' => 'parcel', 'rows' => $this->plates(['kacchi' => 1, 'cola' => 1])], 'payments' => [['account_id' => $this->cash(), 'amount' => null]], 'auto_pay' => true];
        $bill = Bills::make($this->business, null, $data, (string) $this->user->id);
        $this->assertTrue($bill->is(Bills::make($this->business, null, $data, (string) $this->user->id)));
        $this->assertSame(['billed', 'parcel', 1, 1], [$bill->order->state, $bill->order_kind, $bill->order->slips()->count(), Orders::query($this->business)->count()]);
        // Nothing half done: without the money there is no order either.
        try {
            Bills::make($this->business, null, ['form_key' => (string) Str::uuid(), 'payments' => [], 'auto_pay' => false] + $data, (string) $this->user->id);
            $this->fail();
        } catch (SalesException $e) {
            $this->assertSame('buyer_needed', $e->reason);
        }
        $this->assertSame(1, Orders::query($this->business)->count());

        // A sale return: the money goes back, the bill and the order stay, the rice is gone.
        $line = VoucherLine::query()->withoutGlobalScopes()->where('voucher_id', $bill->voucher_id)->where('item_id', $this->goods['kacchi'])->sole();
        SalesService::createReturn($this->business, $bill->voucher->fresh(), ['voucher_date' => '2027-01-20', 'return_reason' => 'other', 'notes' => 'গেস্ট ফেরত দিয়েছেন', 'lines' => [(string) $line->id => ['qty' => '1']], 'refunds' => [['account_id' => $this->cash(), 'amount' => '200']]], (string) $this->user->id);
        $this->assertSame([true, 'billed', 1600], [$bill->fresh()->stands, $bill->order->fresh()->state, $this->net('5945')]);
    }

    public function test_the_counter_must_be_one_he_may_sell_at(): void
    {
        $this->business->forceFill(['settings' => ['pos_shift_required' => true] + ($this->business->settings ?? [])])->save();
        $this->expectException(PosException::class);
        $this->bill($this->order(['dal' => 1]));
    }

    public function test_a_meal_on_the_house_closes_the_order(): void
    {
        $order = $this->order(['kacchi' => 1, 'cola' => 1]);
        $bill = $this->bill($order, ['less_type' => 'percent', 'less_value' => '100']);
        $this->assertSame([[22500, 22500, 0, 0, 0], 'billed'], [$this->sums($bill), $order->fresh()->state]);
        // What was cooked and taken out is a cost all the same.
        $this->assertSame([1500, 1600, 0], [$this->net('5010'), $this->net('5945'), $this->net('4020')]);
        $this->bill($this->order(['dal' => 1]), ['less_type' => 'percent', 'less_value' => '100']);
    }

    public function test_a_long_bill_is_quick(): void
    {
        $order = $this->order(['kacchi' => 3, 'kacchi_half' => 2, 'dal' => 4, 'cola' => 5]);
        DB::enableQueryLog();
        Bills::quote($this->business, $order, [], (string) $this->user->id);
        $this->assertLessThan(40, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }
}
