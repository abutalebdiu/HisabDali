<?php

namespace App\Modules\ConProjects\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * M45 A contractor for the tests of its parts (C1 to C4): call
 * $this->setUpContractor() in setUp(). It is Wednesday 23 December 2026,
 * 11:00 in Dhaka; the owner is signed in and the business is open, with
 * books. Two projects run, two members work there. Names and mobiles are
 * invented. Added by hand (batch 28).
 */
trait ContractorSetup
{
    protected Business $contractor;

    protected User $conOwner;

    protected string $conUserId;

    /** Id of the money account "cash". */
    protected string $conCash;

    /** The government client of the school: উপজেলা প্রকৌশল অফিস, no mobile. */
    protected Party $engineerOffice;

    /** The private client of the house: আনিসুর রহমান, +8801711445566. */
    protected Party $anis;

    /** "স্কুল ভবন": running since 1 November 2026, until 30 April 2027; ৳50,00,000; 5% retention; budgets 24, 12, 3 and 1 lakh; looked after by $siteStaff. */
    protected ConProject $school;

    /** "আনিস ভাইয়ের বাড়ি": running since 1 December 2026, until 31 January 2027; ৳6,00,000; no retention, no budget, nobody looks after it. */
    protected ConProject $house;

    /** Has the starting role data_entry. */
    protected User $siteStaff;

    protected Membership $siteMember;

    /** Has the starting role manager. */
    protected User $conManager;

    protected StockLocation $mainStore;

    /** By the kilo: 1,000 kg at ৳90 in the main store. */
    protected Item $rod;

    /** By the bag: 200 bags at ৳500 in the main store. */
    protected Item $cement;

    protected function setUpContractor(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->contractorClock('2026-12-23 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        // The steps are read once per process: an earlier test without the seeder must not leave its own.
        StatusFlow::flush();
        ['user' => $this->conOwner, 'business' => $this->contractor] = $this->signInOwner('construction');
        BusinessBooks::setUp($this->contractor);
        $this->conUserId = (string) $this->conOwner->getKey();
        $this->conCash = (string) SalesBook::cashAccountId($this->contractor);

        $this->siteStaff = $this->signInStaff($this->contractor, 'data_entry');
        $this->siteMember = Membership::withoutGlobalScope('business')->where('business_id', $this->contractor->getKey())->where('user_id', $this->siteStaff->getKey())->firstOrFail();
        $this->conManager = $this->signInStaff($this->contractor, 'manager');
        $this->asContractorOwner();

        $this->engineerOffice = $this->contractorParty('উপজেলা প্রকৌশল অফিস');
        $this->anis = $this->contractorParty('আনিসুর রহমান', '+8801711445566');
        $this->school = $this->contractorProject('স্কুল ভবন', $this->engineerOffice, [
            'site_address' => 'বালিয়াপুর', 'district' => 'dhaka', 'upazila' => 'সাভার', 'base_paisa' => 5000000_00, 'starts_on' => '2026-11-01', 'ends_on' => '2027-04-30', 'is_government' => true, 'tender_no' => 'T-55/2026', 'work_order_no' => 'WO-118',
            'retention_bp' => 500, 'defects_months' => 12, 'manager_membership_id' => (string) $this->siteMember->getKey(),
            'budget_materials_paisa' => 2400000_00, 'budget_wages_paisa' => 1200000_00, 'budget_hire_paisa' => 300000_00, 'budget_other_paisa' => 100000_00,
        ]);
        $this->house = $this->contractorProject('আনিস ভাইয়ের বাড়ি', $this->anis, ['base_paisa' => 600000_00, 'starts_on' => '2026-12-01', 'ends_on' => '2027-01-31']);

        $this->mainStore = Stores::ensureDefault($this->contractor);
        $this->rod = $this->contractorItem('রড', 'kg', '1000', '90');
        $this->cement = $this->contractorItem('সিমেন্ট', 'bag', '200', '500');
    }

    protected function contractorClock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** A project that runs, unless $started is false. @param array<string, mixed> $more as Projects::create() */
    protected function contractorProject(string $name, Party $client, array $more = [], bool $started = true): ConProject
    {
        return Projects::create($this->contractor, $more + ['name' => $name, 'party_id' => (string) $client->getKey(), 'starts_on' => '2026-12-01', 'started' => $started], $this->conUserId);
    }

    /** With some of it in the main store since 1 December 2026, when $qty is not "0". */
    protected function contractorItem(string $name, string $unit, string $qty = '0', string $rate = '0'): Item
    {
        $unitId = (string) Unit::query()->where('key', $unit)->value('id');
        $item = new Item;
        $item->forceFill(['business_id' => $this->contractor->getKey(), 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('status', 'active')->value('id'), 'base_unit_id' => $unitId, 'track_stock' => true, 'track_lots' => false, 'status' => Item::ACTIVE])->save();

        if ($qty !== '0') {
            OpeningStock::create($this->contractor, [['item_id' => (string) $item->getKey(), 'store_id' => (string) Stores::ensureDefault($this->contractor)->getKey(), 'qty' => $qty, 'unit_id' => $unitId, 'rate' => $rate]], '2026-12-01', userId: $this->conUserId);
        }

        return $item->refresh();
    }

    protected function contractorParty(string $name, ?string $mobile = null, string $role = 'customer'): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->contractor->getKey()])->save();
        $party->roles()->create(['role_key' => $role]);

        return $party;
    }

    /** Switch a module of the contractor on or off, for example M34. */
    protected function contractorModule(string $module, bool $on = true): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $this->contractor->getKey(), 'module' => $module], ['enabled' => $on]);
        $this->contractor->unsetRelations();
    }

    /** The member with the role data_entry, who looks after the school, signs in. */
    protected function asSiteStaff(): User
    {
        return $this->asContractorMember($this->siteStaff);
    }

    /** The member with the role manager signs in. */
    protected function asContractorManager(): User
    {
        return $this->asContractorMember($this->conManager);
    }

    /** Somebody new signs in, with a template role: manager, data_entry or viewer. */
    protected function asContractorStaff(string $role): User
    {
        $user = $this->signInStaff($this->contractor, $role);
        $this->openBusinessAs($user, $this->contractor);

        return $user;
    }

    protected function asContractorOwner(): void
    {
        $this->asContractorMember($this->conOwner);
    }

    private function asContractorMember(User $user): User
    {
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $this->contractor->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($user, $this->contractor);

        return $user;
    }

    /** Debits less credits of an account of the contractor, of one project or one party when given. */
    protected function contractorBalance(string $code, ?ConProject $project = null, ?string $partyId = null): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->contractor->getKey())->where('accounts.code', $code)
            ->when($project, fn ($q) => $q->where('ledger_lines.operation_id', $project->operation_id))->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }
}
