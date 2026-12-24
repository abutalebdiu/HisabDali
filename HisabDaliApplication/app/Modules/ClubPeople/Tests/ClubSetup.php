<?php

namespace App\Modules\ClubPeople\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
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
 * M51 A club for the tests of its parts: call $this->setUpClub() in setUp().
 * It is Wednesday 23 December 2026, 11:00 in Dhaka; "নমুনা ক্লাব" (type club)
 * has its books, ৳10,000 of its own money in cash and an empty bank account;
 * the owner is signed in. Nobody is a member or donor yet: clubMember() and
 * clubDonor() write one. Names and mobiles are invented. Added by hand (batch 31).
 */
trait ClubSetup
{
    protected Business $club;

    protected User $clubOwner;

    protected string $clubUserId;

    /** Id of the account "cash". */
    protected string $clubCash;

    /** Id of the account "bank". */
    protected string $clubBank;

    protected function setUpClub(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clubClock('2026-12-23 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->clubOwner, 'business' => $this->club] = $this->signInOwner('club');
        $this->club->forceFill(['name' => 'নমুনা ক্লাব'])->save();
        BusinessBooks::setUp($this->club);
        $this->clubUserId = (string) $this->clubOwner->getKey();
        $this->clubCash = (string) SalesBook::cashAccountId($this->club);
        $this->clubBank = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->club->getKey())->where('code', '1020')->value('id');
        Posting::post($this->club, '2026-11-01', ['1010' => ['debit' => 10000_00], '3010' => ['credit' => 10000_00]], $this->club);
    }

    protected function clubClock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    protected function clubMember(string $name = 'আব্দুল করিম', ?string $mobile = '+8801711000701', string $since = '2026-01-01'): Party
    {
        return People::add($this->club, People::MEMBER, ['name' => $name, 'mobile' => $mobile, 'since' => $since], $this->clubUserId);
    }

    protected function clubDonor(string $name = 'শফিকুর রহমান', ?string $mobile = '+8801711000721'): Party
    {
        return People::add($this->club, People::DONOR, ['name' => $name, 'mobile' => $mobile], $this->clubUserId);
    }

    /** Debit less credit of an account of the books, of one party when given, in paisa. */
    protected function clubBooks(string $code, ?Party $party = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->club->getKey())->where('a.code', $code)
            ->when($party !== null, fn ($q) => $q->where('l.party_id', $party->getKey()))->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    /** Somebody else signs in to the club, with a template role, without some of its permissions and with others. @param list<string> $without @param list<string> $with */
    protected function asClubStaff(string $role = 'data_entry', array $without = [], array $with = []): User
    {
        $user = $this->signInStaff($this->club, $role);

        if ($without !== [] || $with !== []) {
            $row = Role::query()->withoutGlobalScope('business')->where('business_id', $this->club->getKey())->where('key', $role)->firstOrFail();
            $row->syncPermissions(array_values(array_unique([...array_diff($row->permissionKeys(), $without), ...$with])));
            $this->freshAccess();
        }

        $this->openBusinessAs($user, $this->club);

        return $user;
    }

    protected function asClubOwner(): void
    {
        $this->actingAs($this->clubOwner)->withSession([CurrentBusiness::SESSION_KEY => $this->club->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->clubOwner, $this->club);
    }
}
