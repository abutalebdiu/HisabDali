<?php

namespace App\Modules\Properties\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Properties\Models\RentHouse;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\Units;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * M55 A landlord for the tests: call $this->setUpRent() in setUp(). It is
 * Friday 25 December 2026, 11:00 in Dhaka. "শাপলা ভবন" has A1 (let to মালেকা
 * বানু since 1 June), A2 (empty since 1 December) and B1 (used by the
 * owner). The owner is signed in. Names and mobiles are invented. Added by
 * hand (batch 33).
 */
trait RentSetup
{
    protected Business $rent;

    protected User $rentOwner;

    protected string $rentUserId;

    protected RentHouse $house;

    /** @var array<string, RentUnit> */
    protected array $unit = [];

    protected RentTenancy $tenancy;

    protected function setUpRent(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-25 11:00', 'Asia/Dhaka')->utc());
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->rentOwner, 'business' => $this->rent] = $this->signInOwner('landlord');
        BusinessBooks::setUp($this->rent, 'home');
        $this->rentUserId = (string) $this->rentOwner->getKey();
        $this->house = Houses::add($this->rent, ['name' => 'শাপলা ভবন', 'kind' => 'building', 'address' => 'গোপন গলি ১২', 'district' => 'dhaka', 'floors' => 2], $this->rentUserId);

        foreach (['A1' => ['floor' => 1], 'A2' => ['floor' => 1, 'use_on' => '2026-12-01', 'rent' => 12345_00], 'B1' => ['floor' => 2, 'use' => 'own']] as $number => $more) {
            $this->unit[$number] = Units::add($this->house, ['number' => $number, 'kind' => 'flat', 'sq_ft' => 900] + $more, $this->rentUserId);
        }

        $this->tenancy = Tenancies::moveIn($this->unit['A1'], ['name' => 'মালেকা বানু', 'mobile' => '+8801711000811', 'from' => '2026-06-01', 'people' => 4], $this->rentUserId);
    }

    protected function unitNow(string $number): RentUnit
    {
        return Units::find($this->rent, (string) $this->unit[$number]->getKey());
    }

    /** Somebody with a role of exactly these keys (and what everybody needs to come in). @param list<string> $keys */
    protected function asRentStaff(array $keys): User
    {
        $user = $this->signInStaff($this->rent, 'viewer');
        Role::query()->withoutGlobalScope('business')->where('business_id', $this->rent->getKey())->where('key', 'viewer')->firstOrFail()->syncPermissions(['core.business.profile.view', 'core.report.dashboard.view', ...$keys]);
        $this->freshAccess();
        $this->openBusinessAs($user, $this->rent);

        return $user;
    }

    protected function asRentOwner(): void
    {
        $this->actingAs($this->rentOwner)->withSession([CurrentBusiness::SESSION_KEY => $this->rent->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->rentOwner, $this->rent);
    }
}
