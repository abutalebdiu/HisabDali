<?php

namespace App\Modules\NumberChange\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Support\Devices;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\NumberChange\Models\AccountSecurityRequest;
use App\Modules\NumberChange\Support\MobileChange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M01.06 Change mobile number (/account/mobile). Written by hand (not run
 * yet: needs routes/site.php to load module route files). AC-M01.06-01
 * (path A), AC-M01.06-03 (path B applied after 72 hours), cancel, number
 * in use (MSG-M01.06-03), wrong password, one waiting change per account.
 */
class MobileChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Otp::$sent = [];
    }

    private function codeFor(string $purpose, string $mobile): string
    {
        foreach (array_reverse(Otp::$sent) as $sent) {
            if ($sent['purpose'] === $purpose && $sent['mobile'] === $mobile) {
                return $sent['code'];
            }
        }

        $this->fail("No {$purpose} code for {$mobile}");
    }

    private function device(User $user, string $code): UserDevice
    {
        $device = new UserDevice(['platform' => 'android', 'model' => 'Phone '.$code]);
        $device->forceFill(['user_id' => $user->id, 'device_uuid' => (string) Str::uuid(), 'device_code' => $code, 'signed_in_at' => now()])->save();

        return $device;
    }

    public function test_path_a_changes_the_number_at_once(): void
    {
        $rahim = User::factory()->create(['mobile' => '+8801711000001', 'password' => 'notun-dhan-27']);
        $other = $this->device($rahim, 'M3XR');
        $here = $this->device($rahim, 'T9KD');
        $this->actingAs($rahim)->withSession([Devices::SESSION_KEY => $here->id]);

        $this->post(route('account.mobile.code'), ['target' => 'old'])->assertRedirect(route('account.mobile.edit'));
        $this->post(route('account.mobile.code'), ['target' => 'new', 'new_mobile' => '০১৭১১-০০০০০৩'])->assertRedirect(route('account.mobile.edit'));

        $this->post(route('account.mobile.store'), [
            'password' => 'notun-dhan-27',
            'old_number_available' => '1',
            'new_mobile' => '01711000003',
            'code_old' => $this->codeFor('change_mobile_old', '+8801711000001'),
            'code_new' => $this->codeFor('change_mobile_new', '+8801711000003'),
        ])->assertRedirect(route('account.mobile.edit'))->assertSessionHas('status', __('number_change.msg.changed'));

        $rahim->refresh();
        $this->assertSame('+8801711000003', $rahim->mobile);
        $this->assertSame('0003', $rahim->mobile_last4);
        $this->assertNotNull($other->fresh()->revoked_at);
        $this->assertSame('number_change', $other->fresh()->revoke_reason);
        $this->assertTrue($here->fresh()->isActive());
        $this->assertTrue(AuditLog::query()->where('event', 'core.account.mobile.changed')->exists());

        // Log in with the new number works, the old one does not.
        auth()->logout();
        $this->assertTrue(auth()->attempt(['mobile' => '+8801711000003', 'password' => 'notun-dhan-27']));
        auth()->logout();
        $this->assertFalse(auth()->attempt(['mobile' => '+8801711000001', 'password' => 'notun-dhan-27']));
    }

    public function test_wrong_password_and_number_in_use_are_refused(): void
    {
        $rahim = User::factory()->create(['mobile' => '+8801711000001', 'password' => 'notun-dhan-27']);
        User::factory()->create(['mobile' => '+8801711000004']);
        $this->actingAs($rahim);

        $this->post(route('account.mobile.store'), ['password' => 'wrong-pass', 'old_number_available' => '0', 'new_mobile' => '01711000003', 'code_new' => '123456'])
            ->assertSessionHasErrors(['password' => __('number_change.msg.wrong_password')]);

        $this->post(route('account.mobile.code'), ['target' => 'new', 'new_mobile' => '01711000004'])
            ->assertSessionHasErrors(['new_mobile' => __('number_change.msg.in_use')]);

        $this->post(route('account.mobile.store'), ['password' => 'notun-dhan-27', 'old_number_available' => '0', 'new_mobile' => '01711000004', 'code_new' => '123456'])
            ->assertSessionHasErrors(['new_mobile' => __('number_change.msg.in_use')]);

        $this->assertSame('+8801711000001', $rahim->fresh()->mobile);
    }

    public function test_path_b_waits_72_hours_then_applies(): void
    {
        Carbon::setTestNow('2026-12-09 04:00:00'); // 10:00 in Dhaka
        $rahim = User::factory()->create(['mobile' => '+8801711000001', 'password' => 'notun-dhan-27']);
        $this->actingAs($rahim);

        $this->post(route('account.mobile.code'), ['target' => 'new', 'new_mobile' => '01711000003']);
        $this->post(route('account.mobile.store'), [
            'password' => 'notun-dhan-27',
            'old_number_available' => '0',
            'new_mobile' => '01711000003',
            'code_new' => $this->codeFor('change_mobile_new', '+8801711000003'),
        ])->assertRedirect(route('account.mobile.edit'))->assertSessionHas('status');

        $request = AccountSecurityRequest::query()->sole();
        $this->assertSame('pending', $request->status);
        $this->assertSame('2026-12-12 10:00', $request->effective_at->timezone('Asia/Dhaka')->format('Y-m-d H:i'));
        $this->assertSame('+8801711000001', $rahim->fresh()->mobile);

        // Submitted again: the open one is returned (FR-M01.06-04).
        $this->assertSame($request->id, MobileChange::hold($rahim, '+8801711000003')->id);

        Carbon::setTestNow('2026-12-12 03:59:00');
        $this->assertSame(0, MobileChange::applyDue());

        Carbon::setTestNow('2026-12-12 04:00:00');
        $this->assertSame(1, MobileChange::applyDue());
        $this->assertSame('+8801711000003', $rahim->fresh()->mobile);
        $this->assertSame('completed', $request->fresh()->status);
        Carbon::setTestNow();
    }

    public function test_cancel_on_hour_70(): void
    {
        Carbon::setTestNow('2026-12-09 04:00:00');
        $rahim = User::factory()->create(['mobile' => '+8801711000001']);
        $request = MobileChange::hold($rahim, '+8801711000003');

        Carbon::setTestNow('2026-12-12 02:00:00');
        $this->actingAs($rahim)->delete(route('account.mobile.cancel', $request))
            ->assertRedirect(route('account.mobile.edit'))
            ->assertSessionHas('status', __('number_change.msg.cancelled'));

        Carbon::setTestNow('2026-12-12 05:00:00');
        $this->assertSame(0, MobileChange::applyDue());
        $this->assertSame('cancelled', $request->fresh()->status);
        $this->assertSame('+8801711000001', $rahim->fresh()->mobile);
        $this->assertTrue(AuditLog::query()->where('event', 'core.account.mobile.change_cancelled')->exists());
        Carbon::setTestNow();
    }

    public function test_another_persons_request_cannot_be_cancelled(): void
    {
        $request = MobileChange::hold(User::factory()->create(), '+8801711000003');

        $this->actingAs(User::factory()->create())->delete(route('account.mobile.cancel', $request))->assertNotFound();
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_first_completion_wins_when_two_claim_one_number(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $first = MobileChange::hold($a, '+8801711000009');
        $second = MobileChange::hold($b, '+8801711000009');

        // One open request per number: the second is refused (MSG-M01.06-08).
        $this->assertInstanceOf(AccountSecurityRequest::class, $first);
        $this->assertSame(__('number_change.msg.open_exists'), $second);
    }
}
