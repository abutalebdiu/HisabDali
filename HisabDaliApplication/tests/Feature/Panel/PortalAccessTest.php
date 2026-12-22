<?php

namespace Tests\Feature\Panel;

use App\Models\Business;
use App\Models\User;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Who may open the panel and the admin panel, and what they see there. */
class PortalAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_panel_and_admin_need_a_sign_in(): void
    {
        $this->get(route('panel.home'))->assertRedirect(route('login'));
        $this->get(route('panel.staff.index'))->assertRedirect(route('login'));
        $this->get(route('admin.home'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.admins.index'))->assertRedirect(route('admin.login'));
    }

    public function test_login_with_mobile_and_password_opens_the_panel(): void
    {
        $user = User::factory()->create(['mobile' => '+8801711000001']);
        BusinessSetup::create($user, ['name' => 'রহিম ট্রেডার্স', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);

        // Bangla digits and spaces are fine.
        $this->post(route('login.store'), ['mobile' => '০১৭১১ ০০০০০১', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);

        $this->get(route('panel.home'))->assertOk()->assertSee('রহিম ট্রেডার্স');
    }

    public function test_wrong_password_is_refused_and_blocked_after_five_tries(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['mobile' => '01711000001', 'password' => 'wrong-one'])->assertSessionHasErrors('mobile');
        }

        $this->post(route('login.store'), ['mobile' => '01711000001', 'password' => 'password'])->assertSessionHasErrors('mobile');
        $this->assertGuest();
    }

    public function test_someone_with_no_business_is_sent_to_start_one(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('panel.home'))->assertRedirect(route('register.setup'));
    }

    public function test_the_side_menu_follows_the_business_type_and_the_role(): void
    {
        ['business' => $business] = $this->signInOwner('retail');

        $this->withSession(['locale' => 'bn'])->get(route('panel.home'))
            ->assertOk()
            ->assertSee('href="'.route('panel.staff.index').'"', false)
            ->assertSee(route('panel.roles.index'), false)
            ->assertSee('ব্যবসার তথ্য');

        // A viewer sees no staff or roles in the menu, and can't open them.
        $this->signInStaff($business, 'viewer');

        $this->get(route('panel.home'))->assertOk()->assertDontSee('href="'.route('panel.staff.index').'"', false);
        $this->get(route('panel.staff.index'))->assertForbidden();
        $this->get(route('panel.roles.index'))->assertForbidden();
    }

    public function test_switching_opens_only_your_own_businesses(): void
    {
        ['user' => $user] = $this->signInOwner();
        $second = BusinessSetup::create($user, ['name' => 'দ্বিতীয় দোকান', 'type' => 'pharmacy', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $stranger = BusinessSetup::create(User::factory()->create(), ['name' => 'অন্যের দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);

        $this->post(route('panel.switch'), ['business_id' => $second->getKey()])
            ->assertRedirect(route('panel.home'))
            ->assertSessionHas(CurrentBusiness::SESSION_KEY, $second->getKey());

        $this->post(route('panel.switch'), ['business_id' => $stranger->getKey()])->assertNotFound();
    }

    public function test_another_business_staff_page_is_not_found(): void
    {
        $this->signInOwner();
        $other = BusinessSetup::create(User::factory()->create(), ['name' => 'অন্যের দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $theirOwner = $other->memberships()->first();

        $this->get(route('panel.staff.show', $theirOwner->getKey()))->assertNotFound();
    }

    public function test_menus_not_built_yet_open_the_next_step_page(): void
    {
        $this->signInOwner();

        $this->withSession(['locale' => 'bn'])->get(route('panel.soon', 'parties'))->assertOk()->assertSee('আসছে');
        $this->get(route('panel.soon', 'nothing-here'))->assertNotFound();
    }

    public function test_a_new_business_gets_core_modules_roles_and_a_trial(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        $business = Business::find($business->getKey());

        $this->assertContains('M02', $business->enabledModules());
        $this->assertSame(['data_entry', 'manager', 'owner', 'viewer'], $business->roles()->pluck('key')->sort()->values()->all());
        $this->assertSame(30, $business->trialDaysLeft());
    }
}
