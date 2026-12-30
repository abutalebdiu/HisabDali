<?php

namespace App\Modules\Staff\Tests;

use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Otp;
use App\Support\Access\StaffAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** BN-08: adding staff with or without SMS (number check, temporary password, auto-join). */
class StaffAddFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->owner = $this->signInOwner();
    }

    private function role(string $key): Role
    {
        return Role::withoutGlobalScope('business')->where('business_id', $this->owner['business']->getKey())->where('key', $key)->firstOrFail();
    }

    private function member(string $mobile): Membership
    {
        return Membership::withoutGlobalScope('business')->where('business_id', $this->owner['business']->getKey())->where('mobile', $mobile)->firstOrFail();
    }

    private function add(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.staff.store'), array_replace([
            'name' => 'করিম মিয়া', 'mobile' => '01811000002', 'role_id' => $this->role('data_entry')->getKey(),
        ], $changes));
    }

    public function test_the_number_check_tells_only_whether_an_account_exists(): void
    {
        User::factory()->create(['mobile' => '+8801811000002', 'name' => 'গোপন নাম']);

        $this->withSession(['locale' => 'bn'])->get(route('panel.staff.create', ['mobile' => '০১৮১১০০০০০২']))
            ->assertOk()->assertViewHas('lookup', StaffAccounts::ACCOUNT)->assertDontSee('গোপন নাম')->assertDontSee('temp_password');

        $this->get(route('panel.staff.create', ['mobile' => '01811000003']))->assertViewHas('lookup', StaffAccounts::NONE)->assertSee('temp_password');
        $this->get(route('panel.staff.create', ['mobile' => '12345']))->assertViewHas('lookup', StaffAccounts::INVALID);
    }

    public function test_an_existing_account_only_gets_an_invite_and_its_password_never_changes(): void
    {
        $person = User::factory()->create(['mobile' => '+8801811000002', 'password' => 'their-own-pass']);

        $this->add(['access' => 'password', 'temp_password' => 'owner-pick-1', 'temp_password_confirmation' => 'owner-pick-1'])->assertSessionHasNoErrors();

        $member = $this->member('+8801811000002');
        $this->assertSame(Membership::INVITED, $member->status);
        $this->assertSame($person->getKey(), $member->user_id);
        $this->assertTrue(Hash::check('their-own-pass', $person->fresh()->password));
        $this->assertFalse($person->fresh()->must_change_password);
    }

    public function test_a_temporary_password_adds_the_person_who_must_change_it_first(): void
    {
        $this->add(['access' => 'password', 'temp_password' => 'temp-pass-1', 'temp_password_confirmation' => 'temp-pass-1'])->assertSessionHasNoErrors();

        $member = $this->member('+8801811000002');
        $staff = User::query()->where('mobile', '+8801811000002')->firstOrFail();
        $this->assertSame(Membership::ACTIVE, $member->status);
        $this->assertSame($staff->getKey(), $member->user_id);
        $this->assertTrue($staff->must_change_password);
        $this->assertSame($this->owner['user']->getKey(), $staff->added_by);
        $this->assertNull(session()->getOldInput('temp_password'));

        // First log in: nothing opens until the password is changed.
        auth()->logout();
        $this->post(route('login.store'), ['mobile' => '01811000002', 'password' => 'temp-pass-1'])->assertRedirect(route('password.change'));
        $this->get(route('panel.home'))->assertRedirect(route('password.change'));
        $this->post(route('password.change.store'), ['password' => 'temp-pass-1', 'password_confirmation' => 'temp-pass-1'])->assertSessionHasErrors('password');
        $this->post(route('password.change.store'), ['password' => 'my-own-pass', 'password_confirmation' => 'my-own-pass'])->assertRedirect(route('panel.home'));
        $this->assertFalse($staff->fresh()->must_change_password);
    }

    public function test_the_temporary_password_needs_eight_characters_and_a_match(): void
    {
        $this->add(['access' => 'password', 'temp_password' => 'short', 'temp_password_confirmation' => 'short'])->assertSessionHasErrors('temp_password');
        $this->add(['access' => 'password', 'temp_password' => 'temp-pass-1', 'temp_password_confirmation' => 'other-pass'])->assertSessionHasErrors('temp_password');
    }

    public function test_an_invite_without_password_is_tied_to_the_account_when_the_number_signs_up(): void
    {
        $this->add(['access' => 'invite'])->assertSessionHasNoErrors();
        $this->assertNull($this->member('+8801811000002')->user_id);

        $person = User::factory()->create(['mobile' => '+8801811000002', 'mobile_verified_at' => null]);
        $this->assertSame(0, StaffAccounts::linkInvites($person));
        $this->assertSame(Membership::INVITED, $this->member('+8801811000002')->status);
        $this->assertSame($person->getKey(), $this->member('+8801811000002')->user_id);

        // With a verified number the person joins on their own.
        $person->forceFill(['mobile_verified_at' => now()])->save();
        $this->assertSame(1, StaffAccounts::linkInvites($person));
        $this->assertSame(Membership::ACTIVE, $this->member('+8801811000002')->status);
    }

    public function test_an_account_made_by_a_shop_is_not_taken_over_without_a_verified_number(): void
    {
        $this->add(['access' => 'password', 'temp_password' => 'temp-pass-1', 'temp_password_confirmation' => 'temp-pass-1']);
        auth()->logout();

        $form = fn (string $code) => [
            'mobile' => '01811000002', 'otp' => $code, 'name' => 'করিম মিয়া', 'district' => 'dhaka', 'upazila' => 'সাভার',
            'password' => 'new-pass-12', 'password_confirmation' => 'new-pass-12', 'consent' => '1', 'is_minor' => '0',
        ];
        $old = fn () => Hash::check('temp-pass-1', User::query()->where('mobile', '+8801811000002')->value('password'));
        $this->post(route('register.store'), $form('123456'))->assertSessionHasErrors('otp');
        $this->assertTrue($old());

        // Batch 19: with the code that went to the number the person takes the account over.
        Otp::$sent = [];
        $this->post(route('register.code'), ['mobile' => '01811000002'])->assertSessionHasNoErrors();
        $this->post(route('register.store'), $form(Otp::$sent[0]['code']))->assertSessionHasNoErrors()->assertRedirect(route('register.setup'));
        $this->assertFalse($old());
        $person = User::query()->where('mobile', '+8801811000002')->sole();
        $this->assertSame([false, true], [$person->must_change_password, $person->mobile_verified_at !== null]);
        $this->assertAuthenticatedAs($person);
    }
}
