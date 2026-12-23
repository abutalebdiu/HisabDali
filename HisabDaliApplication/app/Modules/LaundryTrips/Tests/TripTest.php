<?php

namespace App\Modules\LaundryTrips\Tests;

use App\Models\AuditLog;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryTrips\Support\TripMoney;
use App\Modules\LaundryTrips\Support\Trips;
use App\Modules\LaundryWork\Support\Work;
use App\Modules\LaundryWork\Support\WorkException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M43.04 Trips and the money that was taken at the door. Added by hand (batch 27). */
class TripTest extends TestCase
{
    use RefreshDatabase, TripSetup;

    public function test_fetched_clothes_become_an_order_with_the_charge_of_the_area(): void
    {
        $area = $this->area('বাজার পাড়া', 40, 500);
        $trip = $this->fetch(['area_id' => $area->id, 'keep_address' => true]);
        $this->assertSame(['LV-১', 4000, 'asked', 'রাশেদা বেগম'], [$trip->number(), $trip->fee_paisa, $trip->state, $trip->customer_name]);
        $this->assertSame('বাসা ৫, রোড ২', $this->rasheda->fresh()->address);
        Trips::start($trip);
        $this->assertSame('done', Trips::fetched($trip, $this->laundryUserId)->state);
        $this->assertNotNull(Trips::toOrder($this->laundry, (string) $trip->id));

        // ৳240 of clothes: the charge goes on top. A second order of the same trip pays no charge.
        $order = $this->laundryOrder(null, ['trip_id' => (string) $trip->id])->fresh();
        $this->assertSame([4000, 28000, (string) $trip->id], [$order->carry_paisa, $order->total_paisa, $order->trip_id]);
        $this->assertSame((string) $order->id, $trip->fresh()->order_id);
        $this->assertNull(Trips::toOrder($this->laundry, (string) $trip->id));
        $second = $this->laundryOrder(null, ['trip_id' => (string) $trip->id])->fresh();
        $this->assertSame([0, null], [$second->carry_paisa, $second->trip_id]);
        $this->refused('ordered', fn () => Trips::back($trip, $this->laundryUserId));

        // From ৳500 on it is free; a charge that was typed is taken all the same.
        $many = [$this->clothes($this->saree, $this->dryWash, 4)];
        $this->assertSame(0, $this->laundryOrder($many, ['trip_id' => (string) $this->fetch(['area_id' => $area->id])->id])->fresh()->carry_paisa);
        $this->assertSame(1500, $this->laundryOrder($many, ['trip_id' => (string) $this->fetch(['area_id' => $area->id, 'fee_paisa' => 1500])->id])->fresh()->carry_paisa);
    }

    public function test_whose_clothes_they_are_and_where(): void
    {
        $trip = $this->fetch(['party_id' => null, 'mobile' => '+8801711556677', 'name' => 'রাশেদা']);
        $this->assertSame((string) $this->rasheda->id, $trip->party_id);
        $new = $this->fetch(['party_id' => null, 'mobile' => '+8801911000009', 'name' => 'নতুন গ্রাহক']);
        $this->assertSame([null, 'নতুন গ্রাহক'], [$new->party_id, $new->customer_name]);
        // The customer's own address is used where none was written, and is not changed by a trip.
        $this->rasheda->forceFill(['address' => 'পুরোনো বাসা'])->save();
        $this->assertSame('পুরোনো বাসা', $this->fetch(['address' => ''])->address);
        $this->fetch(['address' => 'অফিসে', 'keep_address' => true]);
        $this->assertSame('পুরোনো বাসা', $this->rasheda->fresh()->address);

        foreach (['mobile' => ['party_id' => null, 'name' => 'ক', 'mobile' => null], 'name' => ['party_id' => null, 'mobile' => '+8801911000010'], 'address' => ['party_id' => null, 'name' => 'ক', 'mobile' => '+8801911000010', 'address' => ' '],
            'day' => ['day' => '2026-12-22'], 'times' => ['from_time' => '12:00', 'to_time' => '10:00'], 'who' => ['who' => 'p:'.Str::uuid()], 'area' => ['area_id' => (string) Str::uuid()], 'customer' => ['party_id' => (string) Str::uuid()]] as $reason => $data) {
            $this->refused($reason, fn () => $this->fetch($data));
        }

        // Neither name, mobile nor address in the log.
        $log = AuditLog::query()->where('event', 'like', 'service.laundry.trip.%')->get()->map(fn ($l) => $l->summary.json_encode([$l->changes, $l->meta], JSON_UNESCAPED_UNICODE))->implode(' ');
        $this->assertDoesNotMatchRegularExpression('/রাশেদা|1711556677|বাসা|অফিসে/u', $log);
    }

