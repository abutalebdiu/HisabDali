<?php

namespace App\Modules\Sms\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsGateways;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M22.06 SMS log and M22.07 SMS balance through the screens (SRS R1 Part 7
 * §7.7, §7.8). Written by hand in batch 5; not run yet (no vendor/ in the
 * build box). Needs the batch's new permission keys
 * (core.notification.sms.view, core.notification.sms.update) merged into
 * Permissions::rows().
 */
class SmsPagesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        ['business' => $this->business, 'user' => $this->owner] = $this->signInOwner('retail');
        SmsWallet::credit($this->business, 100, 'grant', null, null, 'শুরুতে ফ্রি SMS');
    }

    private function send(string $body, string $purpose = 'statement'): SmsMessage
    {
        return BusinessSms::send($this->business, '01712345678', $body, $purpose, null, null, (string) $this->owner->getKey());
    }

    public function test_the_log_lists_messages_and_filters_by_status_and_purpose(): void
    {
        $this->send('রহিম ট্রেডার্স: আপনার বাকি ৳২,৫০০.০০');
        $failed = $this->send('বাকির রিমাইন্ডার পরীক্ষা', 'dues_reminder');
        BusinessSms::report($failed, 'failed', 'নম্বর বন্ধ');

        $this->get(route('panel.sms.index'))->assertOk()
            ->assertSee('রহিম ট্রেডার্স: আপনার বাকি ৳২,৫০০.০০')
            ->assertSee('বাকির রিমাইন্ডার পরীক্ষা');

        $this->get(route('panel.sms.index', ['status' => 'failed']))->assertOk()
            ->assertSee('বাকির রিমাইন্ডার পরীক্ষা')
            ->assertDontSee('রহিম ট্রেডার্স: আপনার বাকি');

        $this->get(route('panel.sms.index', ['purpose' => 'statement']))->assertOk()
            ->assertSee('রহিম ট্রেডার্স: আপনার বাকি')
            ->assertDontSee('বাকির রিমাইন্ডার পরীক্ষা');
    }

    public function test_the_log_filters_by_date_in_dhaka_with_bangla_digits(): void
    {
        $this->send('আজকের SMS');
        $today = now('Asia/Dhaka')->toDateString();
        $yesterday = now('Asia/Dhaka')->subDay()->toDateString();
        $bn = fn (string $d) => strtr($d, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);

        $this->get(route('panel.sms.index', ['from' => $bn($today), 'to' => $bn($today)]))->assertOk()->assertSee('আজকের SMS');
        $this->get(route('panel.sms.index', ['to' => $yesterday]))->assertOk()->assertDontSee('আজকের SMS');
    }

    public function test_the_owner_marks_a_sent_message_failed_and_gets_the_segments_back(): void
    {
        $sms = $this->send('hello');
        $this->assertSame(99, SmsWallet::balance($this->business));

        $this->get(route('panel.sms.show', $sms))->assertOk()->assertSee(__('sms.manual.title'));

        $this->post(route('panel.sms.status', $sms), ['status' => 'failed', 'error' => 'নম্বর বন্ধ ছিল'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('panel.sms.show', $sms))
            ->assertSessionHas('success');

        $this->assertSame(SmsMessage::FAILED, $sms->fresh()->status);
        $this->assertSame(100, SmsWallet::balance($this->business));

        // A second report on a closed message is refused.
        $this->post(route('panel.sms.status', $sms), ['status' => 'delivered'])->assertSessionHas('error');
    }

    /** Batch 50: the company tells nothing about arrival, and the pages say so; the hours come from the setting. */
    public function test_the_pages_say_what_sent_means_and_how_to_get_the_balance_back(): void
    {
        config(['hisabdali.sms_business.refund_hours' => 12]);
        $sms = $this->send('hello');
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('ফোনে পৌঁছেছে কি না, কোম্পানি তা জানায় না')->assertSee('পাঠানোর ১২ ঘণ্টার মধ্যে লিখলে ব্যালেন্স ফেরত আসে');
        $this->get(route('panel.sms.show', $sms))->assertOk()->assertSee('ফোনে পৌঁছেছে কি না, কোম্পানি তা জানায় না')->assertSee('পাঠানোর ১২ ঘণ্টার মধ্যে')->assertSee('পৌঁছায়নি');
        $this->withSession(['locale' => 'en'])->get(route('panel.sms.show', $sms))->assertOk()->assertSee('does not tell whether it reached the phone')->assertSee('within 12 hours')->assertDontSee('sms.manual')->assertDontSee('sms.sent_means');
        $this->travel(13)->hours();
        $this->post(route('panel.sms.status', $sms), ['status' => 'failed', 'error' => 'ফোনে বলেছেন, পাননি'])->assertSessionHas('success', 'The SMS is marked as not arrived. Nothing came back, as 12 hours had passed.');
        $this->assertSame(99, SmsWallet::balance($this->business));
    }

    public function test_a_code_of_the_company_is_said_in_words(): void
    {
        $sms = $this->send('hello');
        BusinessSms::report($sms, 'failed', 'bulksmsbd_1032');
        $this->get(route('panel.sms.show', $sms))->assertOk()->assertSee('ঠিকানা (IP) SMS কোম্পানির তালিকায় নেই')->assertDontSee('bulksmsbd_1032');
        $this->assertSame('SMS কোম্পানি নেয়নি (কোড ১০১৩)', SmsGateways::why('bulksmsbd_1013'));
        $this->assertSame('SMS কোম্পানির সাথে যোগাযোগ হয়নি', SmsGateways::why('bulksmsbd_unreachable'));
        $this->assertSame('নম্বর বন্ধ ছিল', SmsGateways::why('নম্বর বন্ধ ছিল'));
        $this->assertSame('', SmsGateways::why(null));

        foreach (['1002', '1003', '1005', '1007', '1011', '1032'] as $code) {
            foreach (['bn', 'en'] as $locale) {
                $this->assertNotSame('sms.errors.bulksmsbd_'.$code, __('sms.errors.bulksmsbd_'.$code, [], $locale));
            }
        }
    }

    public function test_failed_needs_a_reason(): void
    {
        $sms = $this->send('hello');

        $this->post(route('panel.sms.status', $sms), ['status' => 'failed'])->assertSessionHasErrors('error');
        $this->post(route('panel.sms.status', $sms), ['status' => 'lost'])->assertSessionHasErrors('status');
    }

    public function test_the_balance_page_shows_the_balance_and_its_entries(): void
    {
        $this->send('hello');

        $this->get(route('panel.sms.balance'))->assertOk()
            ->assertViewHas('balance', 99)
            ->assertViewHas('limit', 50)
            ->assertSee('শুরুতে ফ্রি SMS');
    }

    public function test_the_owner_sets_the_low_limit_in_bangla_digits(): void
    {
        $this->put(route('panel.sms.alert_update'), ['low_balance_alert' => '১২০'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('panel.sms.balance'));

        $this->assertSame(120, SmsWallet::lowLimit($this->business->fresh()));
        $this->assertTrue(SmsWallet::isLow($this->business->fresh()));

        $this->put(route('panel.sms.alert_update'), ['low_balance_alert' => '100001'])->assertSessionHasErrors('low_balance_alert');
        $this->put(route('panel.sms.alert_update'), ['low_balance_alert' => '-1'])->assertSessionHasErrors('low_balance_alert');
    }

    public function test_the_balance_card_partial_renders(): void
    {
        CurrentBusiness::set($this->business, $this->business->memberships()->firstOrFail());

        $html = view('sms::partials.balance_card', ['business' => $this->business])->render();

        $this->assertStringContainsString(route('panel.sms.balance'), $html);
    }

    public function test_a_manager_sees_the_log_but_cannot_set_a_status_or_the_limit(): void
    {
        $sms = $this->send('hello');
        $this->signInStaff($this->business, 'manager');

        $this->get(route('panel.sms.index'))->assertOk();
        $this->get(route('panel.sms.balance'))->assertOk();
        $this->post(route('panel.sms.status', $sms), ['status' => 'delivered'])->assertForbidden();
        $this->put(route('panel.sms.alert_update'), ['low_balance_alert' => '10'])->assertForbidden();
    }

    public function test_a_data_entry_person_cannot_see_the_sms_log(): void
    {
        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.sms.index'))->assertForbidden();
    }

    public function test_another_business_cannot_open_a_message(): void
    {
        $sms = $this->send('hello');
        $this->signInOwner('retail');

        $this->get(route('panel.sms.show', $sms))->assertNotFound();
    }
}
