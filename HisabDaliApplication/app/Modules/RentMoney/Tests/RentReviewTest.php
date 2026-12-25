<?php

namespace App\Modules\RentMoney\Tests;

use App\Models\Voucher;
use App\Modules\Meters\Support\MeterReadings;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Support\Units;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\RentAdvances\Support\Advances;
use App\Modules\RentBills\Support\CollectionReport;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentBills\Support\RentDues;
use App\Modules\RentBills\Tests\RentBillSetup;
use App\Modules\RentCharges\Support\Charges;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentProfit\Support\HouseProfit;
use App\Modules\RentTerms\Support\Agreements;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M55 The money between a landlord and his tenants on the less usual ways: an agreement that begins within a month, somebody who comes back, a shared unit whose people change. Added by hand (batch 34, review). */
class RentReviewTest extends TestCase
{
    use RefreshDatabase;
    use RentBillSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    public function test_an_agreement_that_begins_within_the_month_gives_its_rent(): void
    {
        // He has lived in A2 for long; the agreement is written now, from the 10th on.
        $old = Tenancies::moveIn($this->unit['A2'], ['name' => 'রহিম মিয়া', 'from' => '2026-11-01'], $this->rentUserId);
        $this->agree($old, 9000_00, '2026-12-10');

        $p = $this->proposal('2026-12', $old);
        $this->assertSame([9000_00, 9000_00, [], '2026-12-10'], [$p['rent'], $p['rent_part'], $p['needs'], $p['due_on']]);
        // Nothing is written for the month before it.
        $this->assertSame([null, ['agreement']], [($p = $this->proposal('2026-11', $old))['rent'], $p['needs']]);
    }

    public function test_the_first_rent_of_a_raised_agreement_is_called_so(): void
    {
        $row = Agreements::latest($this->tenancy);
        $this->get(route('panel.rent_agreements.edit', $row))->assertOk()->assertDontSee('চুক্তির শুরুর ভাড়া');
        Agreements::raise($row, 13000_00, '2026-12', $this->rentUserId);
        $this->get(route('panel.rent_agreements.edit', $row))->assertOk()->assertSee('চুক্তির শুরুর ভাড়া')->assertSee('১৩,০০০');
        $this->assertSame([12000_00, 13000_00], [$this->proposal('2026-11')['rent'], $this->proposal('2026-12')['rent']]);
    }

    public function test_the_advance_of_somebody_who_comes_back_is_still_to_come(): void
    {
        $this->travelTo('2026-12-25 05:00');
        $first = Tenancies::moveIn($this->unit['A2'], ['name' => 'রহিম মিয়া', 'from' => '2026-07-01'], $this->rentUserId);
        $this->agree($first, 9000_00, '2026-07-01', ['advance' => 20000_00]);
        RentEntries::advance($first, 20000_00, ['day' => '2026-07-01', 'account_id' => $this->cash()], $this->rentUserId);
        RentEntries::advanceBack($first, 15000_00, ['day' => '2026-10-31', 'account_id' => $this->cash()], $this->rentUserId);
        Tenancies::leave($first, '2026-10-31', null);
        $again = Tenancies::moveIn($this->unit['A2'], ['party_id' => (string) $first->party_id, 'from' => '2026-12-01'], $this->rentUserId);
        $this->agree($again, 9000_00, '2026-12-01', ['advance' => 20000_00]);

        // 5,000 of the first time is still here.
        $this->assertSame([20000_00, 5000_00, 15000_00], [($row = Advances::row($again->fresh()))->agreed, $row->held, $row->left]);
        RentEntries::advance($again, 15000_00, ['account_id' => $this->cash()], $this->rentUserId);
        $this->assertSame([20000_00, 0], [($row = Advances::row($again->fresh()))->held, $row->left]);
        $this->assertSame(0, Advances::rows($this->rent)->first(fn (object $r) => $r->tenancy->is($again))->left);
        // What went into the rent later was received all the same.
        RentEntries::bill($again, [['kind' => 'rent', 'paisa' => 9000_00]], [], $this->rentUserId);
        RentEntries::setOff($again, 9000_00, [], $this->rentUserId);
        $this->assertSame([11000_00, 0], [($row = Advances::row($again->fresh()))->held, $row->left]);
    }

