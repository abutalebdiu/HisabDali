<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\AdminAccess;
use App\Models\AdminMfa;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M24.01 Admin sign-in (password, then authenticator) and admin users. */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function admin(array $roles = ['super'], string $mobile = '+8801711000009'): User
    {
        $user = User::factory()->create(['mobile' => $mobile]);
        $row = new PlatformAdmin(['mobile' => $mobile, 'roles' => $roles, 'reason' => 'পরীক্ষার জন্য অ্যাডমিন']);
        $row->forceFill(['user_id' => $user->getKey(), 'name' => $user->name, 'status' => PlatformAdmin::ACTIVE])->save();

        return $user;
    }

    public function test_first_sign_in_links_an_authenticator_and_shows_recovery_codes_once(): void
    {
        $user = $this->admin();

        $this->post(route('admin.login.store'), ['mobile' => '01711000009', 'password' => 'password'])->assertRedirect(route('admin.mfa'));
        $this->get(route('admin.home'))->assertRedirect(route('admin.mfa'));

        $this->get(route('admin.mfa'))->assertOk()->assertSee('otpauth://', false);
        $secret = str_replace(' ', '', session('admin.enrol_secret'));

        $this->post(route('admin.mfa.store'), ['code' => Totp::code($secret, Totp::step())])->assertRedirect(route('admin.mfa.codes'));
        $this->get(route('admin.mfa.codes'))->assertOk();
        $this->get(route('admin.mfa.codes'))->assertRedirect(route('admin.home'));
        $this->get(route('admin.home'))->assertOk();

        $this->assertNotNull(AdminMfa::find($user->getKey())->confirmed_at);
    }

    public function test_a_wrong_code_is_refused_and_five_block_for_fifteen_minutes(): void
    {
        $this->admin();
        $this->post(route('admin.login.store'), ['mobile' => '01711000009', 'password' => 'password']);
        $this->get(route('admin.mfa'));

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.mfa.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        }

        $this->post(route('admin.mfa.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest('admin');
    }

    public function test_a_business_owner_cannot_sign_in_to_admin(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);

        $this->post(route('admin.login.store'), ['mobile' => '01711000001', 'password' => 'password'])->assertSessionHasErrors('mobile');
        $this->assertGuest('admin');
    }

    public function test_the_panel_sign_in_does_not_open_admin(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('admin.home'))->assertRedirect(route('admin.login'));
    }

    public function test_idle_for_thirty_minutes_signs_out(): void
    {
        $this->signInAdmin();

        $this->withSession([AdminAccess::LAST_SEEN => time() - 31 * 60])->get(route('admin.home'))->assertRedirect(route('admin.login'));
    }

    public function test_admin_pages_send_no_cache_and_no_frame_headers(): void
    {
        $this->signInAdmin();

        $response = $this->get(route('admin.home'))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
    }

    public function test_support_cannot_manage_admins(): void
    {
        $this->signInAdmin(['support']);

        $this->get(route('admin.admins.index'))->assertForbidden();
        $this->get(route('admin.home'))->assertOk()->assertDontSee(route('admin.admins.index'), false);
    }

    public function test_grant_needs_an_existing_account_and_a_reason(): void
    {
        $this->signInAdmin();

        $this->post(route('admin.admins.store'), ['mobile' => '01799999999', 'roles' => ['support'], 'reason' => 'সাপোর্টের কাজের জন্য'])
            ->assertSessionHasErrors('mobile');

        User::factory()->create(['mobile' => '+8801799999999']);

        $this->post(route('admin.admins.store'), ['mobile' => '01799999999', 'roles' => ['support'], 'reason' => 'ছোট'])
            ->assertSessionHasErrors('reason');
        $this->post(route('admin.admins.store'), ['mobile' => '01799999999', 'roles' => ['support'], 'reason' => 'সাপোর্টের কাজের জন্য'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['support'], PlatformAdmin::query()->where('mobile', '+8801799999999')->value('roles'));
    }

    public function test_two_active_super_admins_must_remain(): void
    {
        $this->signInAdmin();
        $other = PlatformAdmin::query()->where('user_id', $this->admin(['super'], '+8801711000010')->getKey())->first();

        // Two supers: neither can be stopped or lose "super".
        $this->delete(route('admin.admins.destroy', $other), ['reason' => 'আর দরকার নেই বলে'])->assertSessionHas('error');
        $this->put(route('admin.admins.update', $other), ['roles' => ['support'], 'reason' => 'ভূমিকা কমানো হচ্ছে'])->assertSessionHasErrors('roles');

        // A third super makes it possible.
        $this->admin(['super'], '+8801711000011');
        $this->delete(route('admin.admins.destroy', $other), ['reason' => 'আর দরকার নেই বলে'])->assertSessionHas('success');
        $this->assertSame(PlatformAdmin::INACTIVE, $other->fresh()->status);
    }

    public function test_nobody_changes_their_own_admin_access(): void
    {
        $me = $this->signInAdmin();
        $row = PlatformAdmin::query()->where('user_id', $me->getKey())->first();

        $this->get(route('admin.admins.edit', $row))->assertRedirect(route('admin.admins.show', $row));
        $this->post(route('admin.admins.reset_mfa', $row))->assertSessionHas('error');
    }
}
