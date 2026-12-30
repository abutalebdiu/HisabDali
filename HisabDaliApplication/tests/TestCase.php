<?php

namespace Tests;

use App\Http\Middleware\AdminAccess;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Models\User;
use App\Modules\Assets\Support\AssetTypes;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use App\Support\Site\Upazilas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** These lists live as long as one page; in a whole run in one process the next test must read its own. */
    protected function setUp(): void
    {
        parent::setUp();

        BusinessTypeCatalog::flush();
        ModuleCatalog::flush();
        AssetTypes::flush();

        // The site keeps the names of upazilas between pages (batch 50): a test that counts queries starts like a site that runs.
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            Upazilas::all();
        }
    }

    /**
     * Sign in for a generated module's tests: "panel" signs in a business
     * owner, "admin" a super admin who has passed the authenticator step.
     */
    protected function signInFor(string $area): User
    {
        return $area === 'admin' ? $this->signInAdmin() : $this->signInOwner()['user'];
    }

    /**
     * A new person who owns a new business of this type, signed in to the
     * panel with that business open.
     *
     * @return array{user: User, business: Business}
     */
    protected function signInOwner(string $type = 'retail'): array
    {
        $user = User::factory()->create();
        $business = BusinessSetup::create($user, [
            'name' => 'পরীক্ষার দোকান',
            'type' => $type,
            'district' => 'dhaka',
            'upazila' => 'সাভার',
        ]);

        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($user, $business);

        return ['user' => $user, 'business' => $business];
    }

    /** Open this business for code the test calls itself, the way the panel does for a page. */
    protected function openBusinessAs(User $user, Business $business): void
    {
        CurrentBusiness::set($business, Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $user->getKey())->firstOrFail());
    }

    /** Parts of the software that are optional for the type of the test's business (M31.03: off means its pages are closed, batch 49). */
    protected function partsOn(Business $business, string ...$codes): void
    {
        foreach ($codes as $code) {
            BusinessModule::query()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $code], ['enabled' => true]);
        }

        ModuleSwitch::flush();
    }

    /** Another person, active in $business with the role that has this key (manager, data_entry, viewer). */
    protected function signInStaff(Business $business, string $roleKey): User
    {
        $user = User::factory()->create();
        $role = Role::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('key', $roleKey)->firstOrFail();

        $membership = new Membership(['name' => $user->name, 'mobile' => $user->mobile, 'role_id' => $role->getKey()]);
        $membership->forceFill([
            'business_id' => $business->getKey(),
            'user_id' => $user->getKey(),
            'status' => Membership::ACTIVE,
            'joined_at' => now(),
        ])->save();

        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();

        return $user;
    }

    /** An admin with these platform roles, signed in on the admin guard with the authenticator step done. */
    protected function signInAdmin(array $roles = ['super']): User
    {
        $user = User::factory()->create();

        $admin = new PlatformAdmin(['mobile' => $user->mobile, 'roles' => $roles, 'reason' => 'পরীক্ষার জন্য অ্যাডমিন']);
        $admin->forceFill(['user_id' => $user->getKey(), 'name' => $user->name, 'status' => PlatformAdmin::ACTIVE])->save();

        $this->actingAs($user, 'admin')->withSession([
            AdminAccess::SIGNED_IN_AT => time(),
            AdminAccess::MFA_AT => time(),
            AdminAccess::LAST_SEEN => time(),
        ]);
        $this->freshAccess();

        return $user;
    }

    /** Forget the open business and cached permissions between two people in one test. */
    protected function freshAccess(): void
    {
        CurrentBusiness::clear();
        Access::flush();
    }
}
