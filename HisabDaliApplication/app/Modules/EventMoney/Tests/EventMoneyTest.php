<?php

namespace App\Modules\EventMoney\Tests;

use App\Models\Voucher;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventBookings\Tests\EventSetup;
use App\Modules\EventMoney\Support\EventDues;
use App\Modules\EventMoney\Support\EventMoney;
use App\Modules\EventMoney\Support\EventRules;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M68.03 Advance, bill, calling off: the page says what the books say, also when a paper is taken back elsewhere. Added by hand (batch 40). */
class EventMoneyTest extends TestCase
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

    private function rules(array $more = []): void
    {
        EventRules::save($this->centre, $more + ['advance_type' => 'percent', 'advance_value' => '30', 'rest' => 'before', 'rest_days' => 7, 'cancel' => [['days' => 0, 'percent' => '100', 'words' => null], ['days' => 30, 'percent' => '20', 'words' => null]], 'move' => null]);
    }

    /** What the page says of all bookings is what the customer owes by the books. */
    private function assertBooks(): void
    {
        $sum = 0;

        foreach (EventMoney::figuresOf($this->centre, Bookings::query($this->centre)->get()) as $m) {
            $sum += $m['billed'] - ($m['paid'] - $m['free']) - $m['free'];
        }

        $this->assertSame($this->owed(), $sum);
    }

    public function test_an_advance_is_no_income_until_the_bill(): void
    {
        $booking = $this->booking();
        $form = $this->form(['amount' => '50000']);
        $first = EventMoney::take($booking, $form, $this->by);
        $this->assertSame((string) $first->id, (string) EventMoney::take($booking, $form, $this->by)->id);
        $this->assertSame(-5000000, $this->owed());
        $this->assertSame(0, $this->balance('4090'));
        $this->assertSame([13000000, 5000000, 8000000], array_values(array_intersect_key(EventMoney::figures($booking), ['total' => 1, 'paid' => 1, 'due' => 1])));
        $this->refused('event_money.over_left', fn () => EventMoney::take($booking, $this->form(['amount' => '80001']), $this->by));
        $this->refused('event_money.too_early', fn () => EventMoney::bill($booking, $this->form(), $this->by));
        $this->assertBooks();

        // The event took place: one sale on its day, the advance set against it, the rest owed.
        $this->clock('2027-02-13 10:00');
        $form = $this->form(['amount' => '30000']);
        EventMoney::bill($booking, $form, $this->by);
        EventMoney::bill($booking, $form, $this->by);
        $booking = $booking->fresh();
        $this->assertSame([EventBooking::DONE, 'completed'], [$booking->state, $booking->operation->status]);
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'sale')->count());
        $this->assertSame('2027-02-12', substr((string) $booking->bill->voucher_date, 0, 10));
        $this->assertSame((string) $booking->operation_id, (string) $booking->bill->operation_id);
        $this->assertSame(13000000, (int) $booking->bill->total_paisa);
        $this->assertSame(5000000, $this->owed());
        // The income carries the event (needed for the profit of an event).
        $this->assertSame(13000000, (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.code', 'like', '4%')->where('ledger_lines.operation_id', $booking->operation_id)->sum('credit'));
        $this->assertBooks();

        EventMoney::take($booking, $this->form(['amount' => '50000']), $this->by);
        $this->assertSame([0, 0], [$this->owed(), EventMoney::figures($booking)['due']]);
    }

    public function test_a_bill_taken_back_here_or_from_any_page(): void
    {
        $booking = $this->booking(['event_on' => '2026-12-28']);
        EventMoney::take($booking, $this->form(['amount' => '40000']), $this->by);
        EventMoney::bill($booking, $this->form(), $this->by);
        $this->assertSame(9000000, $this->owed());

        $this->refused('event_money.reason', fn () => EventMoney::undoBill($booking, 'x', $this->by));
        EventMoney::undoBill($booking, 'অতিথি বেশি ছিল', $this->by);
        $this->assertSame([EventBooking::BOOKED, 'active', null], [$booking->fresh()->state, $booking->operation->fresh()->status, $booking->fresh()->voucher_id]);
        $this->assertSame(-4000000, $this->owed());
        $this->assertSame(4000000, EventMoney::figures($booking->fresh())['free']);

        // Guests put right, billed again, then taken back from the common page of the voucher.
        Bookings::change($booking, ['guests' => 220, 'own_price' => true, 'sees' => true], $this->by);
        EventMoney::bill($booking, $this->form(), $this->by);
        $this->assertSame(10000000, $this->owed());
        Vouchers::reverse($booking->fresh()->bill, 'ভুল করে বিল করা হয়েছে', $this->by);
        $this->assertSame(EventBooking::BOOKED, $booking->fresh()->state);
        $this->assertSame([4000000, 10000000], [EventMoney::figures($booking->fresh())['paid'], EventMoney::figures($booking->fresh())['due']]);
        $this->assertBooks();
    }

    public function test_calling_off_by_the_rules_of_the_day_of_booking(): void
    {
        $this->rules();
        $booking = $this->booking();
        EventMoney::take($booking, $this->form(['amount' => '40000']), $this->by);
        // Other rules afterwards do not touch it.
        $this->rules(['cancel' => [['days' => 0, 'percent' => '100', 'words' => null]]]);
        $cash = $this->balance('1010');

        // 45 days before: 20% is kept.
        $this->refused('event_money.why', fn () => EventMoney::callOff($booking, $this->form(['reason' => 'তারিখ মেলেনি', 'keep_paisa' => 0, 'back_paisa' => 4000000]), $this->by));
        $this->refused('event_money.keep_over', fn () => EventMoney::callOff($booking, $this->form(['reason' => 'তারিখ মেলেনি', 'keep_paisa' => 800000, 'back_paisa' => 3200001]), $this->by));
        EventMoney::callOff($booking, $this->form(['reason' => 'তারিখ মেলেনি', 'keep_paisa' => 800000, 'back_paisa' => 3000000]), $this->by);
        $booking = $booking->fresh();
        $this->assertSame([EventBooking::CANCELLED, 'cancelled'], [$booking->state, $booking->operation->status]);
        $this->assertSame([-800000, $cash - 3000000, -200000], [$this->balance('4090'), $this->balance('1010'), $this->owed()]);
        $this->assertSame((string) $booking->operation_id, (string) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.code', '4090')->value('ledger_lines.operation_id'));
        $money = EventMoney::figures($booking);
        $this->assertSame([0, 200000, 800000, 3000000], [$money['total'], $money['over'], $money['kept'], $money['back']]);
        $this->assertBooks();
        // The place is free at once.
        $this->booking();

        // The rest later; the same form twice pays once.
        $form = $this->form();
        $this->refused('event_money.back_over', fn () => EventMoney::settleOver($booking, 200001, false, null, $this->by, $form['form_key']));
        EventMoney::settleOver($booking, 150000, false, null, $this->by, $form['form_key']);
        EventMoney::settleOver($booking, 150000, false, null, $this->by, $form['form_key']);
        $this->assertSame(50000, EventMoney::figures($booking)['over']);
        EventMoney::settleOver($booking, 50000, true, null, $this->by, (string) Str::uuid());
        $this->assertSame([0, -850000], [$this->owed(), $this->balance('4090')]);
        $this->refused('event_money.nothing_left', fn () => EventMoney::settleOver($booking, 1, true, null, $this->by, (string) Str::uuid()));
        $this->assertBooks();
    }

    public function test_papers_of_a_cancelled_booking_taken_back_elsewhere(): void
    {
        $booking = $this->booking();
        $paid = EventMoney::take($booking, $this->form(['amount' => '40000']), $this->by);
        EventMoney::callOff($booking, $this->form(['reason' => 'তারিখ মেলেনি', 'keep_paisa' => 1000000, 'back_paisa' => 3000000]), $this->by);

        try {
            Vouchers::reverse($paid->fresh(), 'ভুল করে লেখা হয়েছিল', $this->by);
            $this->fail('Money that went back cannot be taken off a second time.');
        } catch (VoucherException $e) {
            $this->assertStringNotContainsString('.errors.', $e->getMessage());
        }

        foreach (Voucher::query()->whereIn('voucher_type', ['advance_back', 'income'])->get() as $paper) {
            Vouchers::reverse($paper, 'ভুল করে লেখা হয়েছিল', $this->by);
        }

        $money = EventMoney::figures($booking->fresh());
        $this->assertSame([4000000, 0, 0], [$money['over'], $money['kept'], $money['back']]);
        $this->assertSame(-4000000, $this->owed());
        $this->assertBooks();
        Vouchers::reverse($paid->fresh(), 'ভুল করে লেখা হয়েছিল', $this->by);
        $this->assertSame([0, 0], [$this->owed(), EventMoney::figures($booking->fresh())['over']]);
    }

    public function test_the_rules_by_days(): void
    {
        $this->rules();
        $rules = EventRules::of($this->centre);
        $this->assertSame(200000, EventRules::kept($rules, '2027-02-12', '2027-01-13', 1000000)); // 30 days
        $this->assertSame(1000000, EventRules::kept($rules, '2027-02-12', '2027-01-14', 1000000)); // 29 days
        $this->assertNull(EventRules::kept($rules, '2027-02-12', '2027-02-13', 1000000)); // the day is over
        $this->assertNull(EventRules::kept(EventRules::NONE, '2027-02-12', '2027-01-01', 1000000));
        $this->assertSame([], EventRules::words(EventRules::NONE));
        $this->assertCount(4, EventRules::words($rules));

        foreach (EventRules::words($rules) as $words) {
            $this->assertStringNotContainsString('event_money.', $words);
        }
    }

    public function test_the_list_of_dues(): void
    {
        $this->rules();
        $booking = $this->booking(['event_on' => '2027-01-09']);
        $money = EventMoney::figures($booking);
        $dues = EventDues::of($booking, $money, $this->centre);
        $this->assertSame([['advance', 3900000, '2026-12-29'], ['rest', 9100000, '2027-01-02']], array_map(fn ($d) => [$d['kind'], $d['asked'], $d['by']], $dues));
        $this->assertSame(3900000, EventDues::board($this->centre, 'advance')['sum']);
        $this->assertSame(13000000, EventDues::board($this->centre, 'week')['sum']);
        $this->assertSame(0, EventDues::board($this->centre, 'late')['sum']);

        EventMoney::take($booking, $this->form(['amount' => '39000']), $this->by);
        $this->assertSame(0, EventDues::board($this->centre, 'advance')['sum']);
        $this->clock('2027-01-03 09:00');
        $this->assertSame(9100000, EventDues::board($this->centre, 'late')['sum']);
        $this->assertSame(9100000, EventDues::board($this->centre, 'all')['sum']);
        EventMoney::callOff($booking, $this->form(['reason' => 'তারিখ মেলেনি', 'keep_paisa' => 3900000 - 100, 'why' => 'কথা হয়েছে', 'back_paisa' => 0]), $this->by);
        $this->assertSame([100, 0], [EventDues::board($this->centre, 'back')['sum'], EventDues::board($this->centre, 'all')['sum']]);
    }

    public function test_money_books_a_held_date(): void
    {
        $this->rules();
        $held = $this->booking(['hold' => true, 'held_until' => '2027-01-05']);
        $this->assertNull($held->rules);
        EventMoney::take($held, $this->form(['amount' => '1000']), $this->by);
        $this->assertSame(EventBooking::BOOKED, $held->fresh()->state);
        $this->assertSame('30', $held->fresh()->rules['advance_value']);
        $this->refused('event_bookings.state', fn () => Bookings::release($held->fresh(), 'লাগবে না', $this->by));
    }

    public function test_a_day_that_is_moved_takes_its_money_along(): void
    {
        $booking = $this->booking();
        EventMoney::take($booking, $this->form(['amount' => '130000']), $this->by);
        Bookings::change($booking, ['event_on' => '2027-02-19', 'guests' => 150, 'own_price' => true, 'sees' => true], $this->by);
        $money = EventMoney::figures($booking->fresh());
        // Fewer guests: he paid more than it comes to now.
        $this->assertSame([10500000, 13000000, 2500000, 0], [$money['total'], $money['paid'], $money['over'], $money['due']]);
        EventMoney::settleOver($booking, 2500000, false, null, $this->by, (string) Str::uuid());
        $this->clock('2027-02-19 23:00');
        EventMoney::bill($booking, $this->form(), $this->by);
        $this->assertSame(0, $this->owed());
        $this->assertBooks();
    }

    public function test_an_event_without_a_price_has_no_bill(): void
    {
        $booking = $this->booking(['hall_id' => (string) $this->upper->id, 'packages' => [], 'event_on' => '2026-12-29']);
        EventMoney::bill($booking, $this->form(), $this->by);
        $this->assertSame([EventBooking::DONE, null], [$booking->fresh()->state, $booking->fresh()->voucher_id]);
        EventMoney::undoBill($booking, 'ভুল চাপ', $this->by);
        $this->assertSame(EventBooking::BOOKED, $booking->fresh()->state);
        $this->refused('event_money.state', fn () => EventMoney::undoBill($booking->fresh(), 'ভুল চাপ', $this->by));
    }

    public function test_the_vat_is_told_before_the_bill_as_it_will_be(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->centre->getKey(), 'name' => '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
        $this->centre->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => false]] + (array) $this->centre->fresh()->settings])->save();
        $booking = $this->booking(['event_on' => '2026-12-28', 'discount_type' => 'amount', 'discount_value' => '333.33']);
        $told = EventMoney::figures($booking);
        $this->assertGreaterThan(0, $told['vat']);
        EventMoney::take($booking, $this->form(['amount' => Money::toTaka($told['due'])]), $this->by);
        EventMoney::bill($booking, $this->form(), $this->by);
        $after = EventMoney::figures($booking->fresh());
        $this->assertSame([$told['total'], $told['vat'], 0], [$after['total'], $after['vat'], $after['due']]);
        $this->assertSame(0, $this->owed());
    }
}