    public function test_an_order_is_brought_and_the_money_stays_with_the_person_until_the_counter_has_it(): void
    {
        [$order, $trip] = $this->bring(['fee_paisa' => 3000]);
        $this->assertSame(27000, $order->fresh()->total_paisa);
        $this->refused('one_bring', fn () => $this->ask(['kind' => 'bring', 'order_id' => (string) $order->id]));
        $this->refused('not_ready', fn () => Trips::start($trip));
        Work::ready($order, $this->laundryUserId);
        Trips::start($trip);
        $vouchers = DB::table('vouchers')->count();
        Trips::brought($trip, $this->pieces($order), 'ছেলে', 27000, $this->laundryUserId);
        $this->assertSame(['delivered', 'done', 'ছেলে'], [$order->fresh()->state, $trip->fresh()->state, $trip->fresh()->person]);
        // Nothing is in the books yet; the person has it.
        $this->assertSame($vouchers, DB::table('vouchers')->count());
        $this->assertSame(27000, TripMoney::hand($this->laundry, 'p:'.$this->jamal->id));
        [$one] = TripMoney::people($this->laundry);
        $this->assertSame(['জামাল মিয়া', 27000, 1], [$one['name'], $one['hand'], $one['trips']->count()]);
        // The hand-over is undone on the trip, not on the board.
        try {
            Work::undo($order, $this->laundryUserId);
            $this->fail('undone');
        } catch (WorkException $e) {
            $this->assertSame('by_trip', $e->reason);
        }

        $key = (string) Str::uuid();
        $cash = $this->laundryBalance('1010');
        $made = TripMoney::receive($trip, 27000, $this->laundryCash, $key, $this->laundryUserId);
        TripMoney::receive($trip, 27000, $this->laundryCash, $key, $this->laundryUserId);
        $this->assertSame([27000, false, 1], [$made['trip']->received_paisa, $made['trip']->open_money, $trip->receipts()->count()]);
        $figures = Bills::figures($order->fresh());
        $this->assertSame([true, 0, 27000], [$figures['billed'], $figures['due'], $figures['total']]);
        $this->assertSame(27000, $this->laundryBalance('1010') - $cash);
        $this->assertSame([], TripMoney::people($this->laundry));
        $this->refused('money', fn () => Trips::back($trip, $this->laundryUserId));
        $this->refused('nothing_open', fn () => TripMoney::receive($trip, 0, $this->laundryCash, (string) Str::uuid(), $this->laundryUserId));
        $this->refused('nothing_due', fn () => TripMoney::receive($trip, 100, $this->laundryCash, (string) Str::uuid(), $this->laundryUserId));
    }

