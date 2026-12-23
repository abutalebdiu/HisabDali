<?php

namespace App\Modules\Travellers\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Models\TravelPackage;
use App\Modules\TravelPackages\Models\TravelPrice;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\Travellers\Models\Traveller;
use App\Modules\Travellers\Support\Travellers;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;

/**
 * M44 A travel agency for the tests of its parts (T1 to T3): call
 * $this->setUpTravel() in setUp(). It is Wednesday 23 December 2026, 11:00 in
 * Dhaka; the owner is signed in and the business is open. One Umrah package,
 * one group of it leaving on 10 March 2027 and back on 24 March, 10 seats,
 * bookings open. Added by hand (batch 27).
 */
trait TravelSetup
{
    protected Business $agency;

    protected User $agencyOwner;

    protected TravelPackage $umrah;

    protected TravelGroup $group;

    /** ৳1,45,000. */
    protected TravelPrice $adult;

    /** ৳1,20,000. */
    protected TravelPrice $child;

    /** ৳30,000, without a seat. */
    protected TravelPrice $infant;

    /** রহিম উদ্দিন, +8801711223344: the customer both travellers belong to. */
    protected Party $rahim;

    /** Passport A01234567 until 1 June 2030, vaccine on 5 January 2025 (conjugate); no visa yet. */
    protected Traveller $fatema;

    /** Passport B07654321 until 1 May 2027 (too short for the group); nothing else. */
    protected Traveller $karim;

    protected function setUpTravel(): void
    {
        $this->withoutVite();
        $this->travelClock('2026-12-23 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class]);
        ModuleCatalog::flush();
        // The steps are read once per process: an earlier test without the seeder must not leave its own.
        StatusFlow::flush();
        ['user' => $this->agencyOwner, 'business' => $this->agency] = $this->signInOwner('travel');
        BusinessBooks::setUp($this->agency);
        $me = (string) $this->agencyOwner->getKey();

        $this->umrah = $this->travelPackage('ওমরাহ ১৪ দিন', 'umrah', 14);
        $this->group = $this->travelGroup($this->umrah, 'ওমরাহ মার্চ', '2027-03-10', '2027-03-24', 10);
        [$this->adult, $this->child, $this->infant] = $this->group->prices->all();

        $this->rahim = $this->travelCustomer('রহিম উদ্দিন', '+8801711223344');
        $this->fatema = Travellers::save($this->agency, null, ['party_id' => (string) $this->rahim->getKey(), 'name' => 'FATEMA BEGUM', 'name_bn' => 'ফাতেমা বেগম', 'birth_on' => '1980-05-04', 'passport' => 'A01234567', 'passport_issued_on' => '2020-06-02', 'passport_until' => '2030-06-01', 'vaccine_kind' => 'conjugate', 'vaccine_on' => '2025-01-05'], $me);
        $this->karim = Travellers::save($this->agency, null, ['party_id' => (string) $this->rahim->getKey(), 'name' => 'ABDUL KARIM', 'name_bn' => 'আব্দুল করিম', 'birth_on' => '1975-02-11', 'passport' => 'B07654321', 'passport_until' => '2027-05-01'], $me);
    }

    protected function travelClock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** @param array<string, mixed> $more columns of travel_packages */
    protected function travelPackage(string $name, string $kind = 'umrah', int $days = 14, array $more = []): TravelPackage
    {
        $holy = in_array($kind, ['hajj', 'umrah'], true);
        $package = (new TravelPackage)->forceFill($more + ['business_id' => $this->agency->getKey(), 'kind' => $kind, 'name' => $name, 'days' => $days, 'needs_vaccine' => $holy, 'created_by' => $this->agencyOwner->getKey()]);
        $package->save();

        return $package;
    }

    /**
     * A group with the three usual prices, bookings open unless $open is false.
     *
     * @param  array<string, mixed>  $more  as Groups::create()
     */
    protected function travelGroup(TravelPackage $package, string $name, string $from, string $to, int $seats = 10, array $more = [], bool $open = true): TravelGroup
    {
        $me = (string) $this->agencyOwner->getKey();
        $group = Groups::create($package, $more + ['name' => $name, 'departs_on' => $from, 'returns_on' => $to, 'seats' => $seats, 'prices' => [
            ['name' => '৪ জনের রুম', 'for_whom' => 'adult', 'takes_seat' => true, 'price_paisa' => 14500000],
            ['name' => '৪ জনের রুম', 'for_whom' => 'child', 'takes_seat' => true, 'price_paisa' => 12000000],
            ['name' => null, 'for_whom' => 'infant', 'takes_seat' => false, 'price_paisa' => 3000000],
        ]], $me);

        return ($open ? Groups::move($group, TravelGroup::ACTIVE, $me) : $group)->load(['operation', 'package', 'prices']);
    }

    protected function travelCustomer(string $name, ?string $mobile = null, string $role = 'customer'): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->agency->getKey()])->save();
        $party->roles()->create(['role_key' => $role]);

        return $party;
    }

    /** Switch a module of the agency on or off, for example M34. */
    protected function travelModule(string $module, bool $on = true): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $this->agency->getKey(), 'module' => $module], ['enabled' => $on]);
        $this->agency->unsetRelations();
    }

    /** Somebody else signs in to the agency, with a template role: manager, data_entry or viewer. */
    protected function asAgencyStaff(string $role): User
    {
        $user = $this->signInStaff($this->agency, $role);
        $this->openBusinessAs($user, $this->agency);

        return $user;
    }

    protected function asAgencyOwner(): void
    {
        $this->actingAs($this->agencyOwner)->withSession([CurrentBusiness::SESSION_KEY => $this->agency->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->agencyOwner, $this->agency);
    }
}
