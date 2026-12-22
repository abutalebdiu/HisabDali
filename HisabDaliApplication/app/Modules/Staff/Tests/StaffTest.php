<?php

namespace App\Modules\Staff\Tests;

use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M02.02 Staff: invite, list, change role, stop, invite again, resend, accept. */
class StaffTest extends TestCase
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

    private function invite(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.staff.store'), array_replace([
            'name' => 'করিম মিয়া', 'mobile' => '০১৮১১-০০০০০২', 'role_id' => $this->role('manager')->getKey(),
        ], $changes));
    }

    public function test_an_invite_is_saved_for_seven_days(): void
    {
        $this->invite()->assertSessionHasNoErrors();

        $member = $this->member('+8801811000002');
        $this->assertSame(Membership::INVITED, $member->status);
        $this->assertSame($this->owner['user']->getKey(), $member->invited_by);
        $this->assertTrue($member->invite_expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));

        $this->withSession(['locale' => 'bn'])->get(route('panel.staff.index'))->assertSee('করিম মিয়া')->assertSee('০১৮১১০০০০০২');
    }

    public function test_the_same_number_cannot_be_invited_twice_or_given_the_owner_role(): void
    {
        $this->invite()->assertSessionHasNoErrors();
        $this->invite()->assertSessionHasErrors('mobile');

        $this->invite(['mobile' => '01811000003', 'role_id' => $this->role('owner')->getKey()])->assertSessionHasErrors('role_id');
    }

    public function test_ten_invites_a_day_at_most(): void
    {
        // A name takes no digits, so each person has a real one.
        foreach (['করিম', 'রহিম', 'সেলিম', 'জাহিদ', 'হাসান', 'রুবেল', 'সুমন', 'মিলন', 'শফিক', 'নাসির'] as $i => $name) {
            $this->invite(['mobile' => '018110000'.($i + 10), 'name' => $name])->assertSessionHasNoErrors();
        }

        $this->invite(['mobile' => '01811000099'])->assertSessionHasErrors('mobile');
    }

    public function test_resend_three_times_then_stop(): void
    {
        $this->invite();
        $member = $this->member('+8801811000002');

        for ($i = 0; $i < 3; $i++) {
            $this->post(route('panel.staff.resend', $member))->assertSessionHas('success');
        }

        $this->post(route('panel.staff.resend', $member))->assertSessionHas('error');
        $this->assertSame(3, $member->fresh()->invite_resend_count);
    }

    public function test_cancelling_an_invite_removes_it(): void
    {
        $this->invite();
        $member = $this->member('+8801811000002');

        $this->delete(route('panel.staff.destroy', $member))->assertRedirect(route('panel.staff.index'));
        $this->assertNull(Membership::withoutGlobalScope('business')->find($member->getKey()));
    }

    public function test_the_invited_person_accepts_and_can_open_the_business(): void
    {
        $this->invite();
        $person = User::factory()->create(['mobile' => '+8801811000002']);
        $member = $this->member('+8801811000002');

        $this->freshAccess();
        $this->actingAs($person)->post(route('account.invites.accept', $member->getKey()))->assertSessionHasNoErrors();

        $member->refresh();
        $this->assertSame(Membership::ACTIVE, $member->status);
        $this->assertSame($person->getKey(), $member->user_id);

        $this->get(route('panel.home'))->assertOk()->assertSee($this->owner['business']->name);
    }

    public function test_an_unproved_number_cannot_accept(): void
    {
        $this->invite();
        $person = User::factory()->unverified()->create(['mobile' => '+8801811000002']);

        $this->freshAccess();
        $this->actingAs($person)->post(route('account.invites.accept', $this->member('+8801811000002')->getKey()));

        $this->assertSame(Membership::INVITED, $this->member('+8801811000002')->status);
    }

    public function test_stopping_keeps_the_row_and_closes_the_business_for_them(): void
    {
        $staff = $this->signInStaff($this->owner['business'], 'data_entry');
        $this->actingAs($this->owner['user'])->withSession([CurrentBusiness::SESSION_KEY => $this->owner['business']->getKey()]);
        $this->freshAccess();
        $member = $this->member($staff->mobile);

        $this->delete(route('panel.staff.destroy', $member), ['reason' => 'কাজ ছেড়ে দিয়েছেন'])->assertSessionHas('success');
        $this->assertSame(Membership::REMOVED, $member->fresh()->status);

        $this->freshAccess();
        $this->actingAs($staff)->get(route('panel.home'))->assertRedirect(route('register.setup'));

        // Invite again: back to invited on the same row.
        $this->freshAccess();
        $this->actingAs($this->owner['user'])->post(route('panel.staff.restore', $member));
        $this->assertSame(Membership::INVITED, $member->fresh()->status);
    }

    public function test_the_owner_row_cannot_be_changed_or_stopped(): void
    {
        $ownerRow = $this->member($this->owner['user']->mobile);

        $this->get(route('panel.staff.edit', $ownerRow))->assertRedirect(route('panel.staff.show', $ownerRow));
        $this->delete(route('panel.staff.destroy', $ownerRow))->assertSessionHas('error');
        $this->assertSame(Membership::ACTIVE, $ownerRow->fresh()->status);
    }

    public function test_a_manager_sees_staff_but_cannot_invite(): void
    {
        $this->signInStaff($this->owner['business'], 'manager');

        $this->get(route('panel.staff.index'))->assertOk()->assertDontSee(route('panel.staff.create'), false);
        $this->get(route('panel.staff.create'))->assertForbidden();
    }

    public function test_status_tabs_filter_the_list(): void
    {
        $this->invite();

        $this->get(route('panel.staff.index', ['status' => 'invited']))->assertSee('করিম মিয়া');
        $this->get(route('panel.staff.index', ['status' => 'removed']))->assertDontSee('করিম মিয়া');
    }
}