    public function test_less_or_more_than_noted_stays_open_until_it_is_settled(): void
    {
        [$order, $trip] = $this->brought(24000);
        TripMoney::receive($trip, 20000, $this->laundryCash, (string) Str::uuid(), $this->laundryUserId);
        $this->assertSame([true, 4000], [$trip->fresh()->open_money, TripMoney::hand($this->laundry, 'p:'.$this->jamal->id)]);
        $this->assertStringContainsString('৳৪০', TripMoney::gap($trip->fresh()));
        // The customer's order shows the rest as owed, on the account.
        $this->assertSame(4000, Bills::figures($order->fresh())['due']);
        // More of it comes later: a collection against the same bill.
        TripMoney::receive($trip, 3000, $this->laundryCash, (string) Str::uuid(), $this->laundryUserId);
        $this->assertSame([1000, true], [Bills::figures($order->fresh())['due'], $trip->fresh()->open_money]);
        $this->refused('too_much', fn () => TripMoney::receive($trip, 5000, $this->laundryCash, (string) Str::uuid(), $this->laundryUserId));
        $this->refused('why', fn () => TripMoney::settle($trip, ' ', $this->laundryUserId));
        $books = DB::table('ledger_lines')->count();
        TripMoney::settle($trip, 'গ্রাহক ১০ টাকা কম দিয়েছেন', $this->laundryUserId);
        $this->assertSame([false, $books, []], [$trip->fresh()->open_money, DB::table('ledger_lines')->count(), TripMoney::people($this->laundry)]);

        // More than was noted: said, and open until somebody writes why.
        [, $other] = $this->brought(20000);
        TripMoney::receive($other, 24000, $this->laundryCash, (string) Str::uuid(), $this->laundryUserId);
        $this->assertSame([true, -4000, 0], [$other->fresh()->open_money, $other->fresh()->inHand(), TripMoney::hand($this->laundry, 'p:'.$this->jamal->id)]);
        $this->assertStringContainsString('৳৪০', TripMoney::gap($other->fresh()));
    }

    public function test_nothing_was_paid_at_the_door(): void
    {
        [$order, $trip] = $this->brought(0);
        // The bill is still missing: it stands on the counter's list.
        $this->assertSame([(string) $trip->id], TripMoney::open($this->laundry)->pluck('id')->all());
        TripMoney::receive($trip, 0, $this->laundryCash, (string) Str::uuid(), $this->laundryUserId);
        $this->assertSame([true, 24000], [Bills::figures($order->fresh())['billed'], $this->laundryBalance('1100', (string) $this->rasheda->id)]);
        $this->assertSame(0, TripMoney::open($this->laundry)->count());
    }

    public function test_a_bill_that_was_made_before_takes_no_charge_and_gets_a_collection(): void
    {
        $order = $this->laundryOrder();
        Bills::create($order, [], $this->laundryUserId);
        $trip = $this->ask(['kind' => 'bring', 'order_id' => (string) $order->id, 'fee_paisa' => 3000]);
        $this->assertSame([0, 24000], [$trip->fee_paisa, $order->fresh()->total_paisa]);
        Work::ready($order, $this->laundryUserId);
        Trips::brought($trip, $this->pieces($order), null, 24000, $this->laundryUserId);
        TripMoney::receive($trip, 24000, $this->laundryCash, (string) Str::uuid(), $this->laundryUserId);
        $this->assertSame([0, 0], [Bills::figures($order->fresh())['due'], $this->laundryBalance('1100', (string) $this->rasheda->id)]);

        // Its voucher is reversed on the general page: the order owes again; what the person handed in is still true.
        $voucher = $trip->receipts()->sole()->voucher;
        Vouchers::reverse($voucher, 'ভুল হয়েছে', $this->laundryUserId);
        $this->assertSame([24000, 24000, false], [Bills::figures($order->fresh())['due'], $trip->fresh()->received_paisa, $trip->fresh()->open_money]);
    }

    public function test_nobody_at_home_back_and_cancelled(): void
    {
        [$order, $trip] = $this->bring(['fee_paisa' => 3000]);
        Work::ready($order, $this->laundryUserId);
        Trips::notHome(Trips::start($trip));
        $this->assertSame(['not_home', 1], [$trip->fresh()->state, $trip->fresh()->misses]);
        $this->refused('day', fn () => Trips::again($trip, '2026-12-01'));
        $again = Trips::again($trip, '2026-12-24');
        $this->assertSame(['asked', '2026-12-24'], [$again->state, $again->dayText()]);
        $this->laundryClock('2026-12-24 10:00');
        Trips::start($trip);
        Trips::brought($trip, $this->pieces($order), null, 5000, $this->laundryUserId);
        Trips::back($trip, $this->laundryUserId);
        $this->assertSame(['on_way', 0, false, 'ready'], [$trip->fresh()->state, $trip->fresh()->taken_paisa, $trip->fresh()->open_money, $order->fresh()->state]);
        // Called off: its charge goes from the order, a charge written on the order itself stays.
        $this->assertSame(3000, $order->fresh()->carry_paisa);
        Trips::cancel($trip, 'নিজে এসে নেবেন');
        $this->assertSame(0, $order->fresh()->carry_paisa);
        $this->refused('state', fn () => Trips::start($trip));
        // Now it can be asked for again.
        $this->assertSame('asked', $this->ask(['kind' => 'bring', 'order_id' => (string) $order->id, 'day' => '2026-12-24'])->state);
    }

