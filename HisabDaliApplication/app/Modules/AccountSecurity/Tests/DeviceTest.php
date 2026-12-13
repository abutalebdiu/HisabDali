<?php

namespace App\Modules\AccountSecurity\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Support\Devices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M01.05 "আমার ডিভাইস" (/account/devices). Written by hand (not run yet:
 * needs routes/site.php to load module route files). Covers AC-M01.05-01
 * (sign out "M3XR" from "T9KD"), FR-M01.05-01 (only own devices),
 * FR-M01.05-02 (not the current one), "sign out everywhere else", the IP
 * area and the audit events.
 */
class DeviceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function device(User $user, string $code, array $attributes = []): UserDevice
    {
        $device = new UserDevice(array_replace(['platform' => 'android', 'model' => 'Samsung A15'], $attributes));
        $device->forceFill([
            'user_id' => $user->getKey(),
            'device_uuid' => (string) Str::uuid(),
            'device_code' => $code,
            'signed_in_at' => now()->subDay(),
            'last_seen_at' => now()->subHour(),
        ])->save();

        return $device;
    }

    public function test_list_shows_own_devices_and_marks_this_one(): void
    {
        $rahim = User::factory()->create(['name' => 'রহিম উদ্দিন']);
        $old = $this->device($rahim, 'M3XR', ['model' => 'Walton Primo']);
        $new = $this->device($rahim, 'T9KD', ['model' => 'Samsung A15']);
        $this->device(User::factory()->create(), 'K7Q2', ['model' => 'Someone else phone']);

        $this->actingAs($rahim)->withSession([Devices::SESSION_KEY => $new->id])
            ->get(route('account.devices.index'))
            ->assertOk()
            ->assertSee('M3XR')
            ->assertSee('T9KD')
            ->assertSee('এই ফোন')
            ->assertDontSee('K7Q2')
            ->assertDontSee('Someone else phone');

        $this->assertTrue($old->fresh()->isActive());
    }

    public function test_sign_out_another_device(): void
    {
        $rahim = User::factory()->create();
        $old = $this->device($rahim, 'M3XR');
        $new = $this->device($rahim, 'T9KD');

        $this->actingAs($rahim)->withSession([Devices::SESSION_KEY => $new->id])
            ->post(route('account.devices.sign_out', $old))
            ->assertRedirect(route('account.devices.index'))
            ->assertSessionHas('status');

        $old->refresh();
        $this->assertNotNull($old->revoked_at);
        $this->assertSame('user', $old->revoke_reason);
        $this->assertTrue($new->fresh()->isActive());
        $this->assertTrue(AuditLog::query()->where('event', 'core.account.device.revoked')->where('subject_id', $old->id)->exists());
    }

    public function test_current_device_cannot_be_signed_out_here(): void
    {
        $rahim = User::factory()->create();
        $current = $this->device($rahim, 'T9KD');

        $this->actingAs($rahim)->withSession([Devices::SESSION_KEY => $current->id])
            ->from(route('account.devices.index'))
            ->post(route('account.devices.sign_out', $current))
            ->assertSessionHas('error', __('devices.msg.current'));

        $this->assertTrue($current->fresh()->isActive());
    }

    public function test_another_persons_device_is_not_found(): void
    {
        $rahim = User::factory()->create();
        $other = $this->device(User::factory()->create(), 'K7Q2');

        $this->actingAs($rahim)->post(route('account.devices.sign_out', $other))->assertNotFound();
        $this->assertTrue($other->fresh()->isActive());
    }

    public function test_sign_out_everywhere_else(): void
    {
        $rahim = User::factory()->create();
        $a = $this->device($rahim, 'AAAA');
        $b = $this->device($rahim, 'BBBB');
        $current = $this->device($rahim, 'T9KD');

        $this->actingAs($rahim)->withSession([Devices::SESSION_KEY => $current->id])
            ->post(route('account.devices.sign_out_others'))
            ->assertRedirect(route('account.devices.index'))
            ->assertSessionHas('status');

        $this->assertSame('others', $a->fresh()->revoke_reason);
        $this->assertSame('others', $b->fresh()->revoke_reason);
        $this->assertTrue($current->fresh()->isActive());
    }

    public function test_a_session_without_a_device_gets_one(): void
    {
        $rahim = User::factory()->create();

        $this->actingAs($rahim)->get(route('account.devices.index'))->assertOk()->assertSee('এই ফোন');

        $this->assertSame(1, UserDevice::query()->where('user_id', $rahim->id)->count());
    }

    public function test_ip_area_keeps_only_the_first_part(): void
    {
        $this->assertSame('103.112.x.x', Devices::ipArea('103.112.54.9'));
        $this->assertSame('2001:db8:85a3:…', Devices::ipArea('2001:db8:85a3::8a2e:370:7334'));
        $this->assertNull(Devices::ipArea(null));
    }

    public function test_signed_out_person_goes_to_login(): void
    {
        $this->get(route('account.devices.index'))->assertRedirect(route('login'));
    }
}
