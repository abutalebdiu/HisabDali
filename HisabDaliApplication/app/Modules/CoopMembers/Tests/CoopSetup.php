<?php

namespace App\Modules\CoopMembers\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\CoopMembers\Support\Members;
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
 * M49 An association for the tests of its parts: call $this->setUpCoop() in
 * setUp(). It is Wednesday 23 December 2026, 11:00 in Dhaka; "নমুনা সঞ্চয়
 * সমিতি" has its books, ৳10,000 of owner's money in cash and five members with the numbers
 * 1 to 5 since 1 November 2026; the owner is signed in. Fee, shares, savings
 * and loans are not set. Names and mobiles are invented. Added by hand (batch 30).
 */
trait CoopSetup
{
    protected Business $coop;

    protected User $coopOwner;

    protected string $coopUserId;

    /** Id of the account "cash". */
    protected string $coopCash;

    /** @var array<int, Party> number => member; 5 has no mobile */
    protected array $members = [];

    protected function setUpCoop(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->coopClock('2026-12-23 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->coopOwner, 'business' => $this->coop] = $this->signInOwner('cooperative');
        $this->coop->forceFill(['name' => 'নমুনা সঞ্চয় সমিতি'])->save();
        BusinessBooks::setUp($this->coop);
        $this->coopUserId = (string) $this->coopOwner->getKey();
        $this->coopCash = (string) SalesBook::cashAccountId($this->coop);
        Posting::post($this->coop, '2026-11-01', ['1010' => ['debit' => 10000_00], '3010' => ['credit' => 10000_00]], $this->coop);

        foreach (['আব্দুল করিম' => '+8801711000501', 'রহিমা বেগম' => '+8801711000502', 'জসিম উদ্দিন' => '+8801711000503', 'সালমা খাতুন' => '+8801711000504', 'নুরুল ইসলাম' => null] as $name => $mobile) {
            $this->members[] = Members::add($this->coop, ['name' => $name, 'mobile' => $mobile, 'since' => '2026-11-01'], $this->coopUserId);
        }

        $this->members = array_combine(range(1, 5), $this->members);
    }

    protected function coopClock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** Debit less credit of an account of the books, of one party when given, in paisa. */
    protected function coopBooks(string $code, ?Party $party = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->coop->getKey())->where('a.code', $code)
            ->when($party !== null, fn ($q) => $q->where('l.party_id', $party->getKey()))->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    /** Somebody else signs in to the association, with a template role, without some of its permissions and with others. @param list<string> $without @param list<string> $with */
    protected function asCoopStaff(string $role = 'data_entry', array $without = [], array $with = []): User
    {
        $user = $this->signInStaff($this->coop, $role);

        if ($without !== [] || $with !== []) {
            $row = Role::query()->withoutGlobalScope('business')->where('business_id', $this->coop->getKey())->where('key', $role)->firstOrFail();
            $row->syncPermissions(array_values(array_unique([...array_diff($row->permissionKeys(), $without), ...$with])));
            $this->freshAccess();
        }

        $this->openBusinessAs($user, $this->coop);

        return $user;
    }

    protected function asCoopOwner(): void
    {
        $this->actingAs($this->coopOwner)->withSession([CurrentBusiness::SESSION_KEY => $this->coop->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->coopOwner, $this->coop);
    }
}
