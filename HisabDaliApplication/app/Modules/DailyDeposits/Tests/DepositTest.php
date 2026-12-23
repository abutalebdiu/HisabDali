<?php

namespace App\Modules\DailyDeposits\Tests;

use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\DailyDeposits\Support\Targets;
use App\Modules\Ledger\Support\OwnAccounts;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M38.02 Deposits from the list: many at once, once each, the right accounts, receipt, taken back; permissions and other businesses. Added by hand (batch 21). */
class DepositTest extends TestCase
{
    use DailyTestSetup, RefreshDatabase;

    public function test_many_rows_at_once_a_bad_one_does_not_lose_the_others(): void
    {
        $this->clockAt(self::DAY.' 20:00');
        [$user, $business] = $this->owner();
        $rows = $drivers = [];

        foreach (['রহিম', 'করিম', 'জব্বার', 'সালাম'] as $i => $name) {
            $drivers[$i] = $this->driver($business, $name);
            $this->target($business, $this->duty($business, $this->vehicle($business, 'ঢাকা থ ১১-১১১'.$i), $drivers[$i]), 700);
            $rows[$i] = $this->row($business, self::DAY, $drivers[$i]);
        }

        $bkash = OwnAccounts::create($business, 'mobile_wallet', 'বিকাশ', 'bKash');
        $send = ['day' => self::DAY, 'rows' => []];

        foreach (['৭০০', '1,000.50', 'abc', ''] as $i => $amount) {
            $send['rows'][(string) $rows[$i]->id] = ['amount' => $amount, 'key' => (string) Str::uuid(), 'seen' => '0', 'account_id' => $i === 1 ? (string) $bkash->id : (string) Deposits::accounts((string) $business->id)->first()->id];
        }

        $response = $this->post(route('panel.daily_deposits.store'), $send);
        $response->assertRedirect(route('panel.daily_deposits.index', ['day' => self::DAY]))->assertSessionHasErrors(['rows', "rows.{$rows[2]->id}.amount"])->assertSessionDoesntHaveErrors(["rows.{$rows[0]->id}.amount"])->assertSessionHas('success');
        $this->assertSame([(string) $rows[2]->id], array_keys(session()->getOldInput('rows')));
        $this->assertSame([0, -30050, 70000, 70000], array_map(fn ($d) => $this->owes($business, $d), $drivers));
        $this->assertSame([70000, 100050], [$this->book($business, '1010'), (int) $bkash->fresh()->balance()]);

        // The page shows who still has to come, the sums by account and by who wrote it.
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('অগ্রিম জমা ৳৩০০.৫০')->assertSee('৳১,৭০০.৫০')->assertSee('বিকাশ')->assertSee($user->name)->assertSee('value="abc"', false);

        // The same page sent again writes nothing twice.
        unset($send['rows'][(string) $rows[2]->id]);
        $this->post(route('panel.daily_deposits.store'), $send)->assertSessionHasNoErrors()->assertSessionHas('success', 'এই জমা আগেই লেখা হয়েছে, আবার লেখা হয়নি।');
        $this->assertSame(2, DailyDeposit::query()->count());
        $this->post(route('panel.daily_deposits.store'), ['day' => self::DAY, 'rows' => [(string) $rows[3]->id => ['amount' => ' ']]])->assertSessionHasErrors('rows');
    }

    public function test_several_deposits_a_day_old_money_and_paid_ahead(): void
    {
        [, $business, $driver] = $this->ready();
        $this->pay($this->row($business), '300');
        $this->pay($this->row($business), '200');
        $this->assertSame([20000, 50000], [$this->owes($business, $driver), $this->row($business)->paid()]);
        $this->clockAt('2026-12-24 20:00');
        $this->openDay($business, '2026-12-24');
        // Whole: 700 of today; with the old money 900.
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('পুরো ৳৭০০.০০')->assertSee('বাকিসহ ৳৯০০.০০')->assertSee('আগের ৳২০০.০০');
        $this->pay($this->row($business, '2026-12-24'), '1000');
        $this->assertSame(-10000, $this->owes($business, $driver));
        $this->assertSame([0, 20000, -10000], array_values(array_map(fn ($d) => DriverMoney::before((string) $business->id, [(string) $driver->party_id], $d)[(string) $driver->party_id], ['2026-12-23', '2026-12-24', '2026-12-25'])));
        // Next day 600 is enough.
        $this->clockAt('2026-12-25 20:00');
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('পুরো ৳৬০০.০০')->assertDontSee('বাকিসহ');
    }

