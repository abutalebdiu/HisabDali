<?php

namespace App\Modules\FlatCharges\Tests;

use App\Models\Voucher;
use App\Modules\FlatCharges\Models\FlatReceipt;
use App\Modules\FlatCharges\Support\ChargeReport;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatCharges\Support\Levies;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\FlatCharges\Support\Taking;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\FlatPeople;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Flats\Tests\BuildingSetup;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\Funds;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\YearClose\Support\FiscalYear;
use App\Modules\YearClose\Support\YearChecks;
use App\Modules\YearClose\Support\YearCloses;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M50.02 What flats are asked for, what comes, and the books: the services. Added by hand (batch 31). */
class ChargesTest extends TestCase
{
    use BuildingSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBuilding();
    }

    public function test_the_same_for_all_by_size_and_own(): void
    {
        $flats = Flats::active($this->building);
        $this->assertSame([2000_00, 2000_00, 2000_00, 2000_00], array_values(Rates::sums($flats, Rates::EQUAL, 2000_00)));
        $this->assertSame([3500_00, 3500_00, 5250_00, 5250_00], array_values(Rates::sums($flats, Rates::SIZE, 3_50)));
        $this->assertSame([1_00, 0, 0, 0], array_values(Rates::sums($flats, Rates::OWN, null, [(string) $this->flats['A1']->getKey() => 1_00])));
        $this->assertSame(4, $this->rates(2000_00, 500_00, '2026-10'));
        $state = Charges::state($this->flats['A1']);
        // October, November and December, each with the reserve fund.
        $this->assertSame([7500_00, 7500_00, 0, 3, '2026-10-01'], [$state['due'], $state['owed'], $state['ahead'], $state['months'], $state['since']]);
        $this->assertSame(['charge', 'reserve', 'charge'], array_slice(array_column($state['unpaid'], 'kind'), 0, 3));
        $this->assertSame(0, $this->rates(2000_00, 500_00, '2026-12'), 'nothing changes');
    }

    public function test_another_rate_from_a_month_on_the_end_and_an_earlier_beginning(): void
    {
        $this->rates(2000_00, null, '2026-11');
        $id = (string) $this->flats['A1']->getKey();
        Rates::set($this->building, [$id => ['charge' => 2500_00]], '2026-12', $this->buildingUserId);
        $this->assertSame(4500_00, Charges::state($this->flats['A1'])['owed']);
        $this->refused('month_before', 'month', fn () => Rates::set($this->building, [$id => ['charge' => 1000_00]], '2026-11', $this->buildingUserId));
        // The other flat has one agreement only: it may begin earlier, and keeps what was owed before.
        $a2 = $this->flats['A2'];
        Rates::opening($a2, 700_00);
        Rates::set($this->building, [(string) $a2->getKey() => ['charge' => 2000_00]], '2026-10', $this->buildingUserId);
        $this->assertSame(700_00 + 3 * 2000_00, Charges::state($a2)['owed']);
        // 0 ends it from that month on; later it may begin again.
        Rates::set($this->building, [$id => ['charge' => 0]], '2026-12', $this->buildingUserId);
        $this->assertSame([2000_00, null], [Charges::state($this->flats['A1'])['owed'], Rates::now($this->flats['A1'])['charge']]);
        Rates::set($this->building, [$id => ['charge' => 100_00]], '2026-12', $this->buildingUserId);
        $this->assertSame(2100_00, Charges::state($this->flats['A1'])['owed']);
        $this->refused('no_charge', 'opening', fn () => Rates::opening(Flats::add($this->building, ['number' => 'C1'], $this->buildingUserId), 1_00));
        $this->refused('nobody', 'pick', fn () => Rates::set($this->building, [], '2026-12', $this->buildingUserId));
        $this->refused('not_flat', 'pick', fn () => Rates::set($this->building, [(string) Str::uuid() => ['charge' => 1_00]], '2026-12', $this->buildingUserId));
    }

    public function test_money_goes_to_the_oldest_first_and_the_reserve_into_its_fund(): void
    {
        $this->rates(2000_00, 500_00, '2026-10');
        $flat = $this->flats['B2'];
        $receipt = $this->take($flat, 4600_00)->first();
        // October 2,500, November 2,000 of the charge, then 100 of the reserve fund of November.
        $fund = Fund::query()->where('kind', Fund::RESERVE)->sole();
        $this->assertSame([-4000_00, -600_00, 10000_00 + 4600_00], [$this->buildingBooks('4979', $flat), $this->buildingBooks('4982', $flat, (string) $fund->getKey()), $this->buildingBooks('1010')]);
        $this->assertSame([600_00, 4600_00, 2], [Funds::money((string) $this->building->getKey(), (string) $fund->getKey()), $receipt->fresh()->paisa(), $receipt->vouchers()->count()]);
        $this->assertSame([(string) $this->flatTenant->getKey()], DB::table('ledger_lines')->whereNotNull('party_id')->where('business_id', $this->building->getKey())->distinct()->pluck('party_id')->map(strval(...))->all());
        $state = Charges::state($flat);
        $this->assertSame([2900_00, 1, '2026-11-01'], [$state['owed'], $state['months'], $state['since']]);
        $this->assertSame(['charge' => 4000_00, 'reserve' => 600_00, 'extra' => 0, 'fine' => 0], Charges::figures($this->building, '2026-12-01', '2026-12-31'));
        $this->assertSame(0, array_sum(Charges::figures($this->building, '2026-11-01', '2026-11-30')));
        // More than is owed is paid ahead, month by month, both parts.
        $this->take($flat, 2900_00 + 2500_00 + 2000_00);
        $state = Charges::state($flat);
        $this->assertSame([0, 4500_00, '2027-02-01'], [$state['owed'], $state['ahead'], $state['paid_until']]);
        $this->assertSame(500_00, $state['reserve']['ahead']);
        $this->assertSame(['A1', 'A2', 'B1'], Charges::dues($this->building)->map(fn ($r) => $r->flat->number)->all());
    }

    public function test_a_form_sent_twice_does_it_once_and_two_flats_in_one_sheet(): void
    {
        $this->rates(1000_00, null, '2026-12');
        [$a, $b] = [(string) $this->flats['A1']->getKey(), (string) $this->flats['B1']->getKey()];
        $form = ['account_id' => $this->buildingBank, 'day' => '2026-12-23', 'key' => (string) Str::uuid()];
        $first = Taking::take($this->building, [$a => ['sum' => 1000_00], $b => ['sum' => 400_00], (string) $this->flats['A2']->getKey() => ['sum' => null]], $form, $this->buildingUserId);
        $again = Taking::take($this->building, [$a => ['sum' => 1000_00], $b => ['sum' => 400_00]], $form, $this->buildingUserId);
        $this->assertSame([2, 2, 2], [$first->count(), $again->count(), FlatReceipt::query()->count()]);
        $this->assertSame(1400_00, $this->buildingBooks((string) DB::table('accounts')->where('id', $this->buildingBank)->value('code')));
        $this->refused('nobody_came', 'rows', fn () => Taking::take($this->building, [$a => ['sum' => 0]], ['key' => (string) Str::uuid()] + $form, $this->buildingUserId));
        $this->refused('day_later', 'day', fn () => Taking::take($this->building, [$a => ['sum' => 1_00]], ['key' => (string) Str::uuid(), 'day' => '2026-12-24'] + $form, $this->buildingUserId));
        $this->refused('not_flat', 'rows', fn () => Taking::take($this->building, [(string) Str::uuid() => ['sum' => 1_00]], ['key' => (string) Str::uuid()] + $form, $this->buildingUserId));
        $this->refused('party', 'party_id', fn () => Taking::take($this->building, [$a => ['sum' => 1_00, 'party_id' => (string) Str::uuid()]], ['key' => (string) Str::uuid()] + $form, $this->buildingUserId));
    }

    public function test_undoing_opens_the_right_month_again_from_both_pages(): void
    {
        $this->rates(1000_00, 200_00, '2026-11');
        $flat = $this->flats['A1'];
        $receipt = $this->take($flat, 2400_00)->first();
        $this->assertSame(0, Charges::state($flat)['owed']);
        Taking::undo($receipt, 'ভুল ফ্ল্যাট', $this->buildingUserId);
        $this->assertSame([2400_00, 0, false], [Charges::state($flat)['owed'], $this->buildingBooks('4982', $flat), $receipt->fresh()->stands()]);
        $this->refused('undone', 'reason', fn () => Taking::undo($receipt->fresh(), 'আবার', $this->buildingUserId));
        // One voucher of it, taken back on the page of vouchers.
        $second = $this->take($flat, 2400_00)->first();
        Vouchers::reverse($second->vouchers()->whereNull('fund_id')->sole(), 'ভুল হয়েছে', $this->buildingUserId);
        $this->assertSame([2000_00, 400_00, true], [Charges::state($flat)['owed'], $second->fresh()->paisa(), $second->fresh()->stands()]);
        // What the reserve fund has spent cannot be taken out of it.
        $fund = Fund::query()->where('kind', Fund::RESERVE)->sole();
        DB::transaction(function () use ($fund, $second) {
            \App\Modules\Ledger\Support\Posting::post($this->building, '2026-12-23', [(string) \App\Modules\Ledger\Support\SystemAccounts::ensure($this->building, '5969')->code => ['debit' => 400_00], '1010' => ['credit' => 400_00]], $fund, ['fund_id' => (string) $fund->getKey()]);
            $this->expectException(VoucherException::class);
            Taking::undo($second->fresh(), 'ভুল হয়েছে', $this->buildingUserId);
        });
    }

    public function test_a_levy_with_and_without_a_fund(): void
    {
        $flats = array_values($this->flats);
        $lift = FundBook::add($this->building, ['name' => 'লিফট ফান্ড', 'kind' => Fund::OTHER], $this->buildingUserId);
        $sums = array_fill_keys(array_map(fn (Flat $f) => (string) $f->getKey(), $flats), 5000_00);
        $key = (string) Str::uuid();
        $id = Charges::extra($this->building, $flats, $sums, '2026-12-01', 'লিফট মেরামত', (string) $lift->getKey(), $this->buildingUserId, $key);
        $this->assertSame($id, Charges::extra($this->building, $flats, $sums, '2026-12-01', 'লিফট মেরামত', (string) $lift->getKey(), $this->buildingUserId, $key));
        $water = Charges::extra($this->building, [$this->flats['A1']], $sums, '2026-12-05', 'পানি', null, $this->buildingUserId);
        $this->assertSame([10000_00, 5000_00], [Charges::state($this->flats['A1'])['owed'], Charges::state($this->flats['A2'])['owed']]);
        // 6,000: the older one first, into its fund; the rest for the water, into none.
        $receipt = $this->take($this->flats['A1'], 6000_00)->first();
        $this->assertSame([-5000_00, -6000_00], [$this->buildingBooks('4981', null, (string) $lift->getKey()), $this->buildingBooks('4981', $this->flats['A1'])]);
        $this->assertSame(['পানি', 'লিফট মেরামত'], $receipt->fresh()->parts()->pluck('words')->sort()->values()->all());
        $levy = Levies::find($this->building, $id);
        $this->assertSame([4, 20000_00, 5000_00, 15000_00, 3], [$levy->flats, $levy->asked, $levy->came, $levy->left, $levy->open]);
        $this->assertSame([1000_00, 4000_00], [Levies::find($this->building, $water)->came, Levies::find($this->building, $water)->left]);
        // Taken back only where nobody paid.
        $this->refused('levy_paid', 'reason', fn () => Levies::cancel($this->building, $id, null, 'ভুল'));
        $this->assertSame(1, Levies::cancel($this->building, $id, (string) $this->flats['B1']->getKey(), 'লাগবে না'));
        $this->assertSame(0, Charges::state($this->flats['B1'])['owed']);
        $this->refused('fund', 'fund_id', fn () => Charges::extra($this->building, $flats, $sums, '2026-12-01', 'x', (string) Str::uuid(), $this->buildingUserId));
        $this->refused('title', 'title', fn () => Charges::extra($this->building, $flats, $sums, '2026-12-01', ' ', null, $this->buildingUserId));
        $this->refused('nobody', 'pick', fn () => Charges::extra($this->building, $flats, [], '2026-12-01', 'x', null, $this->buildingUserId));
        $this->refused('over', 'rows', fn () => $this->take($this->flats['A2'], 5000_01, ['only' => 'extra']));
        $this->take($this->flats['A2'], 5000_00, ['only' => 'extra']);
        $this->assertSame(0, Charges::state($this->flats['A2'])['owed']);
    }

    public function test_letting_off_a_month_and_a_part(): void
    {
        $this->rates(1000_00, null, '2026-10');
        $flat = $this->flats['A1'];
        $plan = (string) Rates::now($flat)['charge']->getKey();
        Rates::letOff($flat, $plan, '2026-10-01', 0, 'বাসা খালি ছিল', $this->buildingUserId);
        Rates::letOff($flat, $plan, '2026-11-01', 400_00, 'অর্ধেক মাস', $this->buildingUserId);
        $state = Charges::state($flat);
        $this->assertSame([1400_00, '2026-11-01', 2], [$state['owed'], $state['since'], $state['months']]);
        $this->assertSame([[400_00, 'অর্ধেক মাস'], [0, 'বাসা খালি ছিল']], Rates::letOffs($flat)->map(fn ($o) => [$o->left, $o->why])->all());
        $this->refused('off_already', 'day', fn () => Rates::letOff($flat, $plan, '2026-10-01', 0, 'আবার', $this->buildingUserId));
        $this->refused('left', 'left', fn () => Rates::letOff($flat, $plan, '2026-12-01', 1000_00, 'কারণ', $this->buildingUserId));
        $this->refused('why', 'why', fn () => Rates::letOff($flat, $plan, '2026-12-01', 0, ' ', $this->buildingUserId));
        $this->refused('no_day', 'day', fn () => Rates::letOff($this->flats['A2'], $plan, '2026-12-01', 0, 'কারণ', $this->buildingUserId));
        Rates::letOffBack($flat, $plan, '2026-11-01');
        $this->assertSame(2000_00, Charges::state($flat)['owed']);
        // Another rate still works beside the rest of a month.
        Rates::set($this->building, [(string) $flat->getKey() => ['charge' => 1500_00]], '2026-12', $this->buildingUserId);
        $this->assertSame(2500_00, Charges::state($flat)['owed']);
        // A part of a levy that goes into no fund.
        $levy = Charges::extra($this->building, [$this->flats['B1']], [(string) $this->flats['B1']->getKey() => 900_00], '2026-12-10', 'ছাদ', null, $this->buildingUserId);
        $row = Levies::find($this->building, $levy)->rows->first();
        Rates::letOff($this->flats['B1'], $row->plan, '2026-12-10', 300_00, 'কমিটির সিদ্ধান্ত', $this->buildingUserId);
        $this->assertSame([300_00, 300_00], [Levies::find($this->building, $levy)->asked, Levies::find($this->building, $levy)->left]);
    }

    /** The rest of a month let off in part belongs to the month, not to the agreement that held it first. */
    public function test_a_part_let_off_goes_with_its_month_when_the_rate_changes(): void
    {
        $this->rates(1000_00, null, '2026-10');
        $flat = $this->flats['A1'];
        $id = (string) $flat->getKey();
        $now = fn () => (string) Rates::now($flat)['charge']->getKey();
        Rates::letOff($flat, $now(), '2026-12-01', 400_00, 'অর্ধেক মাস', $this->buildingUserId);
        Rates::set($this->building, [$id => ['charge' => 1500_00]], '2026-12', $this->buildingUserId);
        $this->assertSame([2400_00, [400_00]], [Charges::state($flat)['owed'], Rates::letOffs($flat)->pluck('left')->all()]);
        Rates::letOffBack($flat, $now(), '2026-12-01');
        $this->assertSame(3500_00, Charges::state($flat)['owed'], 'the whole month and not the rest beside it');
        // The charge ends with November: nothing of December is left, and none of it is shown as let off.
        Rates::letOff($flat, $now(), '2026-12-01', 400_00, 'অর্ধেক মাস', $this->buildingUserId);
        Rates::set($this->building, [$id => ['charge' => 0]], '2026-12', $this->buildingUserId);
        $this->assertSame([2000_00, 0], [Charges::state($flat)['owed'], Rates::letOffs($flat)->count()]);
    }

    public function test_a_charge_that_was_ended_before_it_began_is_in_nobodys_way(): void
    {
        $id = (string) $this->flats['A1']->getKey();
        $this->rates(1000_00, null, '2026-10');
        Rates::set($this->building, [$id => ['charge' => 2000_00]], '2027-01', $this->buildingUserId);
        Rates::set($this->building, [$id => ['charge' => 0]], '2027-01', $this->buildingUserId);
        $this->assertSame(1000_00, (int) Rates::now($this->flats['A1'])['charge']->amount_paisa);
        Rates::set($this->building, [$id => ['charge' => 1200_00]], '2026-12', $this->buildingUserId);
        $this->assertSame([3200_00, 1200_00], [Charges::state($this->flats['A1'])['owed'], (int) Rates::now($this->flats['A1'])['charge']->amount_paisa]);
        // Never a charge but one that was ended before its first day: the flat has none now.
        $new = Flats::add($this->building, ['number' => 'C1'], $this->buildingUserId);
        Rates::set($this->building, [(string) $new->getKey() => ['charge' => 900_00]], '2027-01', $this->buildingUserId);
        Rates::set($this->building, [(string) $new->getKey() => ['charge' => 0]], '2027-01', $this->buildingUserId);
        $this->assertNull(Rates::now($new)['charge']);
        // Written again, and then to begin a month earlier.
        Rates::set($this->building, [(string) $new->getKey() => ['charge' => 900_00]], '2027-01', $this->buildingUserId);
        Rates::set($this->building, [(string) $new->getKey() => ['charge' => 900_00]], '2026-12', $this->buildingUserId);
        $this->assertSame(900_00, Charges::state($new)['owed']);
    }

    /** The closing of a year brings income to zero in the books; what the flats paid stays what it was. */
    public function test_a_closed_year_still_shows_what_came(): void
    {
        $this->rates(1000_00, 200_00, '2026-06');
        $flat = $this->flats['A1'];
        Taking::take($this->building, [(string) $flat->getKey() => ['sum' => 1200_00, 'fine' => 50_00]], ['account_id' => $this->buildingCash, 'day' => '2026-06-20', 'key' => (string) Str::uuid()], $this->buildingUserId);
        $came = ['charge' => 1000_00, 'reserve' => 200_00, 'extra' => 0, 'fine' => 50_00];
        $rows = fn (string $by) => ChargeReport::rows($this->building, '2026-06-01', '2026-06-30', $by);
        [$figures, $before] = [Charges::figures($this->building, '2026-06-01', '2026-06-30'), [$rows('month'), $rows('flat'), $rows('kind')]];
        $this->assertSame($came, $figures);
        $checks = YearChecks::run($this->building, FiscalYear::of('2025-07-01', $this->building));
        YearCloses::close($this->building->refresh(), '2025-07-01', array_keys($checks['look']), null, null, $this->buildingUserId);
        $this->assertSame(0, $this->buildingBooks('4979'));
        $this->assertSame([$came, $before], [Charges::figures($this->building, '2026-06-01', '2026-06-30'), [$rows('month'), $rows('flat'), $rows('kind')]]);
    }

    public function test_the_fine_is_asked_once_and_only_when_a_rule_is_set(): void
    {
        $this->rates(1000_00, 100_00, '2026-10');
        $flat = $this->flats['A1'];
        $ask = fn () => \App\Modules\FlatCharges\Support\Fines::ask(\App\Modules\FlatCharges\Support\Fines::rule($this->building), Charges::state($flat), FlatSettings::today());
        $this->assertSame(0, $ask()['paisa']);
        FlatSettings::save($this->building, ['fine_paisa' => 50_00]);
        // Without a last day it is the end of the month: December is not late yet.
        $this->assertSame([100_00, '2026-11-01'], [$ask()['paisa'], $ask()['until']]);
        FlatSettings::save($this->building, ['last_day' => 10]);
        $this->assertSame([150_00, ['2026-10', '2026-11', '2026-12']], [$ask()['paisa'], $ask()['months']]);
        FlatSettings::save($this->building, ['fine_most_paisa' => 120_00]);
        $this->assertSame(120_00, $ask()['paisa']);
        // Paid with a part of the dues: settled, and income only now.
        $receipt = $this->take($flat, 1100_00, ['fine' => 80_00, 'why' => 'অনুরোধে কম'])->first();
        $this->assertSame([-80_00, 0, '2026-12-01', 120_00, 'অনুরোধে কম'], [$this->buildingBooks('4978', $flat), $ask()['paisa'], $receipt->fined_until->toDateString(), $receipt->fine_asked_paisa, $receipt->fine_why]);
        Taking::undo($receipt, 'ভুল হয়েছে', $this->buildingUserId);
        $this->assertSame(120_00, $ask()['paisa']);
        // Only the voucher with the charge and the fine is taken back, on the page of vouchers: that of the reserve fund stands, the fine is asked again.
        $receipt = $this->take($flat, 1100_00, ['fine' => 80_00])->first();
        Vouchers::reverse($receipt->vouchers()->whereNull('fund_id')->sole(), 'ভুল হয়েছে', $this->buildingUserId);
        $this->assertSame([true, 120_00], [$receipt->fresh()->stands(), $ask()['paisa']]);
    }

    public function test_what_is_owed_stays_with_the_flat_when_the_owner_changes(): void
    {
        $this->rates(1000_00, null, '2026-11');
        $flat = $this->flats['A1'];
        FlatPeople::moveIn($flat, 'owner', ['name' => 'নতুন মালিক', 'from' => '2026-12-15', 'replace' => true], $this->buildingUserId);
        $row = Charges::dues($this->building)->firstWhere(fn ($r) => $r->flat->is($flat));
        $this->assertSame([2000_00, 'নতুন মালিক', '2026-11-01'], [$row->owed, $row->party->name, $row->since]);
        $this->refused('owes', 'reason', fn () => Flats::putAway($flat, 'নেই', $this->buildingUserId));
        $this->take($flat, 2500_00);
        $this->refused('ahead', 'reason', fn () => Flats::putAway($flat, 'নেই', $this->buildingUserId));
        Taking::undo(FlatReceipt::query()->sole(), 'ভুল হয়েছে', $this->buildingUserId);
        $this->take($flat, 2000_00);
        Flats::putAway($flat, 'নেই', $this->buildingUserId);
        $this->buildingClock('2027-03-01 11:00');
        $this->assertSame(0, Charges::state($flat)['owed']);
    }

    public function test_a_flat_without_an_owner_can_pay_and_another_business_sees_nothing(): void
    {
        $flat = Flats::add($this->building, ['number' => 'C1'], $this->buildingUserId);
        $receipt = $this->take($flat, 500_00)->first();
        $this->assertSame([null, 500_00], [$receipt->party_id, Charges::state($flat)['ahead']]);
        $this->assertSame(Voucher::POSTED, $receipt->vouchers()->sole()->status);
        ['business' => $other] = $this->signInOwner('apartment');
        $this->assertNull(Taking::find($other, (string) $receipt->getKey()));
        $this->assertSame([0, 0], [Levies::all($other)->count(), array_sum(Charges::figures($other, '2026-01-01', '2026-12-31'))]);
        // No sum in the change log.
        $this->assertSame(0, DB::table('audit_logs')->where('business_id', $this->building->getKey())->where('event', 'like', 'community.building.charge%')->whereRaw("(coalesce(summary, '') || coalesce(meta::text, '') || coalesce(changes::text, '')) ~ '500|৫০০'")->count());
    }

    public function test_a_closed_building_keeps_its_sums_and_loses_the_words(): void
    {
        $this->rates(1000_00, null, '2026-11');
        $flat = $this->flats['A1'];
        Rates::letOff($flat, (string) Rates::now($flat)['charge']->getKey(), '2026-11-01', 0, 'অসুস্থ ছিলেন', $this->buildingUserId);
        FlatSettings::save($this->building, ['fine_paisa' => 50_00, 'last_day' => 10]);
        $receipt = $this->take($flat, 300_00, ['why' => 'অনুরোধে'])->first();
        $sets = collect(\App\Modules\DataExports\Support\ExportSets::business($this->building->refresh())['sets'])->keyBy('key');

        foreach (['flats' => 4, 'flat_people' => 5, 'flat_receipts' => 1, 'building_people' => 5] as $set => $n) {
            $this->assertNotNull($sets->get($set), $set.' of '.$sets->keys()->implode(' '));
            $this->assertCount($n, $sets[$set]['query']->get());
        }

        Taking::forget($this->buildingUserId);
        $this->assertSame('অনুরোধে', $receipt->refresh()->fine_why);
        $this->building->forceFill(['status' => 'closed'])->save();
        Taking::forget($this->buildingUserId);
        $this->assertSame([null, null, 700_00], [$receipt->refresh()->fine_why, $receipt->party_id, Charges::state($flat)['owed']]);
        $this->assertSame(0, DB::table('schedules')->whereRaw("attributes::text like '%অসুস্থ%'")->count());
    }

    private function rates(int $charge, ?int $reserve, string $month): int
    {
        return Rates::set($this->building, array_map(fn () => ['charge' => $charge, 'reserve' => $reserve], array_flip(Flats::active($this->building)->map(fn (Flat $f) => (string) $f->getKey())->all())), $month, $this->buildingUserId);
    }

    /** @param array<string, mixed> $more */
    private function take(Flat $flat, int $sum, array $more = []): Collection
    {
        return Taking::take($this->building, [(string) $flat->getKey() => ['sum' => $sum] + $more], ['account_id' => $this->buildingCash, 'day' => '2026-12-23', 'key' => (string) Str::uuid()], $this->buildingUserId);
    }

    private function refused(string $reason, string $field, Closure $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (FlatException $e) {
            $this->assertSame([$reason, $field], [$e->reason, $e->field]);
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }
}
