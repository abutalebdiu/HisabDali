<?php

namespace App\Modules\NumberChange\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\NumberChange\Models\AccountSecurityRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M01.06 Recovery, number release and the admin queue
 * (/account-recovery, /admin/number-recovery). Written by hand (not run
 * yet: the public page needs routes/site.php to load module route files).
 * AC-M01.06-04 (release refused for an active account), release of a
 * dormant one, recovery → approval → new password, review note 10–500,
 * no decision on one's own account, numbers masked in the list.
 */
class NumberRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Otp::$sent = [];
    }

    private function code(string $purpose, string $mobile): string
    {
        foreach (array_reverse(Otp::$sent) as $sent) {
            if ($sent['purpose'] === $purpose && $sent['mobile'] === $mobile) {
                return $sent['code'];
            }
        }

        $this->fail("No {$purpose} code for {$mobile}");
    }

    private function dormant(string $mobile): User
    {
        $user = User::factory()->create(['mobile' => $mobile, 'name' => 'করিম মিয়া']);
        $user->forceFill(['last_login_at' => now()->subDays(200), 'created_at' => now()->subDays(600)])->save();

        return $user;
    }

    public function test_release_is_refused_for_an_active_account(): void
    {
        User::factory()->create(['mobile' => '+8801711000004', 'last_login_at' => now()->subDay()]);

        $this->post(route('account_recovery.code'), ['for' => 'release', 'mobile' => '01711000004']);
        $this->post(route('account_recovery.release'), ['mobile' => '01711000004', 'code' => $this->code('number_release', '+8801711000004')])
            ->assertSessionHas('error', __('number_change.msg.release_refused_active'));

        $this->assertFalse(AccountSecurityRequest::query()->exists());
    }

    public function test_release_of_a_dormant_account_after_approval(): void
    {
        $old = $this->dormant('+8801711000023');

        $this->post(route('account_recovery.code'), ['for' => 'release', 'mobile' => '01711000023']);
        $this->post(route('account_recovery.release'), ['mobile' => '01711000023', 'code' => $this->code('number_release', '+8801711000023'), 'claim_note' => 'নতুন সিম কিনেছি'])
            ->assertSessionHas('status', __('number_change.msg.request_received'));

        $request = AccountSecurityRequest::query()->sole();
        $this->assertSame('number_release', $request->request_type);

        // A second one for the same number: MSG-M01.06-08, no new row.
        $this->assertSame(__('number_change.msg.open_exists'), \App\Modules\NumberChange\Support\MobileChange::release('+8801711000023', null));
        $this->assertSame(1, AccountSecurityRequest::query()->count());

        $this->signInAdmin(['operations']);
        $this->patch(route('admin.number_recovery.approve', $request), ['review_note' => 'ছোট'])->assertSessionHasErrors('review_note');
        $this->patch(route('admin.number_recovery.approve', $request), ['checks' => ['place'], 'review_note' => 'নম্বরের নতুন মালিক যাচাই করা হয়েছে'])
            ->assertSessionHas('success');

        $old->refresh();
        $this->assertNull($old->mobile);
        $this->assertSame('0023', $old->mobile_last4);
        $this->assertNotNull($old->mobile_released_at);
        $this->assertSame('dormant', $old->status);
        $this->assertSame('completed', $request->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('event', 'core.account.mobile.released')->exists());

        // The number is free for a new account.
        User::factory()->create(['mobile' => '+8801711000023']);
    }

    public function test_recovery_answer_does_not_tell_whether_an_account_exists(): void
    {
        $this->post(route('account_recovery.code'), ['for' => 'recover', 'mobile' => '01811000022']);
        $this->post(route('account_recovery.recover'), [
            'account_mobile' => '01711000099',
            'new_mobile' => '01811000022',
            'code' => $this->code('change_mobile_new', '+8801811000022'),
            'answers' => ['business_name' => 'করিম পোল্ট্রি', 'place' => 'মোকামতলা', 'party_or_plot' => 'আজিজ ফিড'],
        ])->assertSessionHas('status', __('number_change.msg.request_received'));

        $this->assertFalse(AccountSecurityRequest::query()->exists());
    }

    public function test_recovery_approval_then_new_password(): void
    {
        $karim = $this->dormant('+8801711000021');

        $this->post(route('account_recovery.code'), ['for' => 'recover', 'mobile' => '01811000022']);
        $this->post(route('account_recovery.recover'), [
            'account_mobile' => '01711000021',
            'new_mobile' => '01811000022',
            'code' => $this->code('change_mobile_new', '+8801811000022'),
            'answers' => ['business_name' => 'করিম পোল্ট্রি', 'place' => 'মোকামতলা', 'party_or_plot' => 'আজিজ ফিড', 'staff_contact' => '01911000027'],
            'claim_note' => str_repeat('ক', 20),
        ])->assertSessionHas('status', __('number_change.msg.request_received'));

        $request = AccountSecurityRequest::query()->sole();
        $this->assertSame('dormant_recovery', $request->request_type);
        $this->assertSame('মোকামতলা', $request->answers_enc['place']);

        // The admin list shows the number masked.
        $this->signInAdmin(['super']);
        $this->get(route('admin.number_recovery.index'))->assertOk()->assertSee(\App\Support\Display::digits('•••••••0022'))->assertDontSee('01811000022');
        $this->get(route('admin.number_recovery.show', $request))->assertOk()->assertSee('মোকামতলা');

        $this->patch(route('admin.number_recovery.approve', $request), ['checks' => ['business_name', 'place', 'party_or_plot'], 'review_note' => 'তিনটি তথ্য মিলেছে, কর্মীকে ফোন করা হয়েছে'])
            ->assertSessionHas('success');
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame('+8801711000021', $karim->fresh()->mobile);

        // Back on the public page: a fresh code to the new number and a password.
        auth('admin')->logout();
        auth()->logout();
        $this->post(route('account_recovery.code'), ['for' => 'password', 'mobile' => '01811000022']);
        $this->post(route('account_recovery.password'), [
            'mobile' => '01811000022',
            'code' => $this->code('recovery_reset', '+8801811000022'),
            'password' => 'notun-pass-99',
            'password_confirmation' => 'notun-pass-99',
        ])->assertRedirect(route('login'));

        $karim->refresh();
        $this->assertSame('+8801811000022', $karim->mobile);
        $this->assertSame('active', $karim->status);
        $this->assertSame('completed', $request->fresh()->status);
        $this->assertTrue(auth()->attempt(['mobile' => '+8801811000022', 'password' => 'notun-pass-99']));
    }

    public function test_admin_cannot_decide_own_request_and_needs_permission(): void
    {
        $admin = $this->signInAdmin(['super']);
        $request = new AccountSecurityRequest;
        $request->setMobile('+8801811000044')->forceFill(['user_id' => $admin->id, 'request_type' => 'dormant_recovery', 'status' => 'pending'])->save();

        $this->patch(route('admin.number_recovery.approve', $request), ['review_note' => 'নিজের অনুরোধ অনুমোদন'])
            ->assertSessionHas('error', __('number_recovery.msg.own_request'));
        $this->assertSame('pending', $request->fresh()->status);

        // Support role has admin.user.view but not admin.user.update.
        $this->signInAdmin(['support']);
        $this->get(route('admin.number_recovery.index'))->assertForbidden();
    }
}
