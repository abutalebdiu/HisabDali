<?php

namespace App\Modules\EventMoney\Tests;

use App\Models\Voucher;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventBookings\Support\Calendar;
use App\Modules\EventBookings\Tests\EventSetup;
use App\Modules\EventCosts\Support\EventSums;
use App\Modules\EventHalls\Support\Shifts;
use App\Modules\EventMoney\Support\EventDues;
use App\Modules\EventMoney\Support\EventMoney;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M68 Nights that run into the next day, papers taken back in every order, odd paisa: found by the review of money and time. Added by hand (batch 40). */
class EventMoneyEdgesTest extends TestCase
{
    use EventSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvents();
    }

    /** @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid()];
    }

    private function assertBooks(): void
    {
        $sum = 0;

        foreach (EventMoney::figuresOf($this->centre, Bookings::query($this->centre)->get()) as $m) {
            $sum += $m['billed'] - $m['paid'];
        }

        $this->assertSame($this->owed(), $sum);
    }

    public function test_a_night_that_runs_into_a_shift_of_the_next_day(): void
    {
        $early = Shifts::save($this->centre, null, ['name' => 'ভোর', 'from_time' => '00:30', 'to_time' => '06:00', 'whole_day' => false, 'sort' => 4, 'is_active' => true], $this->by);
        $night = $this->booking(); // 12 February, 18:00 to 01:00
        $this->refused('event_bookings.taken', fn () => $this->booking(['event_on' => '2027-02-13', 'shift_id' => (string) $early->id]));
        // Another hall, the next noon, a whole day without hours: nothing overlaps by what was typed.
        $this->booking(['event_on' => '2027-02-13', 'shift_id' => (string) $early->id, 'hall_id' => (string) $this->upper->id]);
        $this->booking(['event_on' => '2027-02-13', 'shift_id' => (string) $this->noon->id]);
        $this->booking(['event_on' => '2027-02-11', 'shift_id' => (string) $this->whole->id]);

        // The other way round: the early one is there first, and a day that is moved is looked at too.
        $this->booking(['event_on' => '2027-02-20', 'shift_id' => (string) $early->id]);
        $this->refused('event_bookings.taken', fn () => $this->booking(['event_on' => '2027-02-19']));
        $this->refused('event_bookings.taken', fn () => Bookings::change($night, ['event_on' => '2027-02-19', 'own_price' => true, 'sees' => true], $this->by));

        // The calendar and the answer on the telephone say the same.
        $slot = fn (array $halls, int $i) => $halls[0]['slots'][$i]['booking']?->getKey();
        $this->assertSame((string) $night->id, (string) $slot(Calendar::free($this->centre, '2027-02-13')['halls'], 3));
        $this->assertSame((string) $night->id, (string) $slot(Calendar::month($this->centre, '2027-02')['days'][12]['halls'], 3));
        $this->assertNotNull($slot(Calendar::free($this->centre, '2027-02-19')['halls'], 1));
        $this->assertNull($slot(Calendar::free($this->centre, '2027-02-19')['halls'], 0));
    }

    public function test_papers_go_in_every_order_and_nothing_is_counted_twice(): void
    {
        $booking = $this->booking(['event_on' => '2026-12-28']);
        $first = EventMoney::take($booking, $this->form(['amount' => '40000']), $this->by);
        EventMoney::bill($booking, $this->form(['amount' => '90000']), $this->by);
        $this->assertSame([0, 0], [$this->owed(), EventMoney::figures($booking->fresh())['due']]);

        // Money first, then the bill, then billed again.
        Vouchers::reverse($first, 'ভুল টাকা লেখা হয়েছিল', $this->by);
        $this->assertSame(4000000, EventMoney::figures($booking->fresh())['due']);
        $this->assertBooks();
        EventMoney::undoBill($booking, 'আবার লেখা হবে', $this->by);
        $this->assertSame([9000000, 9000000], array_values(array_intersect_key(EventMoney::figures($booking->fresh()), ['paid' => 1, 'free' => 1])));
        $this->assertBooks();

        // It cost less than was paid: what is over goes back, and the bill is taken back after that.
        Bookings::change($booking, ['guests' => 100, 'packages' => [], 'own_price' => true, 'sees' => true], $this->by);
        EventMoney::bill($booking, $this->form(), $this->by);
        $this->assertSame(1000000, EventMoney::figures($booking->fresh())['over']);
        EventMoney::settleOver($booking, 1000000, false, null, $this->by, (string) Str::uuid());
        $back = Voucher::query()->where('voucher_type', 'advance_back')->firstOrFail();
        EventMoney::undoBill($booking, 'আবার লেখা হবে', $this->by);
        $this->assertSame(8000000, EventMoney::figures($booking->fresh())['paid']);
        $this->assertBooks();
        EventMoney::bill($booking, $this->form(), $this->by);
        $this->assertSame([0, 0], array_values(array_intersect_key(EventMoney::figures($booking->fresh()), ['due' => 1, 'over' => 1])));
        Vouchers::reverse($back, 'টাকা ফেরত নেননি', $this->by);
        $this->assertSame(1000000, EventMoney::figures($booking->fresh())['over']);
        $this->assertBooks();
    }

    public function test_a_part_of_the_bill_that_comes_off_on_the_common_page(): void
    {
        $booking = $this->booking(['event_on' => '2026-12-28']);
        EventMoney::bill($booking, $this->form(['amount' => '130000']), $this->by);
        $sale = $booking->fresh()->bill;
        $line = SalesBook::lines($sale, 'item')->firstWhere('qty', 200);
        $return = SalesService::createReturn($this->centre, $sale, ['voucher_date' => '2026-12-29', 'return_reason' => 'কম অতিথি', 'lines' => [(string) $line->id => ['qty' => '20']], 'refunds' => []], $this->by);
        $this->assertSame([12000000, 1000000], array_values(array_intersect_key(EventMoney::figures($booking->fresh()), ['total' => 1, 'over' => 1])));
        $this->assertBooks();
        EventMoney::settleOver($booking, 1000000, false, null, $this->by, (string) Str::uuid());
        $this->assertSame([0, 0], [$this->owed(), EventMoney::figures($booking->fresh())['over']]);
        SalesService::reverseReturn($return, 'ফেরত ভুল ছিল', $this->by);
        $this->assertSame([1000000, 1000000], [$this->owed(), EventMoney::figures($booking->fresh())['due']]);
        $this->assertBooks();
    }

    public function test_money_of_one_event_never_pays_another_or_a_sale(): void
    {
        $one = $this->booking(['event_on' => '2026-12-28']);
        $two = $this->booking(['event_on' => '2026-12-27', 'shift_id' => (string) $this->noon->id]);
        EventMoney::take($one, $this->form(['amount' => '50000']), $this->by);
        EventMoney::bill($two, $this->form(), $this->by);
        $this->assertSame([12000000, 5000000], [EventMoney::figures($two->fresh())['due'], EventMoney::figures($one)['paid']]);
        // An ordinary collection goes to what is billed, not to the advance of an event.
        SalesService::createCollection($this->centre, ['party_id' => (string) $this->hasan->id, 'voucher_date' => '2026-12-29', 'payments' => [['account_id' => $this->cash, 'amount' => '1000']]], $this->by);
        $this->assertSame([11900000, 8000000], [EventMoney::figures($two->fresh())['due'], EventMoney::figures($one)['due']]);
        $this->assertBooks();
        EventMoney::callOff($one, $this->form(['reason' => 'হচ্ছে না', 'keep_paisa' => 2000000, 'back_paisa' => 0]), $this->by);
        $this->assertSame([3000000, 11900000], [EventMoney::figures($one->fresh())['over'], EventMoney::figures($two->fresh())['due']]);
        $this->assertBooks();
    }

    public function test_what_is_owed_for_one_event_is_told_beside_the_advance_for_another(): void
    {
        $done = $this->booking(['event_on' => '2026-12-28']);
        EventMoney::take($done, $this->form(['amount' => '120000']), $this->by);
        EventMoney::bill($done, $this->form(), $this->by);
        $next = $this->booking();
        EventMoney::take($next, $this->form(['amount' => '10000']), $this->by);
        // By the books he is even: ৳10,000 owed, ৳10,000 ahead. The list still tells both.
        $this->assertSame(0, $this->owed());
        $rows = EventDues::board($this->centre, 'all')['rows'];
        $this->assertSame([(string) $done->id => 1000000, (string) $next->id => 12000000], $rows->mapWithKeys(fn (array $r) => [(string) $r['booking']->id => $r['sum']])->all());
    }

    public function test_odd_paisa_a_discount_and_vat_are_the_same_before_and_on_the_bill(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->centre->getKey(), 'name' => 'ভ্যাট', 'percent' => 7.5, 'kind' => 'standard', 'active' => true]);

        foreach ([false, true] as $i => $inside) {
            $this->centre->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => $inside]] + (array) $this->centre->fresh()->settings])->save();
            $booking = $this->booking(['event_on' => '2026-12-2'.(8 - $i), 'guests' => 133, 'hall_rate_paisa' => 1234567, 'packages' => [['package_id' => (string) $this->menu->id, 'rate_paisa' => 33333]],
                'extras' => [['name' => 'মিষ্টি', 'unit' => 'per_guest', 'rate_paisa' => 3107], ['name' => 'জেনারেটর', 'unit' => 'fixed', 'qty' => 3, 'rate_paisa' => 100001]], 'discount_type' => 'percent', 'discount_value' => '3.33']);
            $told = EventMoney::figures($booking);
            EventMoney::bill($booking, $this->form(['amount' => Money::toTaka($told['due'])]), $this->by);
            $now = EventMoney::figures($booking->fresh());
            $this->assertSame([$told['total'], $told['vat'], 0, 0], [$now['total'], $now['vat'], $now['due'], $now['over']]);
            $this->assertSame(0, $this->owed());
            // A discount is less income, never a cost of the event.
            $this->assertSame(0, EventSums::sums((string) $this->centre->id, [(string) $booking->operation_id])[(string) $booking->operation_id]['cost']);
            $this->assertSame($told['total'] - $told['vat'], (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.account_type', 'income')->where('l.operation_id', $booking->operation_id)->sum(DB::raw('l.credit - l.debit')));
        }
    }

    public function test_a_percent_that_was_agreed_is_not_asked_about_when_the_guests_change(): void
    {
        $booking = $this->booking(['packages' => [], 'hall_rate_paisa' => 2010, 'extras' => [['name' => 'পান', 'unit' => 'per_guest', 'rate_paisa' => 5]], 'guests' => 201, 'discount_type' => 'percent', 'discount_value' => '10']);
        $staff = $this->only(['service.events.booking.view', 'service.events.booking.manage']);

        foreach ([200, 199, 198, 197, 195, 193, 191, 150, 101] as $guests) {
            Bookings::change($booking, ['guests' => $guests], (string) $staff->getKey());
        }

        $this->assertSame($this->by, (string) $booking->fresh()->discount_by);
    }

    public function test_who_agreed_to_the_discount_has_left_and_the_event_is_billed_all_the_same(): void
    {
        $gone = $this->signInStaff($this->centre, 'manager');
        $booking = Bookings::create($this->centre, $this->typed(['event_on' => '2026-12-28', 'discount_type' => 'percent', 'discount_value' => '1']), (string) $gone->getKey());
        $this->assertSame((string) $gone->getKey(), (string) $booking->discount_by);
        DB::table('memberships')->where('user_id', $gone->getKey())->where('business_id', $this->centre->id)->update(['status' => 'removed']);
        EventMoney::bill($booking, $this->form(), $this->by);
        $this->assertSame([EventBooking::DONE, 12870000], [$booking->fresh()->state, EventMoney::figures($booking->fresh())['total']]);
    }

    public function test_a_bill_in_a_closed_month_is_refused_and_can_stand_on_a_later_day(): void
    {
        $booking = $this->booking(['event_on' => '2026-12-28']);
        EventMoney::take($booking, $this->form(['amount' => '1000']), $this->by);
        $this->clock('2027-01-05 10:00');
        DB::table('businesses')->where('id', $this->centre->id)->update(['lock_date' => '2026-12-31']);

        try {
            EventMoney::bill($booking, $this->form(['amount' => '500']), $this->by);
            $this->fail('billed in a closed month');
        } catch (\Throwable $e) {
            $this->assertNotNull(Vouchers::message($e), $e->getMessage());
        }

        $this->assertSame([EventBooking::BOOKED, 100000], [$booking->fresh()->state, EventMoney::figures($booking->fresh())['paid']]);
        EventMoney::bill($booking, $this->form(['billed_on' => '2027-01-02']), $this->by);
        $this->assertSame('2027-01-02', $booking->fresh()->billed_on->toDateString());
        $this->assertBooks();
    }
}
