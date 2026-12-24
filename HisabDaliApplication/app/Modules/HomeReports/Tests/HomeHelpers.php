<?php

namespace App\Modules\HomeReports\Tests;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\Ledger\Support\Posting;
use App\Support\Access\CurrentBusiness;

/** For the tests of the reports and the tax lists of a home: another login with some rights, and entries that no form makes. Added by hand (batch 32). */
trait HomeHelpers
{
    /** Another person in the home with these rights only, signed in. @param list<string> $keys */
    protected function helperWith(Business $business, array $keys): User
    {
        $n = Role::withoutGlobalScope('business')->where('business_id', $business->getKey())->count();
        $role = new Role(['name_bn' => 'সাহায্যকারী '.$n, 'name_en' => 'Helper '.$n]);
        $role->forceFill(['business_id' => $business->getKey()])->save();
        $role->syncPermissions(['core.business.profile.view', ...$keys]);
        $user = User::factory()->create();
        (new Membership(['name' => $user->name, 'mobile' => $user->mobile, 'role_id' => $role->getKey()]))->forceFill(['business_id' => $business->getKey(), 'user_id' => $user->getKey(), 'status' => Membership::ACTIVE, 'joined_at' => now()])->save();
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();

        return $user;
    }

    /** @param array<string|int, mixed> $lines */
    protected function write(string $day, array $lines, string $event): void
    {
        Posting::post($this->home, $day, $lines, $this->home, event: $event);
    }
}
