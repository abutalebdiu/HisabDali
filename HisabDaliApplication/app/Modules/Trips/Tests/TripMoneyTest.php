<?php

namespace App\Modules\Trips\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\Trips\Models\TripEntry;
use App\Modules\Trips\Support\TripMoney;
use App\Modules\Trips\Support\TripSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M39.04 Every taka of a trip in the ledger: freight, advances, money at once, reductions, costs, the road money of the driver, and all of it taken back. Added by hand (batch 24). */
class TripMoneyTest extends TestCase
{
    use RefreshDatabase, TripTestSetup;

    public function test_income_costs_dues_and_profit_are_right_to_the_paisa(): void
    {
        $this->ready();
        $trip = $this->trip(['started' => '1', 'odometer_out' => '1000', 'road_amount' => '10000', 'road_account_id' => $this->account('1010'), 'road_key' => (string) Str::uuid()]);
        $load = $this->addLoad($trip, ['rate' => '1200.50', 'rate_unit' => 'ton', 'weight_loaded' => '12.345']); // 14,820.17
        $back = $this->addLoad($trip, ['name' => 'সালাম', 'rate' => '8000', 'from_place' => 'চট্টগ্রাম', 'to_place' => 'ঢাকা']);
        [$karim, $salam] = [(string) $load->party_id, (string) $back->party_id];

        // An advance before the freight is in the books, never more than the load comes to.
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $this->moneyForm('14820.18'))->assertSessionHasErrors('amount');
        $form = $this->moneyForm('৫,০০০.৫০');
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $form)->assertSessionHasNoErrors();
        $this->assertSame([-500050, 0, 1], [$this->book('1100', $trip, $karim), $this->book('4952'), Voucher::query()->where('voucher_type', 'trip_receipt')->count()]);

        // One freight now, with money at once; the button pressed twice writes one.
        $form = ['day' => self::DAY, 'paid' => '3000', 'account_id' => $this->account('1030'), 'key' => (string) Str::uuid()];
        $this->post(route('panel.trips.loads.freight', [$trip, $back]), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.trips.loads.freight', [$trip, $back]), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.trips.loads.freight', [$trip, $back]), ['key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('load');
        $this->assertSame([-800000, 500000, 300000], [$this->book('4952', $trip, null, $this->truck), $this->book('1100', $trip, $salam), $this->book('1030')]);

        // Costs of the owner, and of somebody who is paid later.
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['toll' => '৮০০', 'loading' => '1,500.25'], ['costs' => ['toll' => ['amount' => '৮০০', 'note' => 'মেঘনা সেতু'], 'loading' => ['amount' => '1,500.25'], 'food' => ['amount' => '']]]))->assertSessionHasNoErrors();
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['commission' => '400'], ['cost_account_id' => 'due']))->assertSessionHasErrors('cost_party_id');
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['commission' => '400'], ['cost_account_id' => 'due', 'cost_name' => 'মা ট্রান্সপোর্ট']))->assertSessionHasNoErrors();
        $this->assertSame([270025, -40000], [$this->money($trip)['cost'], $this->book('2010')]);
        $this->post(route('panel.trips.costs', $trip), $this->costForm([]))->assertSessionHasErrors('costs');

        $this->finish($trip, ['odometer_in' => '1500']);
        $this->assertSame([-1482017, 981967], [$this->book('4952', $trip) + 800000, $this->book('1100', $trip, $karim)]);

        // The driver shows what he spent: 6,200 on fuel, 500 for food, 1,000 his own pay; 2,000.75 comes back, the rest stays with him.
        $this->post(route('panel.trips.settle', $trip), $this->costForm(['fuel' => '6200', 'food' => '500', 'driver_pay' => '1000'], ['returned' => '2300.01', 'settle_account_id' => $this->account('1010')]))->assertSessionHasErrors('returned');
        $settle = $this->costForm(['fuel' => '6200', 'food' => '500', 'driver_pay' => '1000'], ['returned' => '2000.75', 'settle_account_id' => $this->account('1010')]);
        $this->post(route('panel.trips.settle', $trip), $settle)->assertSessionHasNoErrors();
        $this->post(route('panel.trips.settle', $trip), $settle)->assertSessionHasNoErrors();
        $this->assertSame([29925, 1040025], [$this->book('1130', null, (string) $this->driver->party_id), $this->money($trip)['cost']]);
        $this->assertSame(1040025, collect(['5120', '5130', '5140', '5180', '5290'])->sum(fn ($c) => $this->book($c, $trip, null, $this->truck)), 'every cost names the trip and the vehicle');

        // 14,820.17 + 8,000 less 10,400.25 = 12,419.92
        $money = $this->money($trip);
        $this->assertSame([2282017, 0, 2282017, 1040025, 1241992, 981967 + 500000], [$money['freight'], $money['reduced'], $money['income'], $money['cost'], $money['profit'], $money['owed']]);

        // Goods were short: 120.17 less; then he pays the rest.
        $this->post(route('panel.trips.loads.reduce', [$trip, $load]), $this->moneyForm('120.17', ['why' => '']))->assertSessionHasErrors('why');
        $this->post(route('panel.trips.loads.reduce', [$trip, $load]), $this->moneyForm('14820.18', ['why' => 'মাল কম']))->assertSessionHasErrors('amount');
        $this->post(route('panel.trips.loads.reduce', [$trip, $load]), $this->moneyForm('120.17', ['why' => 'এক বস্তা কম']))->assertSessionHasNoErrors();
        $this->assertSame([12017, 1229975, 969950], [$this->book('4960', $trip, null, $this->truck), $this->money($trip)['profit'], $this->book('1100', $trip, $karim)]);
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $this->moneyForm('9699.51'))->assertSessionHasErrors('amount');
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $this->moneyForm('9699.50'))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->book('1100', $trip, $karim));
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $this->moneyForm('1'))->assertSessionHasErrors('amount');

        // The loads together say what the ledger says, and only the customers, costs and income carry the trip.
        $loads = TripMoney::ofLoads([(string) $load->id, (string) $back->id]);
        $this->assertSame([$this->money($trip)['owed'], $this->money($trip)['freight'], $this->money($trip)['reduced']], [$loads[(string) $load->id]['owed'] + $loads[(string) $back->id]['owed'], $loads[(string) $load->id]['freight'] + $loads[(string) $back->id]['freight'], $loads[(string) $load->id]['reduced']]);
        $this->assertSame(0, DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('operation_id', $trip->getKey())->whereIn('accounts.code', ['1010', '1030', '1130', '2010'])->count());
        $cash = 0 - 1000000 + 500050 - 80000 - 150025 + 200075 + 969950;
        $this->assertSame($cash, $this->book('1010'));
        $this->assertBalanced();

        $page = $this->get(route('panel.trips.show', $trip))->assertOk();
        foreach (['৳১২,২৯৯.৭৫', '৳২৪.৬০', 'মেঘনা সেতু', 'এক বস্তা কম', '৳২৯৯.২৫', 'মা ট্রান্সপোর্ট'] as $word) {
            $page->assertSee($word);
        }
    }

    public function test_everything_taken_back_leaves_nothing_behind(): void
    {
        $this->ready();
        $trip = $this->trip(['started' => '1', 'road_amount' => '1000', 'road_account_id' => $this->account('1010'), 'road_key' => (string) Str::uuid()]);
        $load = $this->addLoad($trip);
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $this->moneyForm('1000'))->assertSessionHasNoErrors();
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['toll' => '300']))->assertSessionHasNoErrors();
        $this->finish($trip);
        $this->post(route('panel.trips.loads.reduce', [$trip, $load]), $this->moneyForm('500', ['why' => 'দেরি হয়েছে']))->assertSessionHasNoErrors();
        $this->post(route('panel.trips.settle', $trip), $this->costForm(['fuel' => '1200.40'], ['settle_account_id' => $this->account('1010')]))->assertSessionHasNoErrors();
        $this->assertSame([0, 150040, 4299960], [$this->book('1130'), $this->money($trip)['cost'], $this->money($trip)['profit']], 'more was spent than given: the rest was paid to the driver');
        $this->assertSame(-100000 + 100000 - 30000 - 20040, $this->book('1010'));

        // The freight stays while part of it is let off, from the general page of vouchers too.
        $freight = $this->lastVoucher('trip_freight');
        $this->post(route('panel.trips.reverse', [$trip, $freight]), ['reason' => 'ভুল লেখা হয়েছিল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.vouchers.reverse', $freight), ['reason' => 'ভুল লেখা হয়েছিল']);
        $this->assertTrue($freight->refresh()->isPosted());
        // An advance of the driver stays while it is settled.
        $this->post(route('panel.trips.reverse', [$trip, $this->lastVoucher('staff_advance')]), ['reason' => 'ভুল লেখা হয়েছিল'])->assertSessionHasErrors('reason');
        // A voucher of something else is not taken back from here.
        $other = $this->trip(['from_on' => '2026-12-24']);
        $this->post(route('panel.trips.reverse', [$other, $freight]), ['reason' => 'ভুল লেখা হয়েছিল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.trips.reverse', [$trip, $freight]), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');

        foreach (['trip_reduction', 'trip_freight', 'trip_receipt', 'staff_settlement', 'staff_advance', 'expense'] as $type) {
            $this->takeBack($trip, $this->lastVoucher($type));
        }
        $this->assertSame(['freight' => 0, 'reduced' => 0, 'other' => 0, 'income' => 0, 'cost' => 0, 'profit' => 0, 'owed' => 0], $this->money($trip));
        foreach (['1010', '1100', '1130', '4952', '4960', '5120', '5180'] as $code) {
            $this->assertSame(0, $this->book($code), $code);
        }
        $this->get(route('panel.trips.show', $trip))->assertOk();

        // The load is free again: another rate, and the freight once more, though the trip is over.
        $this->put(route('panel.trips.loads.update', [$trip, $load]), $this->loadForm(['rate' => '40000']))->assertSessionHasNoErrors();
        $this->post(route('panel.trips.loads.freight', [$trip, $load]), ['day' => self::DAY, 'key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame([4000000, 2], [$this->money($trip)['owed'], TripEntry::query()->where('kind', 'freight')->count()]);
        $this->assertBalanced();
    }

    public function test_a_freight_reversed_on_the_general_page_shows_on_the_trip(): void
    {
        $this->ready();
        $trip = $this->trip(['started' => '1', 'load' => $this->loadForm()]);
        $this->finish($trip);
        $this->get(route('panel.vouchers.show', $this->lastVoucher('trip_freight')))->assertOk()->assertSee('ট্রিপের ভাড়া');
        $this->get(route('panel.vouchers.index'))->assertOk()->assertSee('ট্রিপের ভাড়া');
        $this->post(route('panel.vouchers.reverse', $this->lastVoucher('trip_freight')), ['reason' => 'ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame([false, 0], [TripMoney::ofLoads([(string) $trip->loads()->value('id')])[(string) $trip->loads()->value('id')]['posted'], $this->money($trip)['owed']]);
        $this->get(route('panel.trips.show', $trip))->assertOk()->assertSee('এখনো খাতায় ওঠেনি');
    }

    public function test_money_goes_back_before_a_trip_is_called_off(): void
    {
        $this->ready();
        $trip = $this->trip(['from_on' => '2026-12-24', 'load' => $this->loadForm()]);
        $load = $trip->loads()->sole();
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $this->moneyForm('2000'))->assertSessionHasNoErrors();
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['other' => '100']))->assertSessionHasNoErrors();
        $cancel = ['reason' => 'ক্রেতা মাল পাঠাবেন না'];
        $this->post(route('panel.trips.cancel', $trip), $cancel)->assertSessionHasErrors('reason');
        $this->post(route('panel.trips.loads.refund', [$trip, $load]), $this->moneyForm('2000.01'))->assertSessionHasErrors('amount');
        $this->post(route('panel.trips.loads.refund', [$trip, $load]), $this->moneyForm('2000'))->assertSessionHasNoErrors();
        $this->post(route('panel.trips.loads.refund', [$trip, $load]), $this->moneyForm('1'))->assertSessionHasErrors('amount');
        $this->post(route('panel.trips.cancel', $trip), $cancel)->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 0, -10000, 0], [$trip->refresh()->state, $this->book('1100'), $this->book('1010'), $this->money($trip)['freight']]);
        $this->assertSame(-10000, $this->money($trip)['profit'], 'what the road cost stays');
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $this->moneyForm('10'))->assertSessionHasErrors('trip');
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['toll' => '10']))->assertSessionHasErrors('trip');
    }

    public function test_paid_too_much_after_a_reduction_goes_back(): void
    {
        $this->ready();
        $trip = $this->trip(['started' => '1', 'load' => $this->loadForm(['rate' => '1000'])]);
        $load = $trip->loads()->sole();
        $this->finish($trip);
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $this->moneyForm('1000'))->assertSessionHasNoErrors();
        $this->post(route('panel.trips.loads.reduce', [$trip, $load]), $this->moneyForm('150.50', ['why' => 'ভেজা মাল']))->assertSessionHasNoErrors();
        $this->assertSame(-15050, $this->money($trip)['owed']);
        $this->get(route('panel.trips.show', $trip))->assertSee('বেশি দেওয়া ৳১৫০.৫০');
        $this->post(route('panel.trips.loads.refund', [$trip, $load]), $this->moneyForm('150.50'))->assertSessionHasNoErrors();
        $this->assertSame([0, 84950, 84950], [$this->money($trip)['owed'], $this->money($trip)['profit'], $this->book('1010')]);
    }

    public function test_road_money_given_twice_is_settled_together_and_on_the_page_of_staff_too(): void
    {
        $this->ready();
        $trip = $this->trip(['started' => '1', 'road_amount' => '1000', 'road_account_id' => $this->account('1010'), 'road_key' => (string) Str::uuid()]);
        $form = $this->moneyForm('500.50', ['account_id' => $this->account('1030')]);
        $this->post(route('panel.trips.road', $trip), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.trips.road', $trip), $form)->assertSessionHasNoErrors();
        $this->assertSame([150050, -50050], [$this->book('1130', null, (string) $this->driver->party_id), $this->book('1030')]);
        $this->assertSame('রহিম', StaffCash::holdings()[0]['party']->name);
        $this->get(route('panel.staff_cash.index'))->assertOk()->assertSee('রহিম');

        // 1,300.25 spent over the two sums, 100 back: a line is cut between them, nothing is lost.
        $this->post(route('panel.trips.settle', $trip), $this->costForm(['fuel' => '1100.25', 'ferry' => '200'], ['returned' => '100', 'settle_account_id' => $this->account('1010')]))->assertSessionHasNoErrors();
        $this->assertSame([150050 - 130025 - 10000, 130025, 110025, 20000, 2], [$this->book('1130'), $this->money($trip)['cost'], $this->book('5180', $trip), $this->book('5120', $trip), Voucher::query()->where('voucher_type', 'staff_settlement')->count()]);

        // What is left is settled on the page of staff cash: still a cost of the trip and its vehicle.
        $open = StaffCash::openAdvances((string) $this->driver->party_id)->sole();
        StaffCash::settle($open, ['lines' => [['account_id' => $this->account('5290'), 'amount_paisa' => 10025]], 'settled_on' => self::DAY, 'full' => true], (string) $this->user->getKey());
        $this->assertSame([0, 140050, 10025], [$this->book('1130'), $this->money($trip)['cost'], $this->book('5290', $trip, null, $this->truck)]);
        $this->post(route('panel.trips.settle', $trip), $this->costForm(['fuel' => '1'], ['settle_account_id' => $this->account('1010')]))->assertSessionHasErrors('settle');
        // An advance to staff that is no trip stays as it was.
        $plain = StaffCash::advance($this->business, ['party_id' => (string) $this->driver->party_id, 'amount_paisa' => 5000, 'from_account_id' => $this->account('1010'), 'given_on' => self::DAY, 'purpose' => 'বাজার'], (string) $this->user->getKey());
        StaffCash::settle($plain, ['lines' => [['account_id' => $this->account('5290'), 'amount_paisa' => 5000]], 'settled_on' => self::DAY], (string) $this->user->getKey());
        $this->assertSame([15025, 10025], [$this->book('5290'), $this->book('5290', $trip)]);
        $this->assertBalanced();
    }

    public function test_costs_come_in_for_some_days_after_the_end(): void
    {
        $this->ready();
        $trip = $this->trip(['started' => '1']);
        $this->finish($trip);
        $this->travelTo(now()->addDays(30));
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['toll' => '10'], ['day' => '2027-01-22']))->assertSessionHasNoErrors();
        $this->travelTo(now()->addDay());
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['toll' => '10'], ['day' => '2027-01-23']))->assertSessionHasErrors('costs');
        $this->assertSame(1000, $this->money($trip)['cost']);
    }

    public function test_a_bus_takes_tickets(): void
    {
        $this->ready();
        $bus = $this->vehicle('ঢাকা মেট্রো-ব ১১-২২২২', 'bus');
        $trip = $this->trip(['kind' => 'fare', 'asset_id' => (string) $bus->getKey(), 'load' => ['rate' => '100', 'rate_unit' => 'trip', 'name' => 'যাত্রী']]);
        $this->assertSame(0, $trip->loads()->count());
        $fare = fn (array $more) => $more + ['day' => self::DAY, 'account_id' => $this->account('1010'), 'key' => (string) Str::uuid()];
        $this->post(route('panel.trips.fares', $trip), $fare(['tickets' => '10', 'fare' => '10']))->assertSessionHasErrors('trip');
        $this->post(route('panel.trips.start', $trip), ['day' => self::DAY])->assertSessionHasNoErrors();
        $form = $fare(['label' => 'গাবতলী কাউন্টার', 'tickets' => '৩৬', 'fare' => '৪৫০.৫০']);
        $this->post(route('panel.trips.fares', $trip), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.trips.fares', $trip), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.trips.fares', $trip), $fare(['fare_amount' => '1,200']))->assertSessionHasNoErrors();
        $this->post(route('panel.trips.fares', $trip), $fare(['tickets' => '5']))->assertSessionHasErrors('fare');
        $this->post(route('panel.trips.fares', $trip), $fare([]))->assertSessionHasErrors('fare_amount');
        $this->assertSame([1621800 + 120000, 0, 1741800], [-$this->book('4952', $trip, null, $bus), $this->book('1100'), $this->book('1010')]);
        $this->get(route('panel.trips.show', $trip))->assertOk()->assertSee('গাবতলী কাউন্টার')->assertSee('৩৬ টিকিট');
        $this->post(route('panel.trips.loads.store', $trip), $this->loadForm())->assertSessionHasErrors('load');
        $this->takeBack($trip, TripEntry::query()->where('label', 'গাবতলী কাউন্টার')->sole()->voucher);
        $this->assertSame(120000, $this->money($trip)['profit']);
        // Goods and tickets do not mix.
        $goods = $this->trip(['started' => '1']);
        $this->post(route('panel.trips.fares', $goods), $fare(['fare_amount' => '10']))->assertSessionHasErrors('fare');
    }

    public function test_an_account_of_another_business_and_a_closed_period_are_refused(): void
    {
        $this->ready();
        $trip = $this->trip(['started' => '1', 'load' => $this->loadForm()]);
        $load = $trip->loads()->sole();
        $mine = [$this->user, $this->business];
        ['business' => $foreign] = $this->signInOwner('transport');
        $theirs = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $foreign->getKey())->where('code', '1010')->value('id');
        [$this->user, $this->business] = $mine;
        $this->asOwner();
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $this->moneyForm('10', ['account_id' => $theirs]))->assertSessionHasErrors('amount');
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['toll' => '10'], ['cost_account_id' => $theirs]))->assertSessionHasErrors('costs');
        // Money goes to a money account only.
        $this->post(route('panel.trips.loads.receive', [$trip, $load]), $this->moneyForm('10', ['account_id' => $this->account('5290')]))->assertSessionHasErrors('amount');
        Business::query()->whereKey($this->business->getKey())->update(['lock_date' => self::DAY]);
        $this->post(route('panel.trips.finish', $trip), ['day' => self::DAY])->assertSessionHasErrors('day');
        $this->assertSame('active', $trip->refresh()->state);
        $this->assertSame(0, Voucher::query()->count());
    }

    public function test_a_farm_and_a_shop_have_a_heading_for_every_cost(): void
    {
        foreach (['farm' => ['5180', '5200'], 'retail' => ['5120', '5120']] as $type => [$fuel, $toll]) {
            $this->ready($type);
            $trip = $this->trip(['started' => '1']);
            $costs = array_fill_keys(TripSettings::COSTS, '10');
            $this->post(route('panel.trips.costs', $trip), $this->costForm($costs))->assertSessionHasNoErrors();
            $this->assertSame(9000, $this->money($trip)['cost'], $type);
            $this->assertGreaterThanOrEqual(1000, $this->book($fuel, $trip));
            $this->assertGreaterThanOrEqual(1000, $this->book($toll, $trip));
        }
    }
}
