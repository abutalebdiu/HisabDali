<?php

namespace App\Modules\VehicleIncidents\Tests;

use App\Models\Asset;
use App\Modules\CoreReports\Support\ExpenseReport;
use App\Modules\DailyDeposits\Models\DailyLetOff;
use App\Modules\DailyDeposits\Support\Arrears;
use App\Modules\DailyDeposits\Support\ArrearsList;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use App\Modules\VehicleIncidents\Support\IncidentMoney;
use App\Modules\VehicleIncidents\Support\Incidents;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M37.06 The money of an incident: the accounts, who bears what, taking back in the right order, and the driver's part in his daily deposits. Added by hand (batch 24). */
class IncidentMoneyTest extends TestCase
{
    use IncidentTestSetup, RefreshDatabase;

    public function test_a_cost_the_drivers_part_and_money_of_the_other_side(): void
    {
        [$user, $business, $driver, $duty] = $this->ready();
        $this->openDay($business);
        $incident = $this->incident($business, $duty);
        $asset = Asset::query()->find($duty->asset_id);
        $at = fn (string $name) => route('panel.vehicle_incidents.'.$name, $incident);
        $form = $this->costForm($business, '৫,০০০');
        $this->post($at('cost'), $form)->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', '৳৫,০০০.০০ খরচ লেখা হয়েছে।');
        // Pressed twice: once.
        $this->post($at('cost'), $form)->assertSessionHas('success', 'এটা আগেই লেখা হয়েছে, আবার লেখা হয়নি।');
        $cost = $this->lastMoney('cost');
        $this->assertStringStartsWith('VI-', $cost->voucher->number);
        $this->assertSame([(string) $duty->asset_id, (string) $user->id], [(string) $cost->voucher->asset_id, (string) $cost->created_by]);
        $this->assertSame([500000, 500000, -500000], [$this->book($business, '5955'), $this->book($business, '5955', $asset), $this->book($business, '1010')]);

        // A part is still to be paid to the workshop.
        $workshop = Party::query()->create(['name' => 'করিম মোটরস']);
        $this->post($at('cost'), $this->costForm($business, '1000', ['cost_pay' => 'due', 'cost_account_id' => '']))->assertSessionHasErrors(['cost_party_id' => 'বাকি থাকলে কে পাবেন তা বেছে দিন।']);
        $this->post($at('cost'), $this->costForm($business, '1000', ['cost_pay' => 'due', 'cost_party_id' => (string) $workshop->id]))->assertSessionHasNoErrors();
        $this->assertSame([600000, -500000, 100000], [$this->book($business, '5955'), $this->book($business, '1010'), abs(PartyBalances::onCodes((string) $business->id, (string) $workshop->id, ['2010']))]);

        $this->post($at('share'), $this->shareForm('2000.50'))->assertSessionHasNoErrors()->assertSessionHas('success', 'চালকের নামে ৳২,০০০.৫০ লেখা হয়েছে।');
        $this->assertStringStartsWith('VS-', $this->lastMoney('share')->voucher->number);
        $this->post($at('recovery'), $this->backForm($business, '1500'))->assertSessionHasNoErrors();
        $this->assertStringStartsWith('VR-', $this->lastMoney('recovery')->voucher->number);
        $this->assertSame([-350050, 270050, -350000], [$this->book($business, '5960', $asset), $this->owes($business, $driver), $this->book($business, '1010')]);
        $this->assertSame(['cost' => 600000, 'share' => 200050, 'back' => 150000, 'own' => 249950], collect(IncidentMoney::of($incident))->only(['cost', 'share', 'back', 'own'])->sortKeysUsing(fn ($a, $b) => array_search($a, ['cost', 'share', 'back', 'own']) <=> array_search($b, ['cost', 'share', 'back', 'own']))->all());
        $this->assertBalanced($business);

        // Profit: the cost of the vehicle goes down on a line of its own, and nothing of it is "moved to stock".
        $id = (string) $business->id;
        $this->assertSame(['income' => 70000, 'expense' => 249950, 'profit' => -179950], ProfitService::totals($id, '2026-12-01', '2026-12-31', ProfitService::assetFilter($asset)));
        $sections = ProfitService::sections($id, '2026-12-01', '2026-12-31');
        $this->assertSame([['5955', 600000], ['5960', -350050]], array_map(fn ($l) => [$l['code'], $l['amount']], $sections['running']['lines']));
        $this->assertSame([[], 'running'], [$sections['moved_to_stock']['lines'], ExpenseReport::sectionOf('5960', 'contra_expense')]);

        $this->get($at('show'))->assertOk()->assertSee('৳২,৪৯৯.৫০')->assertSee('করিম মোটরস পাবেন')->assertSee('মোবাইলে কথা বলছিলেন')->assertSee('চালকের বাকি ৳২,০০০.৫০');
        $this->get(route('panel.vouchers.show', $this->lastMoney('share')->voucher_id))->assertOk()->assertSee('দুর্ঘটনায় চালকের অংশ');
    }

