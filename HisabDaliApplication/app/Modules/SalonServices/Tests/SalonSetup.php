<?php

namespace App\Modules\SalonServices\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;

/**
 * M42 A salon for the tests of its parts (G to K): call $this->setUpSalon()
 * in setUp(). It is Tuesday 22 December 2026, 12:00 in Dhaka; the owner is
 * signed in and the business is open. Hours are the starting ones, 10:00 to
 * 20:00 on every day. Both staff members do every service. M79 is off.
 * Added by hand (batch 26).
 */
trait SalonSetup
{
    protected Business $salon;

    protected User $salonOwner;

    /** Hair cut, 20 minutes, ৳200. */
    protected SalonService $haircut;

    /** Facial, 60 minutes, ৳1,000. */
    protected SalonService $facial;

    /** Bridal package of both, 180 minutes, ৳12,000. */
    protected SalonService $bridal;

    protected SalonStaff $shirin;

    protected SalonStaff $mitu;

    /** সালমা আক্তার, +8801711223344. */
    protected Party $salma;

    protected function setUpSalon(): void
    {
        $this->withoutVite();
        $this->clockAt('2026-12-22 12:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->salonOwner, 'business' => $this->salon] = $this->signInOwner('salon');

        $this->haircut = $this->service('চুল কাটা', 'hair', 20, 20000, ['name_en' => 'Hair cut']);
        $this->facial = $this->service('ফেসিয়াল', 'face', 60, 100000, ['name_en' => 'Facial', 'for_whom' => 'women']);
        $this->bridal = $this->service('বউ সাজ', 'bridal', 180, 1200000, ['name_en' => 'Bridal package', 'for_whom' => 'women', 'is_package' => true, 'parts' => [(string) $this->haircut->getKey(), (string) $this->facial->getKey()]]);
        $this->shirin = $this->staffMember('শিরিন আক্তার', '+8801811223344');
        $this->mitu = $this->staffMember('মিতু রানী', '+8801811223355');
        $this->salma = $this->salonCustomer('সালমা আক্তার', '+8801711223344');
    }

    protected function clockAt(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** @param array<string, mixed> $more as Services::save() */
    protected function service(string $name, string $kind = 'hair', int $minutes = 20, ?int $paisa = 20000, array $more = []): SalonService
    {
        return Services::save($this->salon, null, $more + ['name_bn' => $name, 'kind' => $kind, 'minutes' => $minutes, 'price_paisa' => $paisa], (string) $this->salonOwner->getKey());
    }

    /** @param array<string, mixed> $more as Staff::create() */
    protected function staffMember(string $name, ?string $mobile = null, array $more = []): SalonStaff
    {
        return Staff::create($this->salon, $more + ['name' => $name, 'mobile' => $mobile], (string) $this->salonOwner->getKey());
    }

    protected function salonCustomer(string $name, ?string $mobile = null): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->salon->getKey()])->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    /** Switch a module of the salon on or off, for example M79. */
    protected function salonModule(string $module, bool $on = true): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $this->salon->getKey(), 'module' => $module], ['enabled' => $on]);
        $this->salon->unsetRelations();
    }

    /** Somebody else signs in to the salon, with a template role: manager, data_entry or viewer. */
    protected function asSalonStaff(string $role): User
    {
        $user = $this->signInStaff($this->salon, $role);
        $this->openBusinessAs($user, $this->salon);

        return $user;
    }

    protected function asSalonOwner(): void
    {
        $this->actingAs($this->salonOwner)->withSession([CurrentBusiness::SESSION_KEY => $this->salon->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->salonOwner, $this->salon);
    }
}
