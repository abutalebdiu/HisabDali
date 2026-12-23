<?php

namespace App\Modules\TravelCosts\Tests;

use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\TravelBookings\Support\Bookings;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\TravelCosts\Models\TravelCostDone;
use App\Modules\TravelCosts\Support\Cancelling;
use App\Modules\TravelCosts\Support\Costs;
use App\Modules\TravelCosts\Support\Profit;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\TravelPackages\Support\TravelException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\BanglaInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M44.05 Costs of a group in the books: ahead, taken in when it leaves, given back, lost, and what stays as profit. Added by hand (batch 28). */
class TravelCostTest extends TestCase
{
    use CostSetup;
    use RefreshDatabase;

    public function test_a_cost_stands_ahead_and_is_taken_in_on_the_day_of_departure(): void
    {
        $key = (string) Str::uuid();
        $first = $this->cost(['paid_paisa' => 4000000, 'form_key' => $key]);
        $this->assertTrue($first->is($this->cost(['form_key' => $key])), 'sent twice');
        $this->cost(['kind' => 'tickets', 'what' => 'টিকিট', 'total_paisa' => null, 'people' => 2, 'each_paisa' => 6000000, 'paid_paisa' => 12000000]);
        $this->cost(['kind' => 'other', 'what' => 'ভিসা', 'party_id' => null, 'total_paisa' => 1500000]);
        $this->assertCosts([235000, 0, 0, 0, 0, -60000], 'ahead');
        $this->assertStringStartsWith('TB', (string) $first->voucher->number);

        $this->leave();
        $this->assertCosts([0, 120000, 100000, 15000, 0, -60000], 'left');
        $done = Voucher::query()->where('voucher_type', 'travel_cost_done')->sole();
        $this->assertSame('2027-03-10', $done->voucher_date->toDateString());
        $this->assertStringStartsWith('TJ', (string) $done->number);

        // After it, straight to the costs; no second voucher.
        $this->cost(['kind' => 'other', 'what' => 'গাইড', 'total_paisa' => 500000, 'paid_paisa' => 500000]);
        $this->assertCosts([0, 120000, 100000, 20000, 0, -60000]);
        Groups::move($this->group->fresh(), TravelGroup::COMPLETED, $this->me());
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'travel_cost_done')->count());
    }

    public function test_a_late_press_still_dates_the_costs_on_the_day_of_departure(): void
    {
        $this->cost();
        $this->travelClock('2027-04-02 09:00');
        Groups::move($this->group->fresh(), TravelGroup::TRAVELLING, $this->me());
        $this->assertSame('2027-03-10', Voucher::query()->where('voucher_type', 'travel_cost_done')->sole()->voucher_date->toDateString());

        $other = $this->travelGroup($this->umrah, 'আরেক গ্রুপ', '2027-04-03', '2027-04-10');
        $this->cost([], $other);
        $this->travelClock('2027-05-20 09:00');
        $this->agency->forceFill(['lock_date' => '2027-04-30'])->save();
        Groups::move($other, TravelGroup::TRAVELLING, $this->me());
        $this->assertSame('2027-05-20', Voucher::query()->where('voucher_type', 'travel_cost_done')->where('operation_id', $other->operation_id)->sole()->voucher_date->toDateString(), 'closed books');
    }

    public function test_set_back_and_left_again_nothing_counts_twice(): void
    {
        $this->cost();
        $this->leave();
        $late = $this->cost(['kind' => 'other', 'total_paisa' => 700000]);
        $this->setBack();
        $this->assertCosts([107000, 0, 0, 0, 0, -107000], 'set back: all of it ahead, the late one too');
        $this->assertSame(107000 * 100, $this->profit()['cost']);
        $this->leave();
        $this->assertCosts([0, 0, 100000, 7000, 0, -107000]);
        $this->assertSame(1, TravelCostDone::query()->count());
        Vouchers::reverse($late->voucher, 'ভুল করে লেখা হয়েছিল', $this->me());
        $this->assertCosts([0, 0, 100000, 0, 0, -100000]);
        $this->setBack();
        $this->assertCosts([100000, 0, 0, 0, 0, -100000]);
    }

    public function test_a_cost_from_before_is_taken_back_after_the_group_left(): void
    {
        $wrong = $this->cost();
        $this->cost(['kind' => 'tickets', 'total_paisa' => 2000000]);
        $this->leave();
        Vouchers::reverse($wrong->fresh()->voucher, 'ভুল করে লেখা হয়েছিল', $this->me());
        $this->assertCosts([0, 20000, 0, 0, 0, -20000]);
        $this->assertFalse($wrong->fresh()->stands());
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'travel_cost_done')->where('status', Voucher::POSTED)->count());

        // The voucher of the journey itself goes back only with the journey.
        $this->costRefused('done_first', fn () => Vouchers::reverse(TravelCostDone::query()->sole()->voucher, 'ভুল করে লেখা হয়েছিল', $this->me()));
        $this->assertCosts([0, 20000, 0, 0, 0, -20000]);
    }

    public function test_a_room_given_back_before_and_after_the_journey(): void
    {
        $cost = $this->cost();
        $key = (string) Str::uuid();
        $back = $this->costBack($cost, 20000, 5000, null, $key);
        $this->assertTrue($back->is($this->costBack($cost, 20000, 5000, null, $key)));
        $this->assertCosts([75000, 0, 0, 0, 5000, -80000]);
        $this->assertSame(['back' => 2000000, 'lost' => 500000, 'open' => 7500000], $cost->fresh()->sums());
        $this->assertStringStartsWith('TQ', (string) $back->voucher->number);

        $this->leave();
        $this->assertCosts([0, 0, 75000, 0, 5000, -80000]);
        $this->costBack($cost, 10000, 0, $this->cash());
        $this->assertCosts([0, 0, 65000, 0, 5000, -80000], 'after it left, off the cost itself');

        // The one from before is undone now: the costs are taken in anew.
        Vouchers::reverse($back->voucher, 'ভুল করে লেখা হয়েছিল', $this->me());
        $this->assertCosts([0, 0, 90000, 0, 0, -100000]);
        $this->costRefused('backs_first', fn () => Vouchers::reverse($cost->fresh()->voucher, 'ভুল করে লেখা হয়েছিল', $this->me()));
    }

    public function test_refusals(): void
    {
        $this->costRefused('supplier', fn () => $this->cost(['party_id' => null, 'paid_paisa' => 100]));
        $this->costRefused('sum', fn () => $this->cost(['total_paisa' => 0]));
        $this->costRefused('sum_differs', fn () => $this->cost(['people' => 2, 'each_paisa' => 100]));
        $this->costRefused('paid_more', fn () => $this->cost(['paid_paisa' => 10000001]));
        $this->costRefused('account', fn () => $this->cost(['paid_paisa' => 100, 'account_id' => null]));
        $this->costRefused('kind', fn () => $this->cost(['kind' => 'gold']));
        $this->costRefused('form', fn () => $this->cost(['form_key' => 'x']));
        $other = $this->signInOwner('travel')['business'];
        $stranger = new Party(['name' => 'অন্যের লোক']);
        $stranger->forceFill(['business_id' => $other->getKey()])->save();
        $this->costRefused('supplier_gone', fn () => $this->cost(['party_id' => (string) $stranger->getKey()]));
        $this->asAgencyOwner();
        $this->openBusinessAs($this->agencyOwner, $this->agency);

        $paid = $this->cost(['party_id' => null]);
        $this->costRefused('back_account', fn () => $this->costBack($paid, 10));
        $this->costRefused('back_more', fn () => $this->costBack($paid, 90000, 10001, $this->cash()));
        $this->costBack($paid, 0, 100000);
        $this->costRefused('nothing_open', fn () => $this->costBack($paid, 0, 1));
        $this->assertCosts([0, 0, 0, 0, 100000, 0]);
        $this->assertSame(1, TravelCost::query()->count());
    }

    public function test_what_comes_back_later_is_taken_off_the_loss(): void
    {
        $cost = $this->cost();
        $lost = $this->costBack($cost, 0, 100000);
        $late = $this->costBack($cost, 30000);
        $this->assertCosts([0, 0, 0, 0, 70000, -70000]);
        $this->costRefused('later_first', fn () => Vouchers::reverse($lost->voucher, 'ভুল করে লেখা হয়েছিল', $this->me()));
        Vouchers::reverse($late->voucher, 'ভুল করে লেখা হয়েছিল', $this->me());
        Vouchers::reverse($lost->voucher, 'ভুল করে লেখা হয়েছিল', $this->me());
        $this->assertCosts([100000, 0, 0, 0, 0, -100000]);
    }

    public function test_profit_before_and_after_and_the_ledger_say_the_same(): void
    {
        $booking = $this->book();
        $this->pay($booking, 100000);
        $gone = $this->book(['counts' => [(string) $this->adult->getKey() => 1], 'party_id' => (string) $this->travelCustomer('মতিন', '+8801733000111')->getKey()]);
        $this->pay($gone, 20000);
        Bookings::cancel($gone, 'যাবেন না, নিজে জানিয়েছেন', $this->me());
        $this->giveBack($gone, 15000, 5000, 'ভিসার খরচ');
        Costs::plan($this->group, ['stay' => ['each_paisa' => 4500000, 'fixed_paisa' => 500000]]);
        $this->cost();
        $this->cost(['kind' => 'tickets', 'total_paisa' => 12000000, 'paid_paisa' => 12000000]);

        $row = $this->profit();
        $this->assertSame([2, 29000000, 29000000, 500000, 12000000, 10000000, 22000000, 7500000, 9500000, 19000000, 10000000, 0], [$row['people'], $row['income'], $row['waiting_income'], $row['kept'], $row['tickets'], $row['stay'], $row['cost'], $row['profit'], $row['planned'], $row['left'], $row['owed'], $row['held']]);
        $this->assertSame(3750000, Profit::each($row));

        $this->leave();
        $after = $this->profit();
        $this->assertSame(0, $after['waiting_income']);
        $this->assertSame($row['profit'], $after['profit']);
        $op = (string) $this->group->operation_id;
        $books = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.operation_id', $op)->whereIn('a.account_type', ['income', 'expense'])->selectRaw('sum(l.credit) - sum(l.debit) as n')->value('n');
        $this->assertSame((int) $books, $after['profit']);
        $this->assertEquals($after['cost'] / 100, $this->ledger('5961', $op) + $this->ledger('5962', $op));
    }

    public function test_what_is_owed_for_a_group_follows_the_oldest_first(): void
    {
        $other = $this->travelGroup($this->umrah, 'আরেক গ্রুপ', '2027-04-03', '2027-04-10');
        $one = $this->cost();
        $this->travelClock('2026-12-24 11:00');
        $this->cost(['total_paisa' => 3000000], $other);
        $this->costBack($one, 40000);
        $owed = fn () => array_map(fn (array $f) => $f['owed'] / 100, Costs::figures([$this->group, $other]));
        $this->assertEquals([(string) $this->group->getKey() => 60000, (string) $other->getKey() => 30000], $owed());

        // Paid through the page of payments to suppliers, which opens without the module of purchases.
        $this->get(route('panel.supplier_payments.create', ['party' => $this->hotel->getKey()]))->assertOk();
        Vouchers::create($this->agency, 'supplier_payment', ['voucher_date' => '2026-12-24', 'party_id' => (string) $this->hotel->getKey()], [['line_kind' => 'account', 'account_id' => (string) Suppliers::accountId($this->agency, '2010'), 'side' => 'debit', 'amount_paisa' => 7000000], ['line_kind' => 'payment', 'account_id' => $this->cash(), 'amount_paisa' => 7000000]], $this->me());
        $this->assertEquals([(string) $this->group->getKey() => 0, (string) $other->getKey() => 20000], $owed());
        $this->assertEquals(-20000, $this->ledger('2010'));
    }

    public function test_a_group_is_cancelled_in_steps(): void
    {
        $a = $this->book();
        $this->pay($a, 100000);
        $b = $this->book(['party_id' => (string) $this->travelCustomer('মতিন', '+8801733000111')->getKey()]);
        $this->pay($b, 50000);
        $cost = $this->cost(['paid_paisa' => 6000000]);

        try {
            Cancelling::group($this->group, 'যাত্রী কম হয়েছে তাই', $this->me());
            $this->fail();
        } catch (TravelException $e) {
            $this->assertSame('bookings_stand', $e->reason);
        }

        $this->assertSame(2, Cancelling::bookings($this->group, 'যাত্রী কম হয়েছে তাই', $this->me()));
        $this->assertFalse($this->group->fresh()->booking_open);
        $state = Cancelling::state($this->group->fresh());
        $this->assertCount(2, $state['held']);
        $this->assertFalse($state['ready']);

        try {
            Cancelling::group($this->group, 'যাত্রী কম হয়েছে তাই', $this->me());
            $this->fail();
        } catch (TravelException $e) {
            $this->assertSame('costs_stand', $e->reason);
            $this->assertStringContainsString('1,00,000', BanglaInput::digits($e->userMessage()));
        }

        $this->assertSame(TravelGroup::ACTIVE, $this->group->fresh()->state);
        $this->costBack($cost, 30000, 70000);
        // 40,000 were owed and 30,000 come back on the account; 70,000 are lost.
        $this->assertCosts([0, 0, 0, 0, 70000, -10000]);

        $key = (string) Str::uuid();
        $sums = [(string) $a->getKey() => 10000000, (string) $b->getKey() => 5000000];
        $this->costRefused('held_changed', fn () => Cancelling::giveBack($this->group, [(string) $b->getKey() => 1] + $sums, $this->cash(), '2026-12-23', $key, $this->me()));
        $this->assertEquals(-150000, $this->ledger('2160'), 'all or nothing');
        $this->assertSame(['n' => 2, 'paisa' => 15000000], Cancelling::giveBack($this->group, $sums, $this->cash(), '2026-12-23', $key, $this->me()));
        $this->assertSame(['n' => 0, 'paisa' => 0], Cancelling::giveBack($this->group, $sums, $this->cash(), '2026-12-23', $key, $this->me()));
        $this->assertEquals(0, $this->ledger('2160'));

        $this->assertSame(TravelGroup::CANCELLED, Cancelling::group($this->group, 'যাত্রী কম হয়েছে তাই', $this->me())->state);
        $this->assertSame([-7000000, 7000000, 0], [$this->profit()['profit'], $this->profit()['lost'], $this->profit()['held']]);

        // A bill that comes afterwards is lost too, and what comes back later is taken off it.
        $late = $this->cost(['total_paisa' => 200000]);
        $this->costBack($late, 500);
        $this->assertCosts([0, 0, 0, 0, 71500, -11500]);
    }

    public function test_only_the_owner_takes_costs_back_when_the_business_says_so(): void
    {
        $this->cost();
        $this->leave();
        $this->agency->forceFill(['settings' => ['reversal_needs_owner_approval' => true] + (array) $this->agency->settings])->save();
        $this->asAgencyStaff('manager');
        $this->costRefused('owner_must_reverse', fn () => Groups::move($this->group->fresh(), TravelGroup::ACTIVE, $this->me()));
        $this->assertCosts([0, 0, 100000, 0, 0, -100000]);
    }

    public function test_the_account_is_deleted_words_go_and_sums_stay(): void
    {
        $cost = $this->cost(['note' => 'ফাতেমার জন্য']);
        $this->costBack($cost, 1);
        Costs::plan($this->group, ['other' => ['each_paisa' => 100, 'fixed_paisa' => 0]]);
        $sets = collect(ExportSets::business($this->agency)['sets'])->keyBy('key');
        foreach (['travel_costs', 'travel_cost_backs', 'travel_cost_plans'] as $table) {
            $this->assertGreaterThan(0, $sets[$table]['query']->count(), $table);
        }
        $this->agency->forceFill(['status' => 'closed'])->save();
        Costs::forget($this->me());
        $row = DB::table('travel_costs')->find($cost->getKey());
        $this->assertSame(['-', null, 10000000], [$row->what, $row->note, (int) $row->total_paisa]);
    }
}