    public function test_two_phones_do_not_write_the_same_money(): void
    {
        [, $business, $driver] = $this->ready();
        $row = $this->row($business);
        $mine = $this->typed($row, '700');
        $this->pay($row, '700');
        $this->post(route('panel.daily_deposits.store'), $mine)->assertSessionHasErrors("rows.{$row->id}.amount");
        $this->assertSame([0, 1], [$this->owes($business, $driver), DailyDeposit::query()->count()]);
    }

    public function test_the_whole_button_without_javascript_only_fills_the_box(): void
    {
        [, $business] = $this->ready();
        $row = $this->row($business);
        $send = $this->typed($row, '');
        $key = $send['rows'][(string) $row->id]['key'];
        $this->post(route('panel.daily_deposits.store'), $send + ['fill' => $row->id.':70000'])->assertRedirect(route('panel.daily_deposits.index', ['day' => self::DAY]).'#row-'.$row->id);
        $this->assertSame(0, DailyDeposit::query()->count());
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('value="৭০০"', false)->assertSee('value="'.$key.'"', false);
    }

    public function test_a_variable_target_is_income_only_when_it_comes(): void
    {
        $this->clockAt(self::DAY.' 09:00');
        [, $business] = $this->owner();
        $driver = $this->driver($business);
        $duty = $this->duty($business, $this->vehicle($business), $driver);
        $this->target($business, $duty, null, self::DAY, ['mode' => 'variable']);
        $row = $this->row($business);
        $this->assertSame([DailyDay::VARIABLE, 0, 0], [$row->mode, $this->dues($business), $this->owes($business, $driver)]);
        $deposit = $this->pay($row, '৮৫০');
        $this->assertSame([-85000, 0, 85000, 'income'], [$this->book($business, '4950', $duty->vehicle), $this->owes($business, $driver), $this->book($business, '1010'), $deposit->kind]);
        // Money of the day stands, so it did run.
        $this->post(route('panel.daily_deposits.stood', $row), ['rows' => [(string) $row->id => ['reason' => 'sick']]])->assertSessionHasErrors("rows.{$row->id}.day");
        $this->post(route('panel.daily_deposits.reverse', $deposit), ['reason' => 'ভুল গাড়িতে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.stood', $row), ['rows' => [(string) $row->id => ['reason' => 'sick']]])->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.store'), $this->typed($row->fresh(), '100'))->assertSessionHasErrors("rows.{$row->id}.amount");
        $this->assertSame(0, $this->book($business, '4950'));
    }

    public function test_a_deposit_is_shown_printed_and_taken_back(): void
    {
        [$user, $business, $driver] = $this->ready();
        $deposit = $this->pay($this->row($business), '500');
        $this->get(route('panel.daily_deposits.show', $deposit))->assertOk()->assertSee('মোট বাকি ৳২০০.০০')->assertSee($user->name);
        // Later money does not change what the receipt says.
        $this->pay($this->row($business), '200');

        foreach (DailySettings::PAPERS as $paper) {
            $this->get(route('panel.daily_deposits.receipt', [$deposit, 'paper' => $paper]))->assertOk()->assertSee('paper-'.$paper, false)->assertSee('রহিম')->assertSee('৳৫০০.০০')->assertSee('৳২০০.০০')->assertSee('এখনো বাকি')->assertDontSee('daily_deposits.');
        }

        $this->post(route('panel.daily_deposits.reverse', $deposit), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.daily_deposits.reverse', $deposit), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.reverse', $deposit), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasErrors('reason');
        $this->assertSame([50000, 20000, 20000], [$this->owes($business, $driver), $this->book($business, '1010'), $this->row($business)->paid()]);
        $this->get(route('panel.daily_deposits.receipt', $deposit))->assertOk()->assertSee('বাতিল');
        $this->get(route('panel.daily_deposits.show', $deposit))->assertOk()->assertSee('ভুল অঙ্ক লেখা হয়েছিল');
        $this->get(route('panel.vouchers.show', $deposit->voucher_id))->assertOk();
    }

