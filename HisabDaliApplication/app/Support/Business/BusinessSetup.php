<?php

namespace App\Support\Business;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Access\Permissions;
use Illuminate\Support\Facades\DB;

/**
 * Makes a new business in one step (PG-W02 first setup, M02.01, M31.02):
 * the business with its place, the Owner role and the three template roles
 * with their starting permissions (FR-M02.03-05), the owner's membership,
 * the modules of its type and the free trial.
 *
 * The modules are those the admin set for the type (BusinessTypeCatalog,
 * batch 49). One that is not built or whose rollout does not reach this
 * business gets its line switched off (BR-M02.01-04); when it does reach it
 * later, the owner finds it at /panel/modules.
 */
class BusinessSetup
{
    // Free trial length before the monthly fee: config('hisabdali.business.trial_days').

    /** Always on for every business: accounts, parties, reports, documents. */
    public const CORE_MODULES = ['M02', 'M10', 'M13', 'M23'];

    /**
     * @param  array{name: string, type: string, district: string, upazila: string, address?: ?string, lat?: ?float, lng?: ?float}  $data
     */
    public static function create(User $owner, array $data): Business
    {
        return DB::transaction(function () use ($owner, $data) {
            $business = Business::create([
                'owner_id' => $owner->getKey(),
                'name' => $data['name'],
                'type' => $data['type'],
                'district' => $data['district'],
                'upazila' => $data['upazila'],
                'address' => $data['address'] ?? null,
                'lat' => $data['lat'] ?? null,
                'lng' => $data['lng'] ?? null,
                'status' => 'active',
                'trial_ends_on' => now('Asia/Dhaka')->addDays(config('hisabdali.business.trial_days'))->toDateString(),
            ]);

            $codes = BusinessTypeCatalog::moduleCodes($data['type']) ?? ['own' => [], 'signup' => [], 'optional' => []];
            $start = array_filter([...$codes['own'], ...$codes['signup']], fn (string $code) => ModuleCatalog::canStart($code, $business));
            $on = array_unique([...self::CORE_MODULES, ...$start]);

            foreach (array_unique([...$on, ...$codes['own'], ...$codes['signup'], ...$codes['optional']]) as $module) {
                BusinessModule::create(['business_id' => $business->getKey(), 'module' => $module, 'enabled' => in_array($module, $on, true)]);
            }

            $roles = self::makeRoles($business);

            $membership = new Membership(['name' => $owner->name, 'mobile' => $owner->mobile, 'role_id' => $roles['owner']->getKey()]);
            $membership->forceFill([
                'business_id' => $business->getKey(),
                'user_id' => $owner->getKey(),
                'status' => Membership::ACTIVE,
                'joined_at' => now(),
            ])->save();

            // Chart of accounts and income/expense headings for this business type (M04.06, M13.01).
            \App\Modules\Ledger\Support\BusinessBooks::setUp($business);
            // Main store "বাড়ি" for stock (M09.01).
            \App\Modules\Stock\Support\Stores::ensureDefault($business);
            // Fee trial (M32.10, BR-M32.10-01): a row only while the fee system is on; keeps businesses.trial_ends_on in step.
            \App\Modules\Billing\Support\Subscriptions::createFor($business);

            return $business;
        });
    }

    /** @return array<string, Role> role key => role */
    public static function makeRoles(Business $business): array
    {
        $names = Permissions::templateNames();
        $templates = Permissions::templates();
        $roles = [];

        foreach (['owner', ...Permissions::TEMPLATE_ROLES] as $key) {
            $role = new Role(['name_bn' => $names[$key][0], 'name_en' => $names[$key][1]]);
            $role->forceFill(['business_id' => $business->getKey(), 'key' => $key, 'is_system' => true])->save();

            if ($key !== 'owner') {
                $role->syncPermissions($templates[$key]);
            }

            $roles[$key] = $role;
        }

        return $roles;
    }
}
