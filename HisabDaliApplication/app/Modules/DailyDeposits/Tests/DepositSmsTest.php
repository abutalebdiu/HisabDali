<?php

namespace App\Modules\DailyDeposits\Tests;

use App\Models\Business;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\DepositSms;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M38.02 The SMS to the driver: off at the start, once per deposit, not at night, from the SMS the business bought. Added by hand (batch 21). */
class DepositSmsTest extends TestCase
{
    use DailyTestSetup, RefreshDatabase;

    private const NOTHING = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

    private function switchOn(Business $business, int $balance = 10): void
    {
        $this->put(route('panel.daily_deposits.settings.save'), ['back_days' => '৭', 'paper' => 'a5', 'sms' => '1'])->assertSessionHasNoErrors();
        $this->openBusinessAs($business->owner, $business->fresh());
        $balance > 0 && SmsWallet::credit($business, $balance, 'grant');
    }

    public function test_off_at_the_start_and_the_cost_is_said_before(): void
    {
        [, $business] = $this->ready(700, '+8801711000001');
        $this->pay($this->row($business), '700');
        $this->assertNull(DailyDeposit::query()->sole()->sms_state);
        $this->assertSame(self::NOTHING, DepositSms::run());
        $this->get(route('panel.daily_deposits.settings'))->assertOk()->assertSee('প্রতি জমায় ১ টি SMS কাটবে')->assertSee('আপনার ০ টি SMS আছে')->assertSee('পরীক্ষার দোকান: ২৩/১২ জমা ৭০০ টাকা পেলাম। বাকি ২০০ টাকা।');
        $this->put(route('panel.daily_deposits.settings.save'), ['back_days' => '99', 'paper' => 'a5'])->assertSessionHasErrors('back_days');
    }

    public function test_one_sms_for_each_deposit_with_what_is_still_owed(): void
    {
        [, $business] = $this->ready(700, '+8801711000001');
        $this->switchOn($business);
        $this->pay($this->row($business), '500');
        $this->pay($this->row($business), '200');
        $this->assertSame(['sent' => 2] + self::NOTHING, DepositSms::run());
        $this->assertSame(self::NOTHING, DepositSms::run());
        $sms = SmsMessage::query()->orderBy('created_at')->orderBy('id')->get();
        $this->assertSame(['পরীক্ষার দোকান: ২৩/১২ জমা ৫০০ টাকা পেলাম। বাকি ২০০ টাকা।', 'পরীক্ষার দোকান: ২৩/১২ জমা ২০০ টাকা পেলাম। বাকি নেই।'], $sms->pluck('body')->all());
        $this->assertSame([10 - (int) $sms->sum('segments'), 'daily_deposit', '+8801711000001'], [(int) SmsWallet::balance($business), $sms[0]->purpose, $sms[0]->mobile]);
        $this->get(route('panel.daily_deposits.show', DailyDeposit::query()->orderBy('id')->first()))->assertOk()->assertSee('চালককে পাঠানো হয়েছে');
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('চালকের জমা');
    }

    public function test_not_at_night_and_not_when_it_was_reversed_or_switched_off(): void
    {
        [, $business] = $this->ready(700, '+8801711000001');
        $this->switchOn($business);
        $this->clockAt(self::DAY.' 23:10');
        $first = $this->pay($this->row($business), '100');
        $this->pay($this->row($business), '200');
        $this->assertSame(self::NOTHING, DepositSms::run());
        $this->post(route('panel.daily_deposits.reverse', $first), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->clockAt('2026-12-24 07:05');
        $this->assertSame(['sent' => 1, 'failed' => 0, 'skipped' => 1], DepositSms::run());
        $this->assertSame('reversed', $first->fresh()->sms_reason);

        $this->clockAt('2026-12-24 23:30');
        $this->openDay($business, '2026-12-24');
        $third = $this->pay($this->row($business, '2026-12-24'), '50');
        $this->put(route('panel.daily_deposits.settings.save'), ['back_days' => '7', 'paper' => 'a5'])->assertSessionHasNoErrors();
        $this->clockAt('2026-12-25 08:00');
        $this->assertSame(self::NOTHING, DepositSms::run());
        $this->assertSame(['skipped', 1], [$third->fresh()->sms_state, SmsMessage::query()->count()]);
    }

    public function test_no_balance_no_mobile_and_a_run_that_stopped(): void
    {
        [, $business] = $this->ready(700, '+8801711000001');
        $this->switchOn($business, 0);
        $deposit = $this->pay($this->row($business), '100');
        $this->assertSame(['sent' => 0, 'failed' => 1, 'skipped' => 0], DepositSms::run());
        $this->assertSame('no_balance', $deposit->fresh()->sms_reason);

        SmsWallet::credit($business, 5, 'grant');
        $stuck = $this->pay($this->row($business), '100');
        DailyDeposit::query()->whereKey($stuck->id)->update(['sms_state' => 'sending', 'updated_at' => now()->subMinutes(30)]);
        $late = $this->pay($this->row($business), '100');
        DailyDeposit::query()->whereKey($late->id)->update(['sms_from' => now()->subDay(), 'created_at' => now()->subDay()]);
        $this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 1], DepositSms::run());
        $this->assertSame(['interrupted', 'late', 5], [$stuck->fresh()->sms_reason, $late->fresh()->sms_reason, (int) SmsWallet::balance($business)]);

        $deposit->party->forceFill(['sms_opt_out' => true])->save();
        $this->assertNull($this->pay($this->row($business), '100')->sms_state);
    }
}