    public function test_the_database_lets_an_order_go_out_only_once(): void
    {
        [, $trip] = $this->bring();
        $row = (array) DB::table('laundry_trips')->where('id', $trip->id)->first();
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('laundry_trips')->insert(['id' => (string) Str::uuid(), 'no' => 99, 'form_key' => (string) Str::uuid()] + $row);
    }

    public function test_a_change_moves_the_charge_and_money_needs_a_person(): void
    {
        [$order, $trip] = $this->bring(['fee_paisa' => 3000, 'who' => null]);
        Trips::change($trip, ['fee_paisa' => 5000, 'address' => 'নতুন বাসা', 'day' => '2026-12-23', 'who' => null]);
        $this->assertSame([5000, 'নতুন বাসা'], [$order->fresh()->carry_paisa, $trip->fresh()->address]);
        Work::ready($order, $this->laundryUserId);
        $this->refused('who_has_it', fn () => Trips::brought($trip, $this->pieces($order), null, 100, $this->laundryUserId));
        $member = array_key_last(Trips::people($this->laundry));
        $this->assertStringStartsWith('m:', $member);
        Trips::change($trip, ['fee_paisa' => 5000, 'address' => 'নতুন বাসা', 'day' => '2026-12-23', 'who' => $member]);
        Trips::brought($trip, $this->pieces($order), null, 100, $this->laundryUserId);
        $this->assertSame(100, TripMoney::hand($this->laundry, $member));
        // The login goes with the account; the trip stays.
        Trips::forget($this->laundryUserId);
        $this->assertSame([null, null, true], [$trip->fresh()->membership_id, $trip->fresh()->worker_name, $trip->fresh()->open_money]);
        // Two forms with the same key are one trip.
        $key = (string) Str::uuid();
        $this->assertTrue($this->fetch(['key' => $key])->is($this->fetch(['key' => $key])));
    }

    public function test_an_order_that_is_cancelled_is_not_brought(): void
    {
        [$order, $trip] = $this->bring();
        Work::ready($order, $this->laundryUserId);
        $pieces = $this->pieces($order);
        Orders::cancel($order, 'দরকার নেই', $this->laundryUserId);
        $this->refused('order_over', fn () => Trips::brought($trip, $pieces, null, 0, $this->laundryUserId));
        $this->refused('not_ready', fn () => Trips::start($trip));
        $this->assertSame('cancelled', Trips::cancel($trip, null)->state);
        $this->refused('order_over', fn () => $this->ask(['kind' => 'bring', 'order_id' => (string) $order->id]));
    }

    public function test_old_addresses_go_at_night(): void
    {
        $old = $this->fetch(['note' => 'লাল গেট']);
        $this->laundryClock('2027-05-01 03:25');
        LaundrySettings::save($this->laundry, ['trip_keep_months' => 6]);
        $this->assertSame(0, Trips::purge());
        $new = $this->fetch(['day' => '2027-05-01']);
        $this->laundryClock('2027-06-25 03:25');
        $this->assertSame(1, Trips::purge());
        $this->assertSame([null, null, null, 'রাশেদা বেগম'], [$old->fresh()->address, $old->fresh()->mobile, $old->fresh()->note, $old->fresh()->customer_name]);
        $this->assertNotNull($new->fresh()->address);
        $this->assertSame(0, Trips::purge());
    }
}
