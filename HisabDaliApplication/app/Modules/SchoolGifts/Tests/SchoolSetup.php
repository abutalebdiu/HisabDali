<?php

namespace App\Modules\SchoolGifts\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Ledger\Support\Posting;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SchoolCosts\Support\Costs;
use App\Modules\SchoolGifts\Models\SchoolGift;
use App\Modules\SchoolGifts\Support\Gifts;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M73.04, M73.05 A madrasa without HR and ৳50,000 in cash: call $this->setUpSchool() in setUp(). It is Tuesday 29 December 2026, 11:00 in Dhaka. Names are invented. Added by hand (batch 43). */
trait SchoolSetup
{
    protected Business $school;

    protected User $head;

    protected string $by;

    protected string $cash;

    protected function setUpSchool(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-29 11:00', 'Asia/Dhaka')->utc());
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->head, 'business' => $this->school] = $this->signInOwner('school');
        $this->by = (string) $this->head->getKey();
        $this->modules(['M73' => true, 'M41' => true, 'M79' => false]);
        $this->cash = $this->account('1010');
        Posting::post($this->school, '2026-10-01', ['1010' => 50000_00, '3010' => -50000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
    }

    /** @param array<string, bool> $modules */
    protected function modules(array $modules): void
    {
        foreach ($modules as $module => $on) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->school->getKey(), 'module' => $module], ['enabled' => $on]);
        }

        ModuleCatalog::flush();
        ModuleSwitch::flush();
        $this->asHead();
    }

    protected function asHead(): void
    {
        $this->actingAs($this->head)->withSession([CurrentBusiness::SESSION_KEY => $this->school->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->head, $this->school);
    }

    /** Somebody else signs in, with a template role without some of its permissions and with some more. @param list<string> $without @param list<string> $with */
    protected function asStaff(string $role, array $without = [], array $with = []): User
    {
        $user = $this->signInStaff($this->school, $role);
        $row = Role::query()->withoutGlobalScope('business')->where('business_id', $this->school->getKey())->where('key', $role)->firstOrFail();
        $row->syncPermissions(array_values(array_unique([...array_diff($row->permissionKeys(), $without), ...$with])));
        $this->freshAccess();
        $this->openBusinessAs($user, $this->school);

        return $user;
    }

    protected function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->school->getKey())->where('code', $code)->sole()->getKey();
    }

    protected function fund(string $kind = Fund::LILLAH, ?string $name = null): Fund
    {
        return FundBook::add($this->school, ['name' => $name ?? (string) __('funds.kinds.'.$kind, [], 'bn'), 'kind' => $kind], $this->by);
    }

    /** @param array<string, mixed> $more */
    protected function gift(int $taka, array $more = []): SchoolGift
    {
        return Gifts::take($this->school, $more + ['kind' => 'gift', 'who' => 'nameless', 'paisa' => $taka * 100, 'account_id' => $this->cash, 'day' => '2026-12-20', 'fund_id' => '', 'form_key' => (string) Str::uuid()], $this->by);
    }

    /** @param array<string, mixed> $more */
    protected function cost(string $kind, int $taka, array $more = []): \App\Models\Voucher
    {
        return Costs::write($this->school, $more + ['kind' => $kind, 'paisa' => $taka * 100, 'day' => '2026-12-22', 'pay' => 'now', 'account_id' => $this->cash, 'fund_id' => null, 'words' => null, 'form_key' => (string) Str::uuid()], $this->by);
    }

    /** debit - credit of an account code in taka. */
    protected function books(string $code, ?string $partyId = null): int
    {
        return intdiv((int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->school->getKey())->where('a.code', $code)->when($partyId !== null, fn ($q) => $q->where('l.party_id', $partyId))->sum(DB::raw('l.debit - l.credit')), 100);
    }

    /** The page opens and every word of it is there. */
    protected function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        preg_match_all('/\b(funds|school_gifts|school_costs|mosque_pay|mosque_donations|club_foreign|reports|vouchers)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags(preg_replace('/<(script|style).*?<\/\1>/s', '', $page->getContent())), $keys);
        $this->assertSame([], $keys[0]);

        return $page;
    }
}