    public function test_in_a_shared_unit_the_parts_of_the_month_make_the_whole_when_people_change(): void
    {
        $room = Units::add($this->house, ['number' => 'রুম ৩', 'kind' => 'room', 'shared' => true], $this->rentUserId);
        $in = fn (string $name, string $from): RentTenancy => Tenancies::moveIn(RentUnit::query()->findOrFail($room->getKey()), ['name' => $name, 'from' => $from], $this->rentUserId);
        $a = $in('ক মিয়া', '2026-10-01');
        $b = $in('খ মিয়া', '2026-10-01');
        Tenancies::leave($b, '2026-11-15', null);
        $c = $in('গ মিয়া', '2026-11-16');
        Charges::add($room, ['kind' => 'service', 'way' => 'fixed', 'sum' => 1000_00, 'split' => 'alike', 'from_month' => '2026-10'], $this->rentUserId);
        $sum = fn (RentTenancy $t, string $month) => $this->proposal($month, $t)['lines'][0]['paisa'];

        $this->assertSame([500_00, 500_00], [$sum($a, '2026-10'), $sum($b, '2026-10')]);
        // Two people on every day of November: ক was there all the time and pays what he always pays.
        $this->assertSame([500_00, 250_00, 250_00], [$sum($a, '2026-11'), $sum($b, '2026-11'), $sum($c, '2026-11')]);

        // The same with a sub-meter that was read on the last day of each month only; one who left pays for his days.
        Charges::remove(Charges::of(RentUnit::query()->findOrFail($room->getKey()))->sole());
        $meter = Charges::meter($room, 'power', ['unit_price' => '10'], $this->rentUserId);
        Charges::add($room, ['kind' => 'power', 'way' => 'meter', 'meter_id' => (string) $meter->getKey(), 'from_month' => '2026-10'], $this->rentUserId);

        foreach (['2026-10-31' => 100_000, '2026-11-30' => 160_000, '2026-12-24' => 200_000] as $day => $value) {
            MeterReadings::record($this->rent, $meter, ['reading_on' => $day, 'reading_value' => $value, 'confirm_unusual' => true], $this->rentUserId);
        }

        $this->assertSame([300_00, 150_00, 150_00], [$sum($a, '2026-11'), $sum($b, '2026-11'), $sum($c, '2026-11')]);
        $this->assertCount(1, $this->proposal('2026-11', $b)['lines']);
    }

    public function test_money_given_back_is_not_in_hand_any_more(): void
    {
        $this->billFor('2026-12');
        $this->pay(20000_00);
        RentEntries::back($this->tenancy, 8000_00, ['account_id' => $this->cash()], $this->rentUserId);
        $this->assertSame(12000_00, HouseProfit::of($this->rent, '2026-12-01', '2026-12-31')['total']['in_hand']);
        $this->assertSame([12000_00, 12000_00], [($row = CollectionReport::rows($this->rent, '2026-12-01', '2026-12-31', 'tenant')[0])['billed'], $row['taken']]);
    }

    public function test_a_bill_taken_back_after_the_advance_paid_it(): void
    {
        RentEntries::advance($this->tenancy, 30000_00, ['account_id' => $this->cash()], $this->rentUserId);
        $bill = $this->billFor('2026-12');
        RentEntries::setOff($this->tenancy, 12000_00, ['meta' => ['month' => '2026-12']], $this->rentUserId);
        Vouchers::reverse(Voucher::query()->findOrFail($bill->voucher_id), 'ভুল হয়েছে', $this->rentUserId);
        $this->assertSame([-12000_00, 18000_00, true], [RentBooks::due($this->tenancy), RentBooks::advance($this->tenancy), in_array('2026-12', RentBills::missing($this->tenancy, '2026-12-31'), true)]);
        $this->billFor('2026-12');
        $this->assertSame([0, []], [RentBooks::due($this->tenancy), RentBills::open($this->tenancy)]);
    }

