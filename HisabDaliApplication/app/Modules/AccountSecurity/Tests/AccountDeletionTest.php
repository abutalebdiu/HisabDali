<?php

namespace App\Modules\AccountSecurity\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AccountSecurity\Support\Otp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M01.05 Delete account (/account/delete). Written by hand (not run yet:
 * needs routes/site.php to load module route files). Covers the code step,
 * AC-M01.05-03 (wrong confirm text), BR-M01.05-01 (30 days), BR-M01.05-03
 * (one open request), cancel, the public page, and AC-M01.05-02 /
 * AC-M26.04-06 (the erase-and-keep list after the nightly job).
 */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Otp::$sent = [];
    }

    private function lastCode(): string
    {
        return (string) end(Otp::$sent)['code'];
    }

    public function test_request_needs_the_code_and_the_confirm_text(): void
    {
        Carbon::setTestNow('2026-12-09 04:00:00'); // 10:00 in Dhaka
        $rahim = User::factory()->create(['mobile' => '+8801711000001']);
        $this->actingAs($rahim);

        $this->post(route('account.deletion.code'))->assertRedirect(route('account.deletion.show'));
        $this->assertSame('delete_account', end(Otp::$sent)['purpose']);

        // AC-M01.05-03: "ok" is not the confirm text; no request.
        $this->post(route('account.deletion.store'), ['code' => $this->lastCode(), 'confirm_text' => 'ok'])
            ->assertSessionHasErrors(['confirm_text' => __('account_deletion.msg.confirm_text')]);
        $this->assertFalse(DeletionRequest::query()->exists());

        // Extra spaces are trimmed; Bangla digits in the code are fine.
        $code = strtr($this->lastCode(), ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
        $this->post(route('account.deletion.store'), ['code' => $code, 'reason' => 'privacy', 'confirm_text' => '  মুছে ফেলুন '])
            ->assertRedirect(route('account.deletion.show'))
            ->assertSessionHas('status');

        $request = DeletionRequest::query()->sole();
        $this->assertSame('requested', $request->status);
        $this->assertSame('privacy', $request->reason);
        $this->assertSame('web', $request->channel);
        // BR-M01.05-01: 9 Dec 2026 10:00 → 8 Jan 2027 10:00.
        $this->assertSame('2027-01-08 10:00', $request->effective_at->timezone('Asia/Dhaka')->format('Y-m-d H:i'));
        $this->assertTrue(AuditLog::query()->where('event', 'core.account.deletion.requested')->exists());

        // The person stays signed in and sees the date with "বাতিল করুন".
        $this->get(route('account.deletion.show'))->assertOk()->assertSee(__('account_deletion.cancel'));
        Carbon::setTestNow();
    }

    public function test_wrong_code_is_refused(): void
    {
        $rahim = User::factory()->create();
        $this->actingAs($rahim)->post(route('account.deletion.code'));

        $this->post(route('account.deletion.store'), ['code' => '000000' === $this->lastCode() ? '111111' : '000000', 'confirm_text' => 'delete'])
            ->assertSessionHasErrors('code');
        $this->assertFalse(DeletionRequest::query()->exists());
    }

    public function test_one_open_request_and_cancel(): void
    {
        $rahim = User::factory()->create();
        $first = AccountDeletion::request($rahim, 'web', null);
        $again = AccountDeletion::request($rahim, 'web', 'other');

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, DeletionRequest::query()->count());

        $this->actingAs($rahim)->delete(route('account.deletion.cancel'))
            ->assertRedirect(route('account.deletion.show'))
            ->assertSessionHas('status', __('account_deletion.msg.cancelled'));

        $first->refresh();
        $this->assertSame('cancelled', $first->status);
        $this->assertNull($first->notice_mobile_enc);
        $this->assertTrue(AuditLog::query()->where('event', 'core.account.deletion.cancelled')->exists());
    }

    public function test_owner_sees_the_staff_warning(): void
    {
        ['user' => $owner, 'business' => $business] = $this->signInOwner();
        $this->signInStaff($business, 'manager');
        $this->actingAs($owner);

        $this->get(route('account.deletion.show'))
            ->assertOk()
            ->assertSee($business->name);
    }

    public function test_public_page_works_without_signing_in(): void
    {
        $rahim = User::factory()->create(['mobile' => '+8801711000001']);

        $this->get(route('account.deletion.show'))->assertOk()->assertSee(__('account_deletion.public_title'));
        $this->post(route('account.deletion.code'), ['mobile' => '০১৭১১০০০০০১'])->assertRedirect(route('account.deletion.show'));

        $this->post(route('account.deletion.store'), ['mobile' => '01711000001', 'code' => $this->lastCode(), 'reason' => 'other', 'confirm_text' => 'delete'])
            ->assertRedirect(route('account.deletion.show'));

        $this->assertSame($rahim->id, DeletionRequest::query()->sole()->user_id);
        // Only a signed-in session can cancel (FR-M01.05-04).
        $this->delete(route('account.deletion.cancel'))->assertRedirect(route('login'));
    }

    public function test_nightly_job_erases_and_keeps_the_right_things(): void
    {
        ['user' => $rahim, 'business' => $farm] = $this->signInOwner('farm');
        $rahim->forceFill(['mobile' => '+8801711000001', 'name' => 'রহিম উদ্দিন'])->save();
        $staff = $this->signInStaff($farm, 'manager');

        $other = Business::query()->where('owner_id', $staff->id)->first();
        $device = new UserDevice(['platform' => 'android', 'model' => 'Walton']);
        $device->forceFill(['user_id' => $rahim->id, 'device_uuid' => (string) Str::uuid(), 'device_code' => 'M3XR'])->save();

        Carbon::setTestNow('2026-12-09 04:00:00');
        $request = AccountDeletion::request($rahim, 'app', 'privacy');

        // Not yet: the job of 8 January 03:00 leaves it.
        Carbon::setTestNow('2027-01-07 21:00:00');
        $this->assertSame(0, AccountDeletion::runDue());

        // 9 January 2027 03:00 in Dhaka.
        Carbon::setTestNow('2027-01-08 21:00:00');
        $this->assertSame(1, AccountDeletion::runDue());

        $rahim->refresh();
        $this->assertSame('deleted', $rahim->status);
        $this->assertNull($rahim->mobile);
        $this->assertSame('0001', $rahim->mobile_last4);
        $this->assertSame('মুছে ফেলা ব্যবহারকারী', $rahim->name);
        $this->assertNull($rahim->district);
        $this->assertNotNull($rahim->deleted_at);
        $this->assertNotNull($rahim->anonymized_at);

        $this->assertSame('closed', $farm->fresh()->status);
        $this->assertNotNull($farm->fresh()->closed_at);
        $this->assertSame(0, Membership::query()->withoutGlobalScope('business')->where('business_id', $farm->id)->where('status', 'active')->count());
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame('completed', $request->fresh()->status);
        $this->assertNull($request->fresh()->notice_mobile_enc);
        $this->assertTrue(AuditLog::query()->where('event', 'core.security.account.anonymized')->exists());
        $this->assertTrue(AuditLog::query()->where('event', 'core.business.business.closed')->where('business_id', $farm->id)->exists());
        $this->assertNull($other);

        // FR-M01.05-06: the number is free for a new account.
        $new = User::factory()->create(['mobile' => '+8801711000001']);
        $this->assertNotSame($rahim->id, $new->id);
        Carbon::setTestNow();
    }
}