    public function test_the_page_of_a_driver_and_his_old_money(): void
    {
        [, $business, $driver] = $this->ready();
        $this->pay($this->row($business), '400');
        $this->clockAt('2027-01-02 09:00');
        $key = (string) Str::uuid();
        $account = (string) Deposits::accounts((string) $business->id)->first()->id;
        $send = ['amount' => '৩০০', 'account_id' => $account, 'day' => '2027-01-02', 'key' => $key];
        $this->post(route('panel.daily_deposits.driver.store', $driver), $send)->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.driver.store', $driver), $send)->assertSessionHasNoErrors();
        $this->assertSame([2, 0], [DailyDeposit::query()->count(), $this->owes($business, $driver)]);
        $this->post(route('panel.daily_deposits.driver.store', $driver), ['key' => (string) Str::uuid(), 'day' => '2026-12-20'] + $send)->assertSessionHasErrors('day');
        $this->post(route('panel.daily_deposits.driver.store', $driver), ['key' => (string) Str::uuid(), 'amount' => '0'] + $send)->assertSessionHasErrors('amount');
        $this->get(route('panel.daily_deposits.driver', $driver))->assertOk()->assertSee('জানুয়ারি')->assertSee('আগের বাকি থেকে')->assertSee('মোট বাকি ৳৩০০.০০');
        $this->get(route('panel.daily_deposits.driver', [$driver, 'month' => '২০২৬-১২']))->assertOk()->assertSee('৳৭০০.০০')->assertSee('৳৪০০.০০')->assertSee('মোট বাকি ৳৩০০.০০');
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('আগের বাকি থেকে আলাদা জমা');
        // The books agree with the money page.
        $this->assertSame(70000, (int) MoneyAccounts::overview($business)['total']);
    }

    public function test_a_deposit_for_an_earlier_day_says_when_it_was_written(): void
    {
        [, $business] = $this->ready();
        $this->clockAt('2026-12-25 09:00');
        $deposit = $this->pay($this->row($business), '700');
        $this->assertSame([self::DAY, self::DAY], [$deposit->day->toDateString(), $deposit->voucher->voucher_date->toDateString()]);
        $this->get(route('panel.daily_deposits.index', ['day' => self::DAY]))->assertOk()->assertSee('পেছনের তারিখের এন্ট্রি, ২ দিন পরে লেখা')->assertSee('২৫-১২-২০২৬ ০৯:০০')->assertSee('রাতে লিখতে পারিনি');
        $this->rules($business, ['back_days' => 1]);
        $this->openBusinessAs($business->owner, $business->fresh());
        $this->post(route('panel.daily_deposits.store'), $this->typed($this->row($business), '10'))->assertSessionHasErrors('rows');
        $this->post(route('panel.daily_deposits.store'), ['day' => '2026-12-26'] + $this->typed($this->row($business), '10'))->assertSessionHasErrors('day');
        // A row cannot be sent as one of another day.
        $this->post(route('panel.daily_deposits.store'), ['day' => '2026-12-25'] + $this->typed($this->row($business), '10'))->assertSessionHasErrors('rows');
        $this->assertSame(1, DailyDeposit::query()->count());
    }