    public function test_the_general_page_of_dues_says_the_same(): void
    {
        RentEntries::start($this->tenancy, 25000_00, 3000_00, [], $this->rentUserId);
        $this->billFor('2026-11');
        $this->billFor('2026-12');
        $this->pay(5000_00);
        $rows = collect(DuesBook::rows((string) $this->rent->getKey(), '2026-12-25'))->where('party_id', (string) $this->tenancy->party_id);
        // The advance is a debt and stands nowhere among what is to come.
        $this->assertSame([['customer', 22000_00]], $rows->map(fn (array $r) => [$r['group'], $r['net']])->values()->all());
        $this->assertSame(22000_00, RentBooks::due($this->tenancy));
        $this->get(route('panel.parties.show', $this->tenancy->party_id))->assertOk();
    }

    public function test_in_a_closed_month_a_bill_is_not_changed_by_halves(): void
    {
        $bill = $this->billFor('2026-11');
        $this->rent->forceFill(['lock_date' => '2026-11-30'])->save();
        $before = [RentBooks::due($this->tenancy), HouseProfit::of($this->rent, '2026-11-01', '2026-12-31')['total']];
        $this->put(route('panel.rent_bills.update', $bill), ['rent' => '10000', 'due_on' => '2026-11-10', 'day' => '2026-11-30'])->assertSessionHasErrors('form');
        $this->assertTrue($bill->fresh()->isLive());
        $this->assertSame($before, [RentBooks::due($this->tenancy), HouseProfit::of($this->rent, '2026-11-01', '2026-12-31')['total']]);
        // Taken back it goes off in the first open days, and the tenant owes nothing.
        RentBills::undo($bill, 'ভুল হয়েছে', $this->rentUserId);
        $this->assertSame([0, 0, []], [RentBooks::due($this->tenancy), HouseProfit::of($this->rent, '2026-11-01', '2026-12-31')['total']['got'], RentBills::open($this->tenancy)]);
    }

    public function test_a_unit_does_not_take_the_money_of_another_one(): void
    {
        $shop = Tenancies::moveIn($this->unit['A2'], ['party_id' => (string) $this->tenancy->party_id, 'from' => '2026-12-01'], $this->rentUserId);
        $this->agree($shop, 5000_00, '2026-12-01');
        [$flat, $other] = [$this->billFor('2026-12'), $this->billFor('2026-12', $shop)];
        $this->pay(5000_00, '2026-12-25', $shop);
        $this->assertSame([12000_00, 0], [RentBooks::due($this->tenancy), RentBooks::due($shop)]);
        $this->assertSame([0, 5000_00], [RentBills::paidOn($flat), RentBills::paidOn($other)]);
        $this->assertSame([12000_00], RentDues::rows($this->rent)->pluck('due')->all());
        // Moved, the account goes along, and the bill of the old unit is not owed twice.
        RentEntries::advance($this->tenancy, 1000_00, ['account_id' => $this->cash()], $this->rentUserId);
        $this->asRentOwner();
        $empty = Units::add($this->house, ['number' => 'C1', 'kind' => 'flat'], $this->rentUserId);
        $this->post(route('panel.rent_tenants.move.store', $this->tenancy), ['unit_id' => (string) $empty->getKey(), 'from' => '2026-12-16', 'carry' => '1'])->assertSessionHasNoErrors();
        $new = RentTenancy::query()->where('unit_id', $empty->getKey())->sole();
        $this->assertSame([0, 0, 12000_00, 1000_00], [RentBooks::due($this->tenancy), RentBooks::advance($this->tenancy), RentBooks::due($new), RentBooks::advance($new)]);
        $this->assertSame([12000_00], RentDues::rows($this->rent)->pluck('due')->all());
        $this->assertSame([], RentBills::open($this->tenancy));
    }
}
