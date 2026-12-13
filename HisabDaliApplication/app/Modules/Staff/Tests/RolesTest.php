<?php

namespace App\Modules\Staff\Tests;

use App\Models\Membership;
use App\Models\Role;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M02.03 Roles: ready-made roles, the permission checklist, the locked Owner role. */
class RolesTest extends TestCase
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

    public function test_ready_made_roles_have_the_template_permissions(): void
    {
        foreach (Permissions::templates() as $key => $keys) {
            $this->assertEqualsCanonicalizing($keys, $this->role($key)->permissionKeys());
        }

        $this->withSession(['locale' => 'bn'])->get(route('panel.roles.index'))->assertOk()->assertSee('ম্যানেজার');
    }

    public function test_a_new_role_saves_its_ticked_permissions(): void
    {
        $this->post(route('panel.roles.store'), [
            'name_bn' => 'ক্যাশিয়ার', 'name_en' => 'Cashier',
            'permissions' => ['core.sales.sale.view', 'core.sales.sale.create', 'core.sales.collection.create'],
        ])->assertSessionHasNoErrors();

        $role = Role::withoutGlobalScope('business')->where('name_bn', 'ক্যাশিয়ার')->firstOrFail();
        $this->assertEqualsCanonicalizing(['core.sales.sale.view', 'core.sales.sale.create', 'core.sales.collection.create'], $role->permissionKeys());
    }

    public function test_owner_only_and_unknown_permissions_are_refused(): void
    {
        $this->post(route('panel.roles.store'), ['name_bn' => 'ভুল', 'permissions' => ['core.business.member.create']])
            ->assertSessionHasErrors('permissions.0');
        $this->post(route('panel.roles.store'), ['name_bn' => 'ভুল', 'permissions' => ['admin.user.view']])
            ->assertSessionHasErrors('permissions.0');
    }

    public function test_twenty_roles_at_most(): void
    {
        for ($i = Role::query()->withoutGlobalScope('business')->where('business_id', $this->owner['business']->getKey())->count(); $i < config('hisabdali.staff.max_roles'); $i++) {
            $this->post(route('panel.roles.store'), ['name_bn' => 'ভূমিকা '.$i])->assertSessionHasNoErrors();
        }

        $this->post(route('panel.roles.store'), ['name_bn' => 'একটা বেশি'])->assertSessionHasErrors('name_bn');
    }

    public function test_the_owner_role_is_locked(): void
    {
        $owner = $this->role('owner');

        $this->get(route('panel.roles.edit', $owner))->assertRedirect(route('panel.roles.show', $owner));
        $this->put(route('panel.roles.update', $owner), ['name_bn' => 'অন্য নাম'])->assertSessionHas('error');
        $this->delete(route('panel.roles.destroy', $owner))->assertSessionHas('error');
        $this->assertNotNull($owner->fresh());
    }

    public function test_a_role_in_use_cannot_be_deleted(): void
    {
        $this->signInStaff($this->owner['business'], 'data_entry');
        $this->actingAs($this->owner['user']);
        $this->freshAccess();

        $this->delete(route('panel.roles.destroy', $this->role('data_entry')))->assertSessionHas('error');
        $this->assertNotNull($this->role('data_entry'));
    }

    public function test_changing_a_role_changes_what_its_staff_can_open(): void
    {
        $staff = $this->signInStaff($this->owner['business'], 'viewer');
        $this->get(route('panel.staff.index'))->assertForbidden();

        $this->freshAccess();
        $this->actingAs($this->owner['user'])->put(route('panel.roles.update', $this->role('viewer')), [
            'name_bn' => 'দর্শক', 'permissions' => [...$this->role('viewer')->permissionKeys(), 'core.business.member.view'],
        ])->assertSessionHasNoErrors();

        $this->freshAccess();
        $this->actingAs($staff)->get(route('panel.staff.index'))->assertOk();
        $this->assertSame(Membership::ACTIVE, Membership::withoutGlobalScope('business')->where('user_id', $staff->getKey())->value('status'));
    }

    public function test_roles_of_another_business_are_not_found(): void
    {
        $mine = $this->role('manager');
        $other = $this->signInOwner();

        $this->get(route('panel.roles.show', $mine))->assertNotFound();
        $this->assertNotSame($other['business']->getKey(), $mine->business_id);
    }
}
