<?php

namespace App\Modules\AccountSecurity\Tests;

use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\User;
use App\Modules\AccountSecurity\Models\DeviceBusinessWipe;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Support\DeviceProtection;
use App\Modules\AccountSecurity\Support\Devices;
use App\Modules\AccountSecurity\Support\MembershipWatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M25.06 Device protection, lock and wipe (server side). Written by hand
 * (batch 8, not run yet). Covers: the device check answers (allowed, locked,
 * wipe_now all / business) with the policy; a signed-out phone found without
 * a sign-in; registering a new phone; wipe-done and AC-M25.06-04's audit with
 * the count not accepted; the owner cutting a staff phone off and lifting it;
 * a member removal queuing the wipe (MembershipWatcher); the integrity
 * warning; the lost-phone message; admin lock and wipe with a reason.
 */
class DeviceProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function phone(User $user, string $code, array $attributes = []): UserDevice
    {
        $device = new UserDevice(['platform' => 'android', 'model' => 'Samsung A05']);
        $device->forceFill(array_replace([
            'user_id' => $user->getKey(),
            'device_uuid' => (string) Str::uuid(),
            'device_code' => $code,
            'signed_in_at' => now()->subDays(3),
            'last_seen_at' => now()->subHour(),
            'last_push_at' => now()->subHour(),
        ], $attributes))->save();

        return $device;
    }

    public function test_a_signed_in_phone_is_allowed_and_gets_the_policy(): void
    {
        ['user' => $rahim] = $this->signInOwner();
        $phone = $this->phone($rahim, 'K7Q2');

        $this->getJson(route('me.devices.check'), [DeviceProtection::DEVICE_HEADER => $phone->device_uuid, 'X-App-Build' => '৩০'])
            ->assertOk()
            ->assertJsonPath('status', 'allowed')
            ->assertJsonPath('code', null)
            ->assertJsonPath('device.device_code', 'K7Q2')
            ->assertJsonPath('policy.lock_after_minutes_default', 5)
            ->assertJsonPath('policy.max_accounts_per_phone', 2)
            ->assertJsonPath('policy.biometric_class', 'strong');

        $phone->refresh();
        $this->assertSame(30, $phone->app_build);
        $this->assertNotNull($phone->last_check_at);
    }

    public function test_an_unknown_phone_of_a_signed_in_person_is_registered(): void
    {
        ['user' => $rahim] = $this->signInOwner();
        $uuid = (string) Str::uuid();

        $this->getJson(route('me.devices.check', ['model' => 'Walton Primo']), [DeviceProtection::DEVICE_HEADER => $uuid])
            ->assertOk()->assertJsonPath('status', 'allowed');

        $this->assertTrue(UserDevice::query()->where('user_id', $rahim->id)->where('device_uuid', $uuid)->where('platform', 'android')->where('model', 'Walton Primo')->exists());
    }

    public function test_a_locked_phone_is_told_to_lock_and_the_lock_can_be_lifted(): void
    {
        ['user' => $rahim] = $this->signInOwner();
        $phone = $this->phone($rahim, 'M3XR');

        $this->post(route('account.device_protection.lock', $phone), ['reason' => 'ফোন হারিয়ে গেছে'])
            ->assertRedirect(route('account.device_protection.index'));

        $this->getJson(route('me.devices.check'), [DeviceProtection::DEVICE_HEADER => $phone->device_uuid])
            ->assertOk()->assertJsonPath('status', 'locked')->assertJsonPath('code', 'DEVICE_LOCKED')
            ->assertJsonPath('lock.reason', 'ফোন হারিয়ে গেছে');

        $this->assertTrue(AuditLog::query()->where('event', 'core.sync.device.lock_requested')->where('subject_id', $phone->id)->exists());

        $this->post(route('account.device_protection.unlock', $phone))->assertRedirect(route('account.device_protection.index'));
        $this->assertFalse($phone->fresh()->isLocked());
    }

    public function test_a_wiped_phone_gets_device_revoked_without_a_sign_in_and_reports_done(): void
    {
        ['user' => $rahim] = $this->signInOwner();
        $phone = $this->phone($rahim, 'T9KD');

        $this->post(route('account.device_protection.wipe', $phone), ['understood' => '1'])
            ->assertRedirect(route('account.device_protection.index'));

        $phone->refresh();
        $this->assertNotNull($phone->revoked_at);
        $this->assertSame('user', $phone->revoke_reason);
        $this->assertNotNull($phone->wipe_requested_at);

        // The phone has no session any more: it names itself with its user id and install id.
        auth()->logout();
        $headers = [DeviceProtection::DEVICE_HEADER => $phone->device_uuid, 'X-User-Id' => $rahim->id];

        $this->getJson(route('me.devices.check'), $headers)
            ->assertOk()->assertJsonPath('status', 'wipe_now')->assertJsonPath('code', 'DEVICE_REVOKED')->assertJsonPath('wipe.scope', 'all');
        $this->assertNotNull($phone->fresh()->revoked_seen_at);

        $this->postJson(route('me.devices.wipe_done'), ['scope' => 'all', 'unsent_rejected' => 3], $headers)->assertNoContent();
        $this->assertNotNull($phone->fresh()->wiped_at);
        $this->assertTrue(AuditLog::query()->where('event', 'core.sync.device.wiped')->where('subject_id', $phone->id)->exists());
    }

    public function test_a_wipe_needs_the_tick_and_never_the_current_device(): void
    {
        ['user' => $rahim] = $this->signInOwner();
        $phone = $this->phone($rahim, 'H4PZ');

        $this->post(route('account.device_protection.wipe', $phone))->assertSessionHasErrors('understood');
        $this->assertNull($phone->fresh()->revoked_at);

        $browser = $this->phone($rahim, 'B2WS', ['platform' => 'web']);
        $this->withSession([Devices::SESSION_KEY => $browser->id])
            ->post(route('account.device_protection.wipe', $browser), ['understood' => '1'])
            ->assertSessionHas('error');
        $this->assertNull($browser->fresh()->revoked_at);
    }

    public function test_an_unknown_phone_without_a_sign_in_is_refused(): void
    {
        $this->getJson(route('me.devices.check'), [DeviceProtection::DEVICE_HEADER => (string) Str::uuid(), 'X-User-Id' => (string) Str::uuid()])
            ->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_owner_cuts_a_staff_phone_off_and_the_phone_wipes_the_business(): void
    {
        ['user' => $owner, 'business' => $business] = $this->signInOwner();
        $selim = $this->signInStaff($business, 'manager');
        $phone = $this->phone($selim, 'S3XM');

        // Back to the owner.
        $this->actingAs($owner)->withSession([\App\Support\Access\CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();

        $this->get(route('panel.staff_devices.index'))->assertOk()->assertSee('S3XM');

        $this->post(route('panel.staff_devices.block', $phone), ['reason' => 'ফোন হারিয়ে গেছে'])
            ->assertRedirect(route('panel.staff_devices.index'));

        $this->assertTrue(DeviceProtection::isBlocked($business, $phone));
        $this->assertSame([(string) $business->id], $phone->fresh()->wipeBusinessIds());

        // The phone (Selim signed in) checks in: wipe this business, pushing first.
        $this->actingAs($selim);
        $this->freshAccess();
        $this->getJson(route('me.devices.check'), [DeviceProtection::DEVICE_HEADER => $phone->device_uuid])
            ->assertOk()->assertJsonPath('status', 'wipe_now')->assertJsonPath('wipe.scope', 'business')
            ->assertJsonPath('wipe.business_ids.0', (string) $business->id)->assertJsonPath('wipe.push_first', true)
            ->assertJsonPath('blocked_business_ids.0', (string) $business->id);

        $this->postJson(route('me.devices.wipe_done'), ['business_ids' => [(string) $business->id], 'unsent_rejected' => 2], [DeviceProtection::DEVICE_HEADER => $phone->device_uuid])
            ->assertNoContent();

        $this->assertSame([], $phone->fresh()->wipeBusinessIds());
        $order = DeviceBusinessWipe::withoutGlobalScopes()->where('device_id', $phone->id)->first();
        $this->assertSame('done', $order->status);
        $this->assertSame(2, $order->unsent_rejected);
        $this->assertTrue(DeviceProtection::isBlocked($business, $phone), 'an owner order still blocks after the wipe');
        $this->assertTrue(AuditLog::query()->where('event', 'core.sync.device.wiped')->where('business_id', $business->id)->exists());

        // The owner lifts it: the phone may use the business again.
        $this->actingAs($owner)->withSession([\App\Support\Access\CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();
        $this->post(route('panel.staff_devices.lift', $order))->assertRedirect(route('panel.staff_devices.index'));
        $this->assertFalse(DeviceProtection::isBlocked($business, $phone));
    }

    public function test_a_manager_cannot_cut_a_phone_off(): void
    {
        ['business' => $business] = $this->signInOwner();
        $other = User::factory()->create();
        $phone = $this->phone($other, 'Q8RT');
        $this->signInStaff($business, 'manager');

        $this->post(route('panel.staff_devices.block', $phone))->assertForbidden();
        $this->assertFalse(DeviceProtection::isBlocked($business, $phone));
    }

    public function test_removing_a_member_queues_a_wipe_of_that_business(): void
    {
        MembershipWatcher::register();

        ['business' => $business] = $this->signInOwner();
        $selim = $this->signInStaff($business, 'manager');
        $phone = $this->phone($selim, 'R6WV');

        $membership = Membership::withoutGlobalScopes()->where('business_id', $business->id)->where('user_id', $selim->id)->first();
        $membership->forceFill(['status' => Membership::REMOVED, 'removed_at' => now()])->save();

        $this->assertSame([(string) $business->id], $phone->fresh()->wipeBusinessIds());
        $this->assertTrue(DeviceBusinessWipe::withoutGlobalScopes()->where('device_id', $phone->id)->where('reason', 'member_removed')->where('status', 'pending')->exists());
        $this->assertFalse(DeviceProtection::isBlocked($business, $phone), 'a removal order does not block: the membership does');

        // Active again before the phone wiped: the order is lifted.
        $membership->forceFill(['status' => Membership::ACTIVE, 'removed_at' => null])->save();
        $this->assertSame([], $phone->fresh()->wipeBusinessIds());
    }

    public function test_integrity_warning_is_stored_and_audited_but_never_blocks(): void
    {
        ['user' => $rahim] = $this->signInOwner();
        $phone = $this->phone($rahim, 'V5NP');

        $this->postJson(route('me.devices.integrity'), ['verdict' => 'rooted'], [DeviceProtection::DEVICE_HEADER => $phone->device_uuid])
            ->assertOk()->assertJsonPath('verdict', 'rooted')->assertJsonPath('blocks', false)
            ->assertJsonPath('warning', __('device_protection.msg.integrity_warning'));

        $this->assertTrue(AuditLog::query()->where('event', 'core.sync.device.integrity_warning')->where('subject_id', $phone->id)->exists());
        $this->getJson(route('me.devices.check'), [DeviceProtection::DEVICE_HEADER => $phone->device_uuid])->assertJsonPath('status', 'allowed');
    }

    public function test_a_quiet_phone_shows_the_lost_phone_message(): void
    {
        ['user' => $rahim] = $this->signInOwner();
        $this->phone($rahim, 'Q0ST', ['last_push_at' => now()->subDays(2), 'last_seen_at' => now()->subDays(2)]);

        $this->get(route('account.device_protection.index'))->assertOk()->assertSee('Q0ST')->assertSee('এই ফোন শেষ পাঠিয়েছে');
    }

    public function test_admin_locks_and_wipes_a_phone_with_a_reason(): void
    {
        $rahim = User::factory()->create();
        $phone = $this->phone($rahim, 'A1DM');
        $this->signInAdmin();

        $this->get(route('admin.devices.index', ['q' => 'a1dm']))->assertOk()->assertSee('A1DM');

        $this->post(route('admin.devices.lock', $phone), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('admin.devices.lock', $phone), ['reason' => 'ব্যবহারকারী ফোনে জানিয়েছেন ফোন চুরি হয়েছে'])->assertSessionHas('success');
        $this->assertTrue($phone->fresh()->isLocked());

        $this->post(route('admin.devices.wipe', $phone), ['reason' => 'ব্যবহারকারী ফোনে জানিয়েছেন ফোন চুরি হয়েছে', 'understood' => '1'])->assertSessionHas('success');
        $phone->refresh();
        $this->assertSame('admin', $phone->revoke_reason);
        $this->assertSame('admin', $phone->wipe_requested_by_type);
        $this->assertFalse($phone->isLocked());
    }
}