    public function test_rights_and_other_businesses(): void
    {
        [$user, $business, $driver] = $this->ready();
        $deposit = $this->pay($this->row($business), '100');
        $row = $this->row($business);
        $target = Targets::query((string) $business->id)->sole();

        // Data entry writes deposits and days, but takes none back and sets no amounts.
        $this->signInStaff($business, 'data_entry');
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('id="amount-', false);
        $this->post(route('panel.daily_deposits.store'), $this->typed($row, '50'))->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.reverse', $deposit), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertForbidden();
        $this->get(route('panel.daily_targets.index'))->assertOk()->assertDontSee('name="by"', false);
        $this->post(route('panel.daily_targets.raise'), ['how' => 'more', 'by' => '100', 'from' => self::DAY, 'all' => 1])->assertForbidden();
        $this->post(route('panel.daily_targets.stop', $target), ['stop_from' => self::DAY])->assertForbidden();
        $this->get(route('panel.daily_deposits.settings'))->assertForbidden();

        $this->signInStaff($business, 'viewer');
        $this->post(route('panel.daily_deposits.store'), $this->typed($row, '50'))->assertForbidden();
        $this->post(route('panel.daily_deposits.stood', $row), [])->assertForbidden();

        [, $other] = $this->owner();
        $this->get(route('panel.daily_deposits.show', $deposit))->assertNotFound();
        $this->get(route('panel.daily_deposits.receipt', $deposit))->assertNotFound();
        $this->get(route('panel.daily_deposits.driver', $driver))->assertNotFound();
        $this->get(route('panel.daily_targets.show', $target))->assertNotFound();
        $this->post(route('panel.daily_deposits.stood', $row), [])->assertNotFound();
        $this->post(route('panel.daily_targets.stop', $target), ['stop_from' => self::DAY])->assertNotFound();
        $this->post(route('panel.daily_deposits.store'), $this->typed($row, '50'))->assertSessionHasErrors('rows');
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertDontSee('রহিম');
        $foreign = (string) Deposits::accounts((string) $business->id)->first()->id;
        $mine = $this->driver($other);
        $this->post(route('panel.daily_deposits.driver.store', $mine), ['amount' => '10', 'account_id' => $foreign, 'day' => self::DAY, 'key' => (string) Str::uuid()])->assertSessionHasErrors('account_id');
        $this->assertSame([2, 55000], [DB::table('daily_deposits')->count(), $this->owes($business, $driver)]);

        // The module off: no page.
        $this->asMember($user, $business);
        DB::table('business_modules')->where('business_id', $business->id)->where('module', 'M38')->update(['enabled' => false]);
        $this->get(route('panel.daily_deposits.index'))->assertRedirect(route('panel.home'));
    }

    public function test_owner_only_reversal_is_respected(): void
    {
        [, $business] = $this->ready();
        $deposit = $this->pay($this->row($business), '100');
        $business->forceFill(['settings' => ['reversal_needs_owner_approval' => true] + (array) $business->settings])->save();
        $this->signInStaff($business, 'manager');
        $this->post(route('panel.daily_deposits.reverse', $deposit), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHas('error');
        $this->assertTrue($deposit->fresh()->counts());
        $this->get(route('panel.daily_deposits.show', $deposit))->assertOk()->assertDontSee('name="reason"', false);
    }

    public function test_the_card_of_the_dashboard(): void
    {
        [, $business] = $this->ready();
        $this->pay($this->row($business), '300');
        $this->assertSame(['due' => 70000, 'in' => 30000, 'left' => 40000, 'drivers' => 1, 'waiting' => 1, 'stood' => 0], DriverMoney::ofDay((string) $business->id, self::DAY));
        $this->get(route('panel.home'))->assertOk()->assertSee('আজকের দৈনিক জমা')->assertSee('৳৪০০.০০');
        $this->assertSame([], ReportRegistry::errors());
    }

    public function test_profit_by_vehicle_and_the_tasks_page_know_it_right(): void
    {
        [, $business, , $duty] = $this->ready();
        $this->pay($this->row($business), '300');
        $this->get(route('panel.profit_loss.index'))->assertOk()->assertSee('৳৭০০.০০');
        // The phone gets no targets with the reminders.
        $user = $business->owner;
        $seen = fn (string $entity) => SyncScope::query($business, $user, SyncEntities::get($entity))->count();
        $this->assertSame([0, 0], [$seen('schedule'), $seen('schedule_occurrence')]);
        $this->assertSame([-70000], [$this->book($business, '4950', $duty->vehicle)]);
    }
}
