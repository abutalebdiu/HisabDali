<?php

namespace App\Modules\Family\Tests;

use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Family\Support\Levels;
use App\Modules\Family\Support\Members;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M53.01 Members of a family, their logins and levels. Added by hand (batch 32). */
class FamilyMembersTest extends TestCase
{
    use FamilySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHome('family');
    }

    /** @return array<string, mixed> */
    private function form(array $change = []): array
    {
        return $change + ['name' => 'সালমা', 'relation' => 'wife'];
    }

    public function test_the_head_stands_in_the_list_from_the_start(): void
    {
        $this->get(route('panel.family_members.index'))->assertOk()->assertSee($this->homeOwner->name)->assertSee('পরিবারের প্রধান');
        $this->get(route('panel.family_members.index'))->assertOk();
        $this->assertSame(1, FamilyMember::query()->count());
        $head = FamilyMember::query()->sole();
        $this->assertTrue($head->is_head);

        $this->post(route('panel.family_members.stop', $head))->assertSessionHas('error');
        $this->delete(route('panel.family_members.destroy', $head))->assertSessionHas('error');
        $this->put(route('panel.family_members.update', $head), ['name' => 'করিম সাহেব', 'relation' => 'son'])->assertSessionHasNoErrors();
        $this->assertSame(['করিম সাহেব', 'head'], [$head->refresh()->name, $head->relation]);
    }

    public function test_a_child_without_a_login(): void
    {
        $this->post(route('panel.family_members.store'), $this->form(['name' => 'রাফি', 'relation' => 'other', 'relation_words' => 'ভাগ্নে']))->assertSessionHasNoErrors()->assertRedirect();
        $child = FamilyMember::query()->where('name', 'রাফি')->sole();
        $this->assertNull($child->membership_id);
        $this->get(route('panel.family_members.show', $child))->assertOk()->assertSee('ভাগ্নে')->assertSee('ঢোকার ব্যবস্থা নেই');
        $this->assertSame(1, Membership::query()->count());

        // Nothing is written under the name, so a mistake can be deleted.
        $this->delete(route('panel.family_members.destroy', $child))->assertRedirect(route('panel.family_members.index'));
        $this->assertFalse(FamilyMember::query()->whereKey($child->id)->exists());
    }

    public function test_what_a_form_refuses(): void
    {
        $this->post(route('panel.family_members.store'), [])->assertSessionHasErrors(['name', 'relation']);
        $this->post(route('panel.family_members.store'), $this->form(['relation' => 'other']))->assertSessionHasErrors('relation_words');
        $this->post(route('panel.family_members.store'), $this->form(['relation' => 'head']))->assertSessionHasErrors('relation');
        $this->post(route('panel.family_members.store'), $this->form(['login' => 1]))->assertSessionHasErrors(['mobile', 'level']);
        $this->post(route('panel.family_members.store'), $this->form(['login' => 1, 'mobile' => '01711000801', 'level' => 'owner']))->assertSessionHasErrors('level');
        $this->post(route('panel.family_members.store'), $this->form(['login' => 1, 'mobile' => $this->homeOwner->mobile, 'level' => Levels::OWN]))->assertSessionHasErrors('mobile');
        $this->assertSame(0, FamilyMember::query()->where('is_head', false)->count());
    }

    public function test_somebody_with_an_account_is_invited_with_a_level_and_joins(): void
    {
        $user = User::factory()->create(['mobile' => '+8801711000801', 'mobile_verified_at' => now()]);
        $this->post(route('panel.family_members.store'), $this->form(['login' => 1, 'mobile' => '০১৭১১০০০৮০১', 'level' => Levels::OWN_SHARED, 'access' => 'password', 'temp_password' => 'abcd1234', 'temp_password_confirmation' => 'abcd1234']))->assertSessionHasNoErrors();

        $member = FamilyMember::query()->where('name', 'সালমা')->sole();
        $login = $member->membership;
        $this->assertSame([Membership::INVITED, (string) $user->id, Levels::OWN_SHARED], [$login->status, (string) $login->user_id, $login->role->key]);
        // The password of an account that exists is never touched.
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('abcd1234', $user->refresh()->password));
        $this->assertSame(['home.family.spend.record', 'home.family.spend.view', 'home.family.summary.view'], collect($login->role->permissionKeys())->sort()->values()->all());
        $this->assertTrue($login->role->is_system);
        $this->get(route('panel.family_members.index'))->assertOk()->assertSee('আমন্ত্রণ পাঠানো');
        // The number is shown to the head on the page of the member alone, and stands in no log.
        $this->assertStringNotContainsString('1711000801', (string) json_encode(DB::table('audit_logs')->where('event', 'like', 'home.family.%')->get()));
    }

    public function test_a_new_number_gets_a_first_password(): void
    {
        $this->post(route('panel.family_members.store'), $this->form(['login' => 1, 'mobile' => '01711000802', 'level' => Levels::FULL, 'access' => 'password', 'temp_password' => 'abcd1234', 'temp_password_confirmation' => 'abcd1234']))->assertSessionHasNoErrors();
        $user = User::query()->where('mobile', '+8801711000802')->sole();
        $this->assertTrue((bool) $user->must_change_password);
        $this->assertSame(Membership::ACTIVE, FamilyMember::query()->where('name', 'সালমা')->sole()->membership->status);
    }

    public function test_a_login_later_another_level_stop_and_back(): void
    {
        $this->setUpFamily();
        $this->as(null);
        $this->post(route('panel.family_members.login', $this->child), ['mobile' => '01711000850', 'level' => Levels::OWN])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(Membership::INVITED, $this->child->refresh()->membership->status);
        $this->post(route('panel.family_members.login', $this->child), ['mobile' => '01711000851', 'level' => Levels::OWN])->assertSessionHasErrors('mobile');

        // Another level works with the next page.
        $this->as(Levels::OWN);
        $this->get(route('panel.expenses.index'))->assertForbidden();
        $this->as(null);
        $this->post(route('panel.family_members.level', $this->member[Levels::OWN]), ['level' => Levels::LOOK])->assertSessionHasNoErrors();
        $this->as(Levels::OWN);
        $this->get(route('panel.expenses.index'))->assertOk();
        $this->as(null);
        $this->post(route('panel.family_members.level', $this->member[Levels::OWN]), ['level' => Levels::OWN])->assertSessionHasNoErrors();
        $this->post(route('panel.family_members.level', $this->head), ['level' => Levels::OWN])->assertSessionHas('error');
        $this->assertTrue($this->head->membership->refresh()->isOwner());

        // Stopped: no way in, not offered any more, what was written stays.
        $cost = $this->familyCost('5190', 300_00, $this->member[Levels::OWN], 'বই');
        $this->post(route('panel.family_members.stop', $this->member[Levels::OWN]))->assertSessionHasNoErrors();
        $this->get(route('panel.family_costs.create'))->assertOk()->assertDontSee((string) $this->member[Levels::OWN]->id);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee('মিতালি')->assertSee('বই');
        $this->delete(route('panel.family_members.destroy', $this->member[Levels::OWN]))->assertSessionHas('error');
        $this->assertTrue($cost->refresh()->isPosted());
        $user = $this->member[Levels::OWN]->membership->user;
        $this->freshAccess();
        $this->actingAs($user)->get(route('panel.family_costs.index'))->assertRedirect(route('register.setup'));

        $this->as(null);
        $this->post(route('panel.family_members.back', $this->member[Levels::OWN]))->assertSessionHasNoErrors();
        $this->assertSame([null, Membership::INVITED, Levels::OWN], [$this->member[Levels::OWN]->refresh()->stopped_at, $this->member[Levels::OWN]->membership->refresh()->status, $this->member[Levels::OWN]->membership->role->key]);
    }

    public function test_a_number_does_not_go_to_another_member(): void
    {
        $this->setUpFamily();
        $this->as(null);
        $this->post(route('panel.family_members.stop', $this->member[Levels::OWN]))->assertSessionHasNoErrors();
        $this->post(route('panel.family_members.login', $this->child), ['mobile' => $this->member[Levels::OWN]->membership->mobile, 'level' => Levels::FULL])->assertSessionHasErrors('mobile');
        $this->assertNull($this->child->refresh()->membership_id);
    }

    public function test_only_the_head_arranges_the_family(): void
    {
        $this->setUpFamily();

        foreach ([Levels::FULL, Levels::LOOK, Levels::OWN_SHARED, Levels::OWN] as $level) {
            $this->as($level);
            $this->get(route('panel.family_members.create'))->assertForbidden();
            $this->post(route('panel.family_members.store'), $this->form())->assertForbidden();
            $this->put(route('panel.family_members.update', $this->child), $this->form())->assertForbidden();
            $this->delete(route('panel.family_members.destroy', $this->child))->assertForbidden();
            foreach (['login', 'level', 'stop', 'back'] as $do) {
                $this->post(route('panel.family_members.'.$do, $this->child), ['level' => Levels::FULL])->assertForbidden();
            }
            $this->get(route('panel.family_costs.shares'))->assertForbidden();
            $this->put(route('panel.family_costs.shares.update'), ['on' => 1])->assertForbidden();
        }
        $this->assertSame(6, FamilyMember::query()->withoutGlobalScope('business')->where('business_id', $this->home->id)->count());
    }

    public function test_the_member_of_another_family_is_not_there(): void
    {
        $this->setUpFamily();
        $other = $this->child;
        $this->signInOwner('family');
        $this->get(route('panel.family_members.show', $other))->assertNotFound();
        $this->post(route('panel.family_members.level', $other), ['level' => Levels::OWN])->assertNotFound();
    }

    public function test_a_level_given_on_the_page_of_staff_works_too(): void
    {
        Levels::role($this->home, Levels::OWN);
        $user = $this->signInStaff($this->home, Levels::OWN);
        $this->get(route('panel.home'))->assertRedirect(route('panel.family_costs.index'));
        $this->get(route('panel.family_costs.index'))->assertOk();
        $this->assertSame((string) $user->id, (string) FamilyMember::query()->withoutGlobalScope('business')->where('is_head', false)->sole()->membership->user_id);
    }

    public function test_the_role_of_a_level_is_made_once_beside_one_of_the_same_name(): void
    {
        (new Role(['name_bn' => __('family.levels.family_own.name', [], 'bn')]))->forceFill(['business_id' => $this->home->id])->save();
        $role = Levels::role($this->home, Levels::OWN);
        $this->assertSame((string) $role->id, (string) Levels::role($this->home, Levels::OWN)->id);
        $full = Levels::role($this->home, Levels::FULL)->permissionKeys();
        foreach (['home.personal.tax.view', 'home.family.member.manage', 'core.business.member.create', 'home.personal.privacy.manage', 'core.business.audit_log.view'] as $key) {
            $this->assertNotContains($key, $full);
        }
        $this->assertContains('core.ledger.expense.create', $full);
    }

    public function test_pages_in_english_and_no_page_without_the_module(): void
    {
        $this->setUpFamily();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');

        foreach ([route('panel.family_members.index'), route('panel.family_members.create'), route('panel.family_members.rights'), route('panel.family_members.show', $this->member[Levels::OWN]), route('panel.family_members.edit', $this->child),
            route('panel.family_costs.index'), route('panel.family_costs.create'), route('panel.family_costs.give'), route('panel.family_costs.marks'), route('panel.family_costs.shares')] as $page) {
            $html = (string) $this->get($page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\bfamily(_members)?\.[a-z_]+[.a-z_]*\b(?!\/)/', strip_tags($html), $page);
            // The name of the family and of its people is Bangla; no other word is.
            $this->assertDoesNotMatchRegularExpression('/(সদস্য|খরচ|যৌথ|পরিবারের)/u', strip_tags($html), $page);
        }

        \App\Models\BusinessModule::query()->where('module', 'M53')->update(['enabled' => false]);
        $this->freshAccess();
        $this->get(route('panel.family_members.index'))->assertRedirect();
        $this->get(route('panel.family_costs.index'))->assertRedirect();
        $this->assertSame('', trim(view('family::partials.whose')->with('errors', new \Illuminate\Support\ViewErrorBag)->render()));
    }

    public function test_who_deletes_the_account_leaves_no_name(): void
    {
        $this->setUpFamily();
        $login = $this->member[Levels::OWN];
        Members::forget((string) $login->membership->user_id);
        $this->assertNotSame('মিতালি', $login->refresh()->name);
        $this->assertSame('ঝুমঝুমি', $this->child->refresh()->name);
        $this->home->forceFill(['status' => 'closed'])->save();
        Members::forget($this->homeUserId);
        $this->assertNotSame('ঝুমঝুমি', $this->child->refresh()->name);
    }

    public function test_the_demo_family(): void
    {
        $this->signInOwner('family')['user']->forceFill(['mobile' => '+8801711000001'])->save();
        $this->freshAccess();
        $this->seed(\App\Modules\Family\Database\Seeders\FamilyDemoSeeder::class);
        $family = \App\Modules\Family\Database\Seeders\FamilyDemoSeeder::business();
        $marks = DB::table('family_marks')->where('business_id', $family->id)->count();
        $this->assertGreaterThan(8, $marks);
        $this->seed(\App\Modules\Family\Database\Seeders\FamilyDemoSeeder::class);
        $this->assertSame($marks, DB::table('family_marks')->where('business_id', $family->id)->count());
        $this->assertSame(4, FamilyMember::query()->withoutGlobalScope('business')->where('business_id', $family->id)->count());
    }
}
