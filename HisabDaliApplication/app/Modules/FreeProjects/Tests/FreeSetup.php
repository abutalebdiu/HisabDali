<?php

namespace App\Modules\FreeProjects\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Models\FreeMilestone;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Milestones;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTime\Models\FreeTime;
use App\Modules\FreeTime\Support\Time;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * M47 An IT agency for the tests of its parts: call $this->setUpFreelance()
 * in setUp(). It is Wednesday 23 December 2026, 11:00 in Dhaka; the owner of
 * "নকশা আইটি" is signed in and the business is open, with books, cash and a
 * bank account. Names, addresses and sums are invented. Added by hand (batch 29).
 */
trait FreeSetup
{
    protected Business $agency;

    protected User $freeOwner;

    protected string $freeUserId;

    protected Membership $freeOwnerMember;

    /** Ids of the money accounts "cash" and "bank" (accounts.id). */
    protected string $freeCash;

    protected string $freeBank;

    /** "Bright Pixel LLC", United States, pays in USD, no mobile. */
    protected Party $bright;

    /** "শাপলা স্কুল", +8801711445577, pays in taka. */
    protected Party $shapla;

    /** "Shop website" of Bright Pixel: fixed, $1,000, from Upwork, running since 1 December 2026, until 31 January 2027. */
    protected FreeProject $website;

    /** $400 "Design", done on 15 December. */
    protected FreeMilestone $design;

    /** $600 "Build", due on 25 January, not done. */
    protected FreeMilestone $build;

    /** "Support" of Bright Pixel: by the hour, $20, from Upwork, running since 1 December 2026. */
    protected FreeProject $support;

    /** "স্কুলের ওয়েবসাইট" of শাপলা স্কুল: fixed, ৳25,000, direct, running since 10 December 2026. */
    protected FreeProject $schoolSite;

    /** Has the starting role data_entry; works on "Support". */
    protected User $freeStaff;

    protected Membership $freeMember;

    protected function setUpFreelance(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->freeClock('2026-12-23 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        // The steps are read once per process: an earlier test without the seeder must not leave its own.
        StatusFlow::flush();
        ['user' => $this->freeOwner, 'business' => $this->agency] = $this->signInOwner('freelancer');
        $this->agency->forceFill(['name' => 'নকশা আইটি'])->save();
        BusinessBooks::setUp($this->agency);
        $this->freeUserId = (string) $this->freeOwner->getKey();
        $this->freeOwnerMember = CurrentBusiness::membership();
        $this->freeCash = (string) SalesBook::cashAccountId($this->agency);
        $this->freeBank = (string) MoneyAccounts::create($this->agency, 'bank', 'নমুনা ব্যাংক', 'Sample bank', null, $this->freeUserId)->getKey();

        $this->freeStaff = $this->signInStaff($this->agency, 'data_entry');
        $this->freeMember = Membership::withoutGlobalScope('business')->where('business_id', $this->agency->getKey())->where('user_id', $this->freeStaff->getKey())->firstOrFail();
        $this->asFreeOwner();

        $this->bright = $this->freeParty('Bright Pixel LLC');
        (new FreeClient)->forceFill(['business_id' => $this->agency->getKey(), 'party_id' => $this->bright->getKey(), 'country' => 'United States', 'currency' => 'USD', 'email' => 'pay@bright-pixel.example', 'phone' => '+1 555 0100', 'bill_address' => '1 Sample Street, Austin'])->save();
        $this->shapla = $this->freeParty('শাপলা স্কুল', '+8801711445577');

        $this->website = $this->freeProject('Shop website', $this->bright, ['price_minor' => 1000_00, 'source' => 'upwork', 'ends_on' => '2027-01-31']);
        $this->design = Milestones::add($this->website, ['name' => 'Design', 'due_on' => '2026-12-15', 'price_minor' => 400_00], $this->freeUserId);
        $this->design = Milestones::done($this->design, true, '2026-12-15', $this->freeUserId);
        $this->build = Milestones::add($this->website, ['name' => 'Build', 'due_on' => '2027-01-25', 'price_minor' => 600_00], $this->freeUserId);
        $this->support = $this->freeProject('Support', $this->bright, ['kind' => FreeProject::HOURLY, 'hour_minor' => 20_00, 'source' => 'upwork', 'members' => [(string) $this->freeMember->getKey()]]);
        $this->schoolSite = $this->freeProject('স্কুলের ওয়েবসাইট', $this->shapla, ['currency' => 'BDT', 'price_minor' => 25000_00, 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-31']);
    }

    protected function freeClock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** A project that runs, unless $started is false. @param array<string, mixed> $more as Projects::create() */
    protected function freeProject(string $name, Party $client, array $more = [], bool $started = true): FreeProject
    {
        return Projects::create($this->agency, $more + ['name' => $name, 'party_id' => (string) $client->getKey(), 'kind' => FreeProject::FIXED, 'currency' => 'USD', 'starts_on' => '2026-12-01', 'started' => $started], $this->freeUserId);
    }

    /** Hours of a member (the owner when null) on a project; not approved unless asked. */
    protected function freeHours(FreeProject $project, int $minutes, string $day = '2026-12-20', ?Membership $member = null, bool $approved = false, array $more = []): FreeTime
    {
        $time = Time::add($project, $more + ['on_day' => $day, 'minutes' => $minutes, 'words' => 'work', 'membership_id' => (string) ($member ?? $this->freeOwnerMember)->getKey()], $this->freeUserId);
        $approved && Time::approve([$time], true, $this->freeUserId);

        return $time->refresh();
    }

    protected function freeParty(string $name, ?string $mobile = null, string $role = 'customer'): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->agency->getKey()])->save();
        $party->roles()->create(['role_key' => $role]);

        return $party;
    }

    /** Switch a module of the agency on or off, for example M34. */
    protected function freeModule(string $module, bool $on = true): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $this->agency->getKey(), 'module' => $module], ['enabled' => $on]);
        $this->agency->unsetRelations();
    }

    /** @param array<string, mixed> $values keys of config freelance.defaults */
    protected function freeSet(array $values): void
    {
        FreeSettings::save($this->agency, $values);
    }

    /** The member with the role data_entry signs in. */
    protected function asFreeStaff(): User
    {
        return $this->asFreeMember($this->freeStaff);
    }

    /** Somebody new signs in, with a template role: manager, data_entry or viewer. */
    protected function asNewFreeStaff(string $role): User
    {
        return $this->asFreeMember($this->signInStaff($this->agency, $role));
    }

    protected function asFreeOwner(): void
    {
        $this->asFreeMember($this->freeOwner);
    }

    private function asFreeMember(User $user): User
    {
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $this->agency->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($user, $this->agency);

        return $user;
    }

    /** Debits less credits of an account of the agency, of one project or one party when given. */
    protected function freeBalance(string $code, ?FreeProject $project = null, ?string $partyId = null): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->agency->getKey())->where('accounts.code', $code)
            ->when($project, fn ($q) => $q->where('ledger_lines.operation_id', $project->operation_id))->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    /** Debits less credits of one money account (accounts.id). */
    protected function freeAccountBalance(string $accountId): int
    {
        return (int) DB::table('ledger_lines')->where('account_id', $accountId)->sum(DB::raw('debit - credit'));
    }
}