    public function test_others_never_bear_more_than_the_cost(): void
    {
        [, $business, , $duty] = $this->ready();
        $incident = $this->incident($business, $duty);
        $at = fn (string $name) => route('panel.vehicle_incidents.'.$name, $incident);
        $this->post($at('share'), $this->shareForm('100'))->assertSessionHasErrors(['share_amount' => 'আগে খরচ লিখুন।']);
        $this->post($at('recovery'), $this->backForm($business, '100'))->assertSessionHasErrors(['back_amount' => 'আগে খরচ লিখুন।']);
        $this->post($at('cost'), $this->costForm($business, '1000'))->assertSessionHasNoErrors();
        $this->post($at('recovery'), $this->backForm($business, '400'))->assertSessionHasNoErrors();
        $this->post($at('share'), $this->shareForm('600.01'))->assertSessionHasErrors(['share_amount' => 'মালিকের ভাগে এখন ৳৬০০.০০ আছে, এর বেশি লেখা যায় না।']);
        $this->post($at('share'), $this->shareForm('600', ['share_note' => ' ']))->assertSessionHasErrors('share_note');
        $this->post($at('share'), $this->shareForm('600'))->assertSessionHasNoErrors();
        $this->post($at('recovery'), $this->backForm($business, '1'))->assertSessionHasErrors('back_amount');
        $this->get($at('show'))->assertOk()->assertSee('সব খরচ অন্যদের নামে লেখা হয়ে গেছে।');

        foreach ([['cost_amount' => '0'], ['cost_amount' => 'abc'], ['cost_day' => '2026-12-24'], ['cost_day' => '2026-12-22'], ['cost_what' => 'gift'], ['cost_account_id' => (string) Str::uuid()]] as $bad) {
            $this->post($at('cost'), $bad + $this->costForm($business, '10'))->assertSessionHasErrors(array_key_first($bad));
        }

        // The cost cannot go while others bear it, neither here nor on the page of vouchers.
        $cost = $this->lastMoney('cost');
        $why = 'এই খরচের ওপর ৳১,০০০.০০ চালক বা অন্যদের নামে লেখা আছে। আগে সেটা বাতিল করুন।';
        $this->post(route('panel.vehicle_incidents.money.reverse', [$incident, $cost]), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasErrors(['reason' => $why]);
        $this->post(route('panel.vouchers.reverse', $cost->voucher_id), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল']);
        $this->assertTrue($cost->voucher->fresh()->isPosted());

        try {
            Vouchers::reverse($cost->voucher->fresh(), 'ভুল অঙ্ক লেখা হয়েছিল');
            $this->fail();
        } catch (VoucherException $e) {
            $this->assertSame($why, $e->getMessage());
        }

        // In the right order everything is as before.
        foreach (['share', 'recovery', 'cost'] as $kind) {
            $this->post(route('panel.vehicle_incidents.money.reverse', [$incident, $this->lastMoney($kind)]), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasNoErrors();
        }

        $this->post(route('panel.vehicle_incidents.money.reverse', [$incident, $cost]), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasErrors('reason');
        $this->assertSame([0, 0, 0, 70000], array_map(fn ($c) => $this->book($business, $c), ['5955', '5960', '1010', '1100']));
        $this->get($at('show'))->assertOk()->assertSee('বাতিল হয়েছে');
    }

    public function test_the_part_is_in_his_arrears_and_a_deposit_pays_it_off_once(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $this->openDay($business);
        $id = (string) $business->id;
        $party = (string) $driver->party_id;
        $incident = $this->incident($business, $duty);
        $this->post(route('panel.vehicle_incidents.cost', $incident), $this->costForm($business, '1000'))->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_incidents.share', $incident), $this->shareForm('500'))->assertSessionHasNoErrors();
        $share = $this->lastMoney('share');

        // 700 of the day and 500 of the accident, each once.
        $this->assertSame(120000, $this->owes($business, $driver));
        $parts = Arrears::of($id, [$party])[$party];
        $this->assertSame([[70000, null], [50000, (string) $share->voucher_id]], array_map(fn ($p) => [$p['left'], $p['row'] === null ? $p['voucher'] : null], $parts));
        $list = ArrearsList::of($business, self::DAY)['rows'][0];
        $this->assertSame([0, 70000, 0, 50000, 120000], [$list['before'], $list['due'], $list['in'], $list['else'], $list['next']]);
        $this->assertSame(['owed', 50000], [Incidents::sharesOf($id, $party)->sole()['state'], Incidents::sharesOf($id, $party)->sole()['left']]);
        $this->get(route('panel.daily_deposits.driver', $driver))->assertOk()->assertSee('৳১,২০০.০০');

        // Old money: the due of the day goes first, then the part.
        $pay = fn (string $amount) => $this->post(route('panel.daily_deposits.driver.store', $driver), ['amount' => $amount, 'account_id' => $this->cashId($business), 'day' => self::DAY, 'key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $pay('900');
        $this->assertSame([30000, 'part', 30000], [$this->owes($business, $driver), Incidents::sharesOf($id, $party)->sole()['state'], Incidents::sharesOf($id, $party)->sole()['left']]);
        $pay('300');
        $this->assertSame([0, 'paid', 0], [$this->owes($business, $driver), Incidents::sharesOf($id, $party)->sole()['state'], Incidents::sharesOf($id, $party)->sole()['left']]);
        // It is no income: only the due of the day is.
        $this->assertSame([-70000, 100000, -50000, 20000], [$this->book($business, '4950'), $this->book($business, '5955'), $this->book($business, '5960'), $this->book($business, '1010')]);
        $next = ArrearsList::of($business, self::DAY)['rows'][0];
        $this->assertSame([120000, 50000, 0], [$next['in'], $next['else'], $next['next']]);
        $this->get(route('panel.vehicle_incidents.show', $incident))->assertOk()->assertSee('চালক শোধ করেছেন');
        $this->clockAt('2026-12-24 09:00');
        DayBook::run();
        $this->assertSame([0, 70000], [ArrearsList::of($business, '2026-12-24')['rows'][0]['before'], $this->owes($business, $driver)]);
    }

    public function test_letting_him_off_is_taking_the_part_back(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $this->openDay($business);
        $id = (string) $business->id;
        $incident = $this->incident($business, $duty);
        $this->post(route('panel.vehicle_incidents.cost', $incident), $this->costForm($business, '1000'))->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_incidents.share', $incident), $this->shareForm('400'))->assertSessionHasNoErrors();

        // From the page of vouchers it is the same: the page of the incident reads the voucher.
        $this->post(route('panel.vouchers.reverse', $this->lastMoney('share')->voucher_id), ['reason' => 'মালিক মাফ করেছেন']);
        $this->assertSame([70000, 0, 0], [$this->owes($business, $driver), $this->book($business, '5960'), $this->book($business, '4960')]);
        $this->assertSame(['back', 0], [Incidents::sharesOf($id, (string) $driver->party_id)->sole()['state'], Incidents::sharesOf($id, (string) $driver->party_id)->sole()['left']]);
        $this->assertSame([70000], array_column(Arrears::of($id, [(string) $driver->party_id])[(string) $driver->party_id], 'left'));

        // What the pages of the daily deposit let off is a discount on all he owes, and leaves the accident as it is.
        $this->post(route('panel.vehicle_incidents.share', $incident), $this->shareForm('400'))->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '800'))->assertSessionHasNoErrors();
        $this->assertSame([30000, 80000, -40000, 1], [$this->owes($business, $driver), $this->book($business, '4960'), $this->book($business, '5960'), DailyLetOff::query()->count()]);
        $this->assertSame(60000, IncidentMoney::of($incident)['own']);
    }

    public function test_the_last_payment_settles_a_fine(): void
    {
        [, $business, , $duty] = $this->ready();
        $incident = $this->incident($business, $duty, ['kind' => 'fine', 'expected_paisa' => 300000, 'deadline_on' => '2026-12-30']);
        $this->get(route('panel.vehicle_incidents.show', $incident))->assertOk()->assertSee('value="৩০০০"', false)->assertSee('আর ৭ দিন');
        $this->post(route('panel.vehicle_incidents.cost', $incident), $this->costForm($business, '৩০০০', ['cost_what' => 'fine', 'cost_over' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([VehicleIncident::SETTLED, self::DAY, 300000], [$incident->fresh()->state, $incident->fresh()->settled_on->toDateString(), $this->book($business, '5955')]);
        $this->post(route('panel.vehicle_incidents.cost', $incident), $this->costForm($business, '10'))->assertSessionHasErrors('cost_amount');
        // What was wrong can still be taken back.
        $this->post(route('panel.vehicle_incidents.money.reverse', [$incident, VehicleIncidentMoney::query()->sole()]), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->book($business, '5955'));
    }

    public function test_the_books_of_a_closed_month_refuse(): void
    {
        [, $business, , $duty] = $this->ready();
        $incident = $this->incident($business, $duty, ['day' => '2026-11-10', 'at' => null]);
        $business->forceFill(['lock_date' => '2026-11-30'])->save();
        $this->post(route('panel.vehicle_incidents.cost', $incident), $this->costForm($business, '10', ['cost_day' => '2026-11-11']))->assertSessionHasErrors('cost_amount');
        $this->assertSame(0, VehicleIncidentMoney::query()->count());
        $this->post(route('panel.vehicle_incidents.cost', $incident), $this->costForm($business, '10'))->assertSessionHasNoErrors();
    }
}
