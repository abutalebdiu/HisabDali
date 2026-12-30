<?php

namespace App\Modules\Staff\Tests;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\Sms\Tests\FakeSmsGateway;
use App\Modules\Staff\Support\InviteSms;
use App\Modules\Staff\Support\StaffInvites;
use App\Modules\Templates\Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M02.02 The SMS of an invitation from the business's own balance, the text to copy without it, and the notice in the app. Added by hand (batch 49). */
class InviteSmsTest extends TestCase
{
    use RefreshDatabase;

    private FakeSmsGateway $gateway;

    private Business $business;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->app->instance(SmsGateway::class, $this->gateway = new FakeSmsGateway);
        ['user' => $this->owner, 'business' => $this->business] = $this->signInOwner();
    }

    protected function tearDown(): void
    {
        CodeSms::$fakeMode = null;
        parent::tearDown();
    }

    private function add(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.staff.store'), $changes + ['name' => 'করিম মিয়া', 'mobile' => '০১৮১১০০০০০২', 'access' => 'invite', 'send_sms' => '1',
            'role_id' => Role::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('key', 'data_entry')->value('id')]);
    }

    private function member(string $mobile = '01811000002'): Membership
    {
        return Membership::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('mobile', 'like', '%'.substr($mobile, 1))->firstOrFail();
    }

    public function test_an_invitation_goes_by_sms_from_the_balance_of_the_business(): void
    {
        SmsWallet::credit($this->business, 5, 'grant');
        $page = $this->get(route('panel.staff.create', ['mobile' => '01811000002']))->assertOk();
        $this->assertSame(1, preg_match('/name="send_sms"[^>]*\schecked/', $page->getContent()));
        $page->assertSee('২টি পর্যন্ত SMS কাটবে')->assertSee('এখন আছে ৫টি')->assertSee('SMS-এ যা যাবে');

        $this->add()->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_ends_with($m, 'SMS-ও পাঠানো হয়েছে।'));

        $member = $this->member();
        $this->assertCount(1, $this->gateway->sent);
        ['to' => $to, 'body' => $body] = $this->gateway->sent[0];
        $this->assertSame('+8801811000002', $to);
        $this->assertStringContainsString('পরীক্ষার দোকান', $body);
        $this->assertStringContainsString('৭ দিন', $body);
        $this->assertStringNotContainsString('করিম', $body);
        $this->assertStringNotContainsString('পাসওয়ার্ড', $body);
        $this->assertStringNotContainsString(':', str_replace('হিসাবডালি:', '', $body));

        $sms = SmsMessage::withoutGlobalScope('business')->sole();
        $this->assertSame(['staff_invite', 'sent', (string) $member->getKey(), (string) $this->owner->getKey()], [$sms->purpose, $sms->status, (string) $sms->ref_id, (string) $sms->created_by]);
        $this->assertSame(5 - $sms->segments, SmsWallet::balance($this->business));
        // HisabDali pays nothing.
        $this->assertSame(0, DB::table('otp_requests')->count());

        $this->get(route('panel.staff.show', $member))->assertOk()->assertSee('শেষ SMS: পাঠানো হয়েছে')->assertSee($body)->assertSee('SMS-এ জানান');
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('কর্মী বা সদস্যকে আমন্ত্রণ');
    }

    public function test_without_balance_the_invitation_stands_and_the_text_can_be_copied(): void
    {
        $this->get(route('panel.staff.create', ['mobile' => '01811000002']))->assertOk()->assertSee('আমন্ত্রণ SMS ছাড়াও হবে')->assertSee(route('panel.sms_purchases.index'))->assertDontSee('SMS-এ যা যাবে');
        $this->add()->assertSessionHas('success', fn ($m) => str_contains($m, 'যথেষ্ট SMS নেই'));
        $member = $this->member();
        $this->assertSame([Membership::INVITED, []], [$member->status, $this->gateway->sent]);
        $this->assertSame('no_balance', SmsMessage::withoutGlobalScope('business')->sole()->status);
        $this->get(route('panel.staff.show', $member))->assertOk()->assertSee(InviteSms::of($this->business, $member))->assertSee(route('panel.sms_purchases.index'));
    }

    public function test_a_server_that_cannot_send_takes_nothing(): void
    {
        SmsWallet::credit($this->business, 5, 'grant');

        foreach (['off', 'log'] as $i => $mode) {
            CodeSms::$fakeMode = $mode;
            $this->get(route('panel.staff.create', ['mobile' => '0181100001'.$i]))->assertOk()->assertSee('এখন SMS পাঠানো যাচ্ছে না');
            $this->add(['mobile' => '0181100001'.$i])->assertSessionHas('success', fn ($m) => str_contains($m, 'এখন SMS পাঠানো যাচ্ছে না'));
        }

        $this->assertSame([5, 0, []], [SmsWallet::balance($this->business), SmsMessage::withoutGlobalScope('business')->count(), $this->gateway->sent]);
    }

    public function test_a_refused_sms_costs_nothing(): void
    {
        SmsWallet::credit($this->business, 5, 'grant');
        $this->gateway->refuse = true;
        $this->add()->assertSessionHas('success', fn ($m) => str_contains($m, 'SMS যায়নি, তাই SMS কাটা হয়নি'));
        $this->assertSame([5, Membership::INVITED], [SmsWallet::balance($this->business), $this->member()->status]);
    }

    public function test_no_tick_and_a_temporary_password_send_nothing(): void
    {
        SmsWallet::credit($this->business, 5, 'grant');
        $this->add(['send_sms' => null])->assertSessionHasNoErrors();
        $this->add(['mobile' => '01811000003', 'access' => 'password', 'temp_password' => 'gopon1234', 'temp_password_confirmation' => 'gopon1234'])->assertSessionHasNoErrors();
        $this->assertSame([[], 5], [$this->gateway->sent, SmsWallet::balance($this->business)]);
    }

    public function test_resend_sends_again_three_times_at_most(): void
    {
        SmsWallet::credit($this->business, 20, 'grant');
        $this->add();
        $member = $this->member();

        foreach (range(1, 4) as $i) {
            $this->post(route('panel.staff.resend', $member), ['send_sms' => '1'])->assertSessionHas($i < 4 ? 'success' : 'error');
        }

        $this->assertSame([3, 4], [$member->fresh()->invite_resend_count, count($this->gateway->sent)]);

        // Stopped and invited again: the SMS goes when it is ticked.
        $member->forceFill(['status' => Membership::REMOVED, 'removed_at' => now()])->save();
        $this->get(route('panel.staff.show', $member))->assertOk()->assertSee('SMS-এ জানান');
        $this->post(route('panel.staff.restore', $member), ['send_sms' => '1'])->assertSessionHas('success', fn ($m) => str_contains($m, 'SMS-ও পাঠানো হয়েছে'));
        $this->assertCount(5, $this->gateway->sent);
    }

    public function test_somebody_with_an_account_reads_it_in_the_app_in_the_own_language(): void
    {
        SmsWallet::credit($this->business, 5, 'grant');
        $person = User::factory()->create(['locale' => 'en']);
        $this->add(['mobile' => $person->mobile])->assertSessionHasNoErrors();

        $row = Notification::query()->where('user_id', $person->getKey())->where('channel', 'in_app')->sole();
        $this->assertSame(['staff.invite', 'team', null, 'New invite', '/account'], [$row->type, $row->group_key, $row->business_id, $row->title, $row->safeUrl()]);
        $this->assertStringContainsString('invited you to join as "Data entry"', $row->body);
        $this->assertStringContainsString('invited you to join as "Data entry"', $this->gateway->sent[0]['body']);
        $this->assertStringContainsString('7 days', $this->gateway->sent[0]['body']);

        $this->actingAs($person);
        $this->freshAccess();
        $this->get(route('account.notices'))->assertOk()->assertSee('New invite');
        $this->get(route('account.home'))->assertOk()->assertSee('পরীক্ষার দোকান');
    }

    public function test_long_names_stay_within_two_parts_and_the_admins_template_counts(): void
    {
        $this->seed(NotificationTemplateSeeder::class);
        $this->business->forceFill(['name' => str_repeat('মেসার্স রহিম অ্যান্ড ব্রাদার্স ', 3)])->save();
        $this->add(['send_sms' => null]);
        $member = $this->member();

        foreach (['bn', 'en'] as $l) {
            app()->setLocale($l);
            $text = InviteSms::of($this->business->fresh(), $member);
            $this->assertLessThanOrEqual(2, SmsText::segments($text), $text);
            $this->assertStringContainsString('…', $text);
        }
    }

    public function test_pages_in_english_and_a_manager_sees_no_tick(): void
    {
        SmsWallet::credit($this->business, 5, 'grant');
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $this->add(['name' => 'Karim Mia']);
        $member = $this->member();

        foreach ([route('panel.staff.create', ['mobile' => '01811000009']), route('panel.staff.show', $member)] as $url) {
            $html = $this->get($url)->assertOk()->assertSee('Tell by SMS')->getContent();
            $this->assertDoesNotMatchRegularExpression('/\bstaff\.(sms|notice)[a-z_.]*/', strip_tags($html));
        }

        $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.staff.show', $member))->assertOk()->assertDontSee('name="send_sms"', false);
        $this->post(route('panel.staff.resend', $member), ['send_sms' => '1'])->assertForbidden();
        $this->assertCount(1, $this->gateway->sent);
    }

    public function test_one_number_is_not_told_without_end_by_taking_the_invitation_back(): void
    {
        SmsWallet::credit($this->business, 100, 'grant');

        foreach (range(1, 9) as $i) {
            $done = $this->add();
            $this->member()->delete();
        }

        $this->assertCount(8, $this->gateway->sent);
        $done->assertSessionHas('success', fn ($m) => str_ends_with($m, __('staff.sms.done.often')));
        // Another number still gets its own.
        $this->add(['mobile' => '01811000003']);
        $this->assertCount(9, $this->gateway->sent);
    }

    public function test_two_presses_at_the_same_moment_send_one(): void
    {
        SmsWallet::credit($this->business, 10, 'grant');
        $this->add(['send_sms' => null]);
        $this->member()->forceFill(['status' => Membership::REMOVED, 'removed_at' => now()])->save();

        // Both requests found the person stopped; the second one comes to the row while the first one sends.
        $second = $this->member();
        $this->gateway->before = function () use ($second) {
            $this->gateway->before = null;
            $this->assertFalse(StaffInvites::restore($second, $this->owner));
        };
        $this->post(route('panel.staff.restore', $this->member()), ['send_sms' => '1'])->assertSessionHas('success');
        $this->assertSame([1, Membership::INVITED], [count($this->gateway->sent), $second->status]);
    }

    public function test_the_cost_shown_covers_a_person_who_reads_bangla(): void
    {
        SmsWallet::credit($this->business, 5, 'grant');
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $this->business->forceFill(['name' => 'Rahim Store'])->save();
        $person = User::factory()->create(['locale' => 'bn']);
        $this->get(route('panel.staff.create', ['mobile' => $person->mobile]))->assertOk()->assertSee('Takes up to 2 SMS');
        $this->add(['mobile' => $person->mobile, 'name' => 'Karim'])->assertSessionHasNoErrors();
        $this->assertSame(3, SmsWallet::balance($this->business));
        // Known by now: the page of the person says it to the row, and a number without an account reads English like the owner.
        $this->get(route('panel.staff.show', $this->member($person->mobile)))->assertOk()->assertSee('Takes up to 2 SMS');
        $this->get(route('panel.staff.create', ['mobile' => '01811000009']))->assertOk()->assertSee('Takes up to 1 SMS');
    }
}
