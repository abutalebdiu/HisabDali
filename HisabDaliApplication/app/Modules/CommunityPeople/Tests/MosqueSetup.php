<?php

namespace App\Modules\CommunityPeople\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * M48 A mosque for the tests of its parts: call $this->setUpMosque() in
 * setUp(). It is Wednesday 23 December 2026, 11:00 in Dhaka; the owner is
 * signed in. Names and mobiles are invented. Added by hand (batch 29).
 */
trait MosqueSetup
{
    protected Business $mosque;

    protected User $mosqueOwner;

    protected string $mosqueUserId;

    protected function setUpMosque(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-23 11:00', 'Asia/Dhaka')->utc());
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, \App\Modules\Assets\Database\Seeders\AssetTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->mosqueOwner, 'business' => $this->mosque] = $this->signInOwner('mosque');
        $this->mosqueUserId = (string) $this->mosqueOwner->getKey();
    }

    /** Somebody of M10 with these roles. */
    protected function person(string $name, ?string $mobile = null, array $roles = ['customer'], ?Business $business = null): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => ($business ?? $this->mosque)->getKey()])->save();

        foreach ($roles as $role) {
            $party->roles()->create(['role_key' => $role]);
        }

        return $party;
    }

    /** Somebody else signs in to the mosque, with a template role, without some of its permissions. @param list<string> $without */
    protected function asMosqueStaff(string $role = 'data_entry', array $without = []): User
    {
        $user = $this->signInStaff($this->mosque, $role);

        if ($without !== []) {
            $row = Role::query()->withoutGlobalScope('business')->where('business_id', $this->mosque->getKey())->where('key', $role)->firstOrFail();
            $row->syncPermissions(array_values(array_diff($row->permissionKeys(), $without)));
            $this->freshAccess();
        }

        $this->openBusinessAs($user, $this->mosque);

        return $user;
    }

    protected function asMosqueOwner(): void
    {
        $this->actingAs($this->mosqueOwner)->withSession([CurrentBusiness::SESSION_KEY => $this->mosque->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->mosqueOwner, $this->mosque);
    }
}
