<?php

namespace App\Modules\MessMoney\Tests;

use App\Modules\MessMoney\Models\MessMessage;
use App\Modules\MessMoney\Models\MessMonth;
use App\Modules\MessMoney\Support\AccountSms;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Models\SmsMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M54.04 to M54.06 Sending the accounts, and what other pages say of a mess: dues, parties, combined profit, dashboard, the log. Added by hand (batch 33). */
class MessElsewhereTest extends TestCase
{
    use MoneySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    private function closedNovember(): MessMonth
    {
        $this->eaten('2026-11-01', '2026-11-30', ['rafiq' => 100, 'karim' => 200]);
        $this->spend('5130', 4500_00, '2026-11-05');
        $this->give(['rafiq' => 2000_00], '2026-11-02');

        return $this->close('2026-11');
    }

    public function test_each_member_with_a_login_is_told_without_a_sum(): void
    {
        $row = $this->closedNovember();
        $told = Notification::query()->withoutGlobalScopes()->where('type', 'mess.month_ready')->get();
        $this->assertSame([(string) $this->rafiqUser->getKey()], $told->where('channel', Notification::IN_APP)->pluck('user_id')->map(strval(...))->values()->all());
        $json = $told->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertDoesNotMatchRegularExpression('/2000|1500|৳|রফিক|করিম/u', $json);
        // The log names no sum and no person.
        $log = DB::table('audit_logs')->where('business_id', $this->mess->getKey())->where('event', 'like', 'home.mess.%')->get()->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('home.mess.month.closed', $log);
        $this->assertDoesNotMatchRegularExpression('/রফিক|করিম|450000|4,?500/u', $log);
        $this->asRafiq();
        $this->get(route('panel.mess_money.mine', ['month' => '2026-11']))->assertOk()->assertSee('৳৫০০.০০ পাবেন');
        $this->assertSame('closed', $row->state);
    }

    public function test_sms_is_off_then_only_for_who_agreed_once_and_after_a_yes(): void
    {
        $this->closedNovember();
        $url = route('panel.mess_months.sms', '2026-11');
        $pick = ['pick' => [(string) $this->mate['rafiq']->getKey(), (string) $this->mate['karim']->getKey()]];
        $this->get($url)->assertOk()->assertSee('বন্ধ আছে');
        $this->post(route('panel.mess_months.sms.send', '2026-11'), $pick + ['yes' => '1'])->assertSessionHasErrors('pick');
        MessSettings::save($this->mess, ['sms_close' => true]);
        $this->mate['rafiq']->forceFill(['sms_ok' => true, 'sms_ok_on' => '2026-11-01'])->save();
        // Agreed, but the mess has no SMS: nothing goes and nothing is marked.
        $this->post(route('panel.mess_months.sms.send', '2026-11'), $pick + ['yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertSame([0, 0], [MessMessage::query()->count(), SmsMessage::query()->count()]);
        \App\Modules\Sms\Support\SmsWallet::credit($this->mess, 20, 'adjust');
        $this->get($url)->assertOk()->assertSee('SMS নিতে রাজি হওয়ার কথা লেখা নেই');
        $page = $this->post(route('panel.mess_months.sms.send', '2026-11'), $pick)->assertOk()->assertSee('হ্যাঁ, পাঠান')->assertSee('পাবেন ৳৫০০');
        $page->assertDontSee('করিম');
        $this->assertSame(0, SmsMessage::query()->count());
        $this->post(route('panel.mess_months.sms.send', '2026-11'), $pick + ['yes' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('panel.mess_months.show', '2026-11'));
        $sent = SmsMessage::query()->sole();
        $this->assertSame([AccountSms::PURPOSE, '+8801711000901'], [$sent->purpose, $sent->mobile]);
        $this->assertStringContainsString('মিল ৩০, রেট ৳৫০', $sent->body);
        $this->assertStringNotContainsString('করিম', $sent->body);
        $this->post(route('panel.mess_months.sms.send', '2026-11'), $pick + ['yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertSame(1, SmsMessage::query()->count());
        // In the night nothing goes.
        $this->mate['karim']->forceFill(['sms_ok' => true])->save();
        $this->messClock('2026-12-24 22:30');
        $this->post(route('panel.mess_months.sms.send', '2026-11'), $pick + ['yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertFalse(AccountSms::veiled());
    }

    public function test_the_account_with_the_mess_is_no_due_of_a_customer(): void
    {
        $this->closedNovember();

        foreach (['panel.dues.index', 'panel.parties.index'] as $name) {
            $html = $this->get(route($name))->assertOk()->getContent();
            $this->assertStringNotContainsString('৩,০০০', $html, $name);
        }

        $this->get(route('panel.parties.show', $this->mate['karim']->party_id))->assertOk()->assertDontSee('৩,০০০');
        $this->get(route('panel.vouchers.index'))->assertOk()->assertSee('মাসের খরচের ভাগ');
        $share = \App\Models\Voucher::query()->where('voucher_type', 'mess_share')->sole();
        $this->get(route('panel.vouchers.show', $share))->assertOk();
    }

    public function test_a_mess_stands_apart_from_the_profit_of_businesses(): void
    {
        $this->closedNovember();
        $this->get(route('panel.profit_loss.combined', ['period' => 'this_fy']))->assertOk()->assertSee('নিজের, পরিবারের ও মেসের হিসাব')->assertSeeInOrder(['নিজের, পরিবারের ও মেসের হিসাব', 'নমুনা মেস', '৪,৫০০']);
    }

    public function test_quick_buttons_of_a_mess(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.mess_costs.create'))->assertSee(route('panel.mess_money.give'))->assertDontSee(route('panel.sales.create'));
        $this->asRafiq();
        $this->get(route('panel.home'))->assertOk()->assertDontSee(route('panel.mess_costs.create'));
    }

    public function test_the_figures_forget_the_names_when_the_owner_goes(): void
    {
        $row = $this->closedNovember();
        $this->mess->forceFill(['status' => 'closed'])->save();
        AccountSms::forget($this->messUserId);
        $this->assertStringNotContainsString('রফিক', json_encode($row->refresh()->figures, JSON_UNESCAPED_UNICODE));
        $this->assertSame(4500_00, $row->figures['total']);
    }

    public function test_the_demo_mess_is_made_once_and_adds_up(): void
    {
        \App\Models\User::factory()->create(['mobile' => '+8801711000001', 'mobile_verified_at' => now()]);

        foreach ([1, 2] as $time) {
            (new \App\Modules\Mess\Database\Seeders\MessDemoSeeder)->run();
        }

        $demo = \App\Modules\Mess\Database\Seeders\MessDemoSeeder::business();
        $row = MessMonth::query()->withoutGlobalScopes()->where('business_id', $demo->getKey())->sole();
        $this->assertSame('2026-11', $row->month);
        $this->assertSame($row->figures['total'], $row->figures['shared']);
        $books = \App\Modules\MessMoney\Support\MessBooks::balances($demo, '2026-11-30');

        foreach ($row->figures['people'] as $p) {
            $this->assertSame($p['balance'], $books[$p['party_id']]);
        }
    }
}
