<?php

namespace App\Modules\Flats\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatPeople;
use App\Modules\Flats\Support\Flats;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * M50 A building for the tests of its parts: call $this->setUpBuilding() in
 * setUp(). It is Wednesday 23 December 2026, 11:00 in Dhaka; "নমুনা ফ্ল্যাট
 * মালিক সমিতি" has its books, ৳10,000 in cash, a bank account with nothing in
 * it, and four flats: A1 and A2 on floor 1 (1,000 square feet), B1 and B2 on
 * floor 2 (1,500). Each has an owner since 1 January 2026; B2 is let to a
 * tenant, who pays its charge. The owner of A1 and the tenant agreed to SMS;
 * the owner of B1 has no mobile. No charge, no fine and no fund is set. The
 * owner of the business is signed in. Names and mobiles are invented. Added
 * by hand (batch 31).
 */
trait BuildingSetup
{
    protected Business $building;

    protected User $buildingOwner;

    protected string $buildingUserId;

    /** Id of the account "cash", and of a bank account. */
    protected string $buildingCash;

    protected string $buildingBank;

    /** @var array<string, Flat> A1, A2, B1, B2 */
    protected array $flats = [];

    /** @var array<string, Party> owner by number of the flat */
    protected array $flatOwners = [];

    /** Of flat B2. */
    protected Party $flatTenant;

    protected function setUpBuilding(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->buildingClock('2026-12-23 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->buildingOwner, 'business' => $this->building] = $this->signInOwner('apartment');
        $this->building->forceFill(['name' => 'নমুনা ফ্ল্যাট মালিক সমিতি'])->save();
        BusinessBooks::setUp($this->building);
        $this->buildingUserId = (string) $this->buildingOwner->getKey();
        $this->buildingCash = (string) SalesBook::cashAccountId($this->building);
        $this->buildingBank = (string) MoneyAccounts::create($this->building, 'bank', 'নমুনা ব্যাংক', 'Sample bank', null, $this->buildingUserId)->getKey();
        Posting::post($this->building, '2026-01-01', ['1010' => ['debit' => 10000_00], '3010' => ['credit' => 10000_00]], $this->building);

        foreach (['A1' => [1, 1000, 'কামাল হোসেন', '+8801711000701', true], 'A2' => [1, 1000, 'নাসরিন সুলতানা', '+8801711000702', false], 'B1' => [2, 1500, 'রফিকুল ইসলাম', null, false], 'B2' => [2, 1500, 'শাহানা পারভীন', '+8801711000704', false]] as $number => [$floor, $size, $name, $mobile, $sms]) {
            $flat = Flats::add($this->building, ['number' => $number, 'floor' => $floor, 'sq_ft' => $size], $this->buildingUserId);
            $this->flatOwners[$number] = FlatPeople::moveIn($flat, 'owner', ['name' => $name, 'mobile' => $mobile, 'from' => '2026-01-01', 'sms_ok' => $sms], $this->buildingUserId)->party;
            $this->flats[$number] = $flat;
        }

        $this->flatTenant = FlatPeople::moveIn($this->flats['B2'], 'tenant', ['name' => 'তানভীর আহমেদ', 'mobile' => '+8801711000705', 'from' => '2026-06-01', 'sms_ok' => true, 'payer' => 'tenant'], $this->buildingUserId)->party;

        foreach ($this->flats as $number => $flat) {
            $this->flats[$number] = Flats::find($this->building, (string) $flat->getKey());
        }
    }

    protected function buildingClock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** Debit less credit of an account of the books, of one flat or fund when given, in paisa. */
    protected function buildingBooks(string $code, ?Flat $flat = null, ?string $fundId = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->building->getKey())->where('a.code', $code)
            ->when($flat !== null, fn ($q) => $q->where('l.asset_id', $flat->getKey()))->when($fundId !== null, fn ($q) => $q->where('l.fund_id', $fundId))
            ->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    /** Somebody else signs in to the building, with a template role, without some of its permissions and with others. @param list<string> $without @param list<string> $with */
    protected function asBuildingStaff(string $role = 'data_entry', array $without = [], array $with = []): User
    {
        $user = $this->signInStaff($this->building, $role);

        if ($without !== [] || $with !== []) {
            $row = Role::query()->withoutGlobalScope('business')->where('business_id', $this->building->getKey())->where('key', $role)->firstOrFail();
            $row->syncPermissions(array_values(array_unique([...array_diff($row->permissionKeys(), $without), ...$with])));
            $this->freshAccess();
        }

        $this->openBusinessAs($user, $this->building);

        return $user;
    }

    protected function asBuildingOwner(): void
    {
        $this->actingAs($this->buildingOwner)->withSession([CurrentBusiness::SESSION_KEY => $this->building->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->buildingOwner, $this->building);
    }
}
