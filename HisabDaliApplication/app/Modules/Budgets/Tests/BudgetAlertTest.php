<?php

namespace App\Modules\Budgets\Tests;

use App\Models\Asset;
use App\Modules\Budgets\Support\Alerts;
use App\Modules\Budgets\Support\BudgetSettings;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M23.07 Who is warned, when, and how often. Added by hand (batch 23). */
class BudgetAlertTest extends TestCase
{
    use BudgetTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->open();
    }

    /** Written on the page of an expense, as a person does. */
    private function post_expense(string $code, string $taka, string $day = '2026-12-20'): TestResponse
    {
        return $this->post(route('panel.expenses.store'), ['_form' => 1, 'voucher_date' => $day, 'paid_in_full' => 1, 'full_account_id' => $this->account('1010'), 'lines' => [['account_id' => $this->account($code), 'amount' => $taka]]])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_an_expense_on_the_page_warns_at_once_and_each_level_only_once(): void
    {
        $this->budget(['5130' => 10000]);

        $this->post_expense('5130', '৭৯৯৯');
        $this->assertSame([], $this->notices());

        $this->post_expense('5130', '501');
        $this->assertSame(['খাবার ও বাজার: বাজেটের ৮৫% খরচ হয়েছে | ডিসেম্বর ২০২৬: ৳১০,০০০.০০-এর মধ্যে ৳৮,৫০০.০০ খরচ হয়েছে, বাকি ৳১,৫০০.০০।'], $this->notices());

        $this->post_expense('5130', '100');
        $this->assertSame(0, Alerts::run());
        $this->assertCount(1, $this->notices());

        $this->post_expense('5130', '2000');
        $this->assertCount(2, $this->notices());
        $this->assertStringContainsString('বাজেটের চেয়ে বেশি খরচ', $this->notices()[1]);
        $this->assertStringContainsString('৳৬০০.০০ বেশি', $this->notices()[1]);

        $this->post_expense('5130', '5000');
        $this->assertSame(0, Alerts::run());
        $this->assertCount(2, $this->notices());
        $this->assertSame('/panel/budgets?month=2026-12', DB::table('notifications')->where('type', 'budget.over')->value('url'));
        $this->assertDatabaseCount('sms_messages', 0);
    }

    public function test_the_evening_finds_what_was_missed_and_a_jump_over_both_levels_is_one_notice(): void
    {
        $this->budget(['5130' => 1000, '5100' => 1000, 'whole' => 100000]);
        // Written by code, no request: nothing is told yet.
        $this->spend('5130', 1500);
        $this->spend('5100', 850);
        $this->assertSame([], $this->notices());

        $this->assertSame(2, Alerts::run());
        $this->assertSame(0, Alerts::run());
        $this->assertSame(['first', 'second'], DB::table('budget_alerts')->orderBy('level')->pluck('level')->all());
        // Two lines in the app, one push for the day.
        $this->assertSame(1, DB::table('notifications')->where('type', 'budget.over')->where('channel', 'push')->count());
    }

    public function test_an_entry_that_is_rolled_back_or_only_reversed_tells_nothing(): void
    {
        $this->budget(['5130' => 1000]);
        $v = $this->spend('5130', 1500);
        Vouchers::reverse($v, 'ভুল লেখা হয়েছিল');
        $this->assertSame(0, Alerts::run());

        try {
            DB::transaction(function () {
                $this->spend('5130', 5000);
                throw new \RuntimeException('x');
            });
        } catch (\RuntimeException) {
        }
        $this->get(route('panel.budgets.index'))->assertOk();
        $this->assertSame([], $this->notices());
    }

    public function test_raising_the_budget_lets_the_level_be_told_for_the_new_sum(): void
    {
        $this->budget(['5130' => 1000]);
        $this->spend('5130', 1200);
        $this->assertSame(1, Alerts::run());

        // A little more is still too little: nothing new to say.
        $this->budget(['5130' => 1100]);
        $this->assertSame(0, Alerts::run());

        $this->budget(['5130' => 2000]);
        $this->assertSame(0, Alerts::run());
        $this->spend('5130', 900);
        $this->assertSame(1, Alerts::run());

        // Taken away and put back: nobody hears the same again.
        $this->budget(['5130' => 0]);
        $this->budget(['5130' => 2000]);
        $this->assertSame(0, Alerts::run());
        $this->assertCount(2, $this->notices());
    }

    public function test_the_levels_are_the_business_s_own_and_can_be_off(): void
    {
        $this->budget(['5130' => 1000]);
        $this->spend('5130', 600);
        $this->assertSame(0, Alerts::run());

        BudgetSettings::save($this->business, ['notice' => 0, 'first' => 50, 'second' => 120]);
        $this->assertSame(0, Alerts::run());
        BudgetSettings::save($this->business, ['notice' => 1, 'first' => 50, 'second' => 120]);
        $this->assertSame(1, Alerts::run());
        $this->spend('5130', 500);
        $this->assertSame(0, Alerts::run());
        $this->spend('5130', 100);
        $this->assertSame(1, Alerts::run());
    }

    public function test_last_month_still_warns_in_the_first_days_only(): void
    {
        $this->budget(['5130' => 1000], '2026-11');
        $this->spend('5130', 1500, '2026-11-20');
        $this->assertSame(0, Alerts::run());

        Carbon::setTestNow(Carbon::parse('2026-12-07 20:30', 'Asia/Dhaka'));
        $this->assertSame(1, Alerts::run());
        $this->assertStringContainsString('নভেম্বর ২০২৬', $this->notices()[0]);
    }

    public function test_an_asset_and_the_whole_are_told_by_name_and_only_to_who_may_see_the_budget(): void
    {
        $owner = $this->business->owner_id;
        $car = new Asset;
        $car->forceFill(['business_id' => $this->business->getKey(), 'asset_type' => 'vehicle', 'code' => 'VH-001', 'name' => 'গাড়ি'])->save();
        $clerk = $this->signInStaff($this->business, 'data_entry');
        $manager = $this->signInStaff($this->business, 'manager');
        DB::table('users')->where('id', $manager->getKey())->update(['locale' => 'en']);

        $this->budget(['5180' => 500], asset: (string) $car->getKey());
        $this->budget(['whole' => 500]);
        $this->spend('5180', 500, more: ['asset_id' => (string) $car->getKey()]);
        $this->assertSame(2, Alerts::run());

        $to = DB::table('notifications')->where('type', 'budget.over')->where('channel', 'in_app')->pluck('user_id')->countBy()->all();
        ksort($to);
        $want = [(string) $owner => 2, (string) $manager->getKey() => 2];
        ksort($want);
        $this->assertSame($want, $to);
        $this->assertArrayNotHasKey((string) $clerk->getKey(), $to);

        $titles = DB::table('notifications')->where('type', 'budget.over')->where('user_id', $manager->getKey())->where('channel', 'in_app')->pluck('title')->sort()->values()->all();
        $this->assertSame(['All costs: 100% of the budget is spent', 'Fuel (VH-001 গাড়ি): 100% of the budget is spent'], $titles);
    }

    public function test_a_fault_in_the_budget_never_stops_an_expense(): void
    {
        $this->budget(['5130' => 1000]);
        Schema::rename('budget_alerts', 'budget_alerts_gone');
        $this->post_expense('5130', '1500');
        $this->assertSame(150000, $this->ledger('5130'));
        $this->assertSame([], $this->notices());
    }

    public function test_many_entries_of_one_request_are_looked_at_once_and_a_business_without_a_budget_costs_one_question(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->spend('5130', 10);
        }

        $asked = [];
        DB::listen(function ($q) use (&$asked) {
            str_contains($q->sql, 'budget') && $asked[] = $q->sql;
        });
        $this->get(route('panel.expenses.create'))->assertOk();
        // One by the page itself (the hint), one by the look after the five entries.
        $this->assertCount(2, $asked);
        $this->assertStringContainsString('exists', $asked[0]);
    }
}
