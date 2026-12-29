<?php

namespace App\Modules\DiagReferrers\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagReady\Support\Ready;
use App\Modules\DiagReferrers\Models\DiagReferrer;
use App\Modules\DiagReferrers\Support\ReferralGates;
use App\Modules\DiagReferrers\Support\Referrers;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M77.03, M77.04 A diagnostic centre for the tests: $this->setUpCentre() in setUp(). It is Tuesday 12 January 2027, 18:00 in Dhaka, all gates are shut. Names and sums are invented. Added by hand (batch 45). */
trait CentreSetup
{
    protected Business $centre;

    protected User $owner;

    protected function setUpCentre(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-12 18:00', 'Asia/Dhaka')->utc());
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->owner, 'business' => $this->centre] = $this->signInOwner('diagnostic');
    }

    protected function by(): string
    {
        return (string) $this->owner->getKey();
    }

    protected function test(string $name, int $taka, string $kind = 'blood'): DiagTest
    {
        return Tests::save($this->centre, null, ['name' => $name, 'kind' => $kind, 'price_paisa' => $taka * 100, 'starts_on' => '2026-12-01'], $this->by());
    }

    protected function doctor(string $name = 'ডা. নমুনা এক', ?string $mobile = null): DiagReferrer
    {
        return Referrers::save($this->centre, null, ['party_name' => $name, 'party_mobile' => $mobile], $this->by());
    }

    /** @param list<DiagTest> $tests @param array<string, mixed> $more */
    protected function bill(array $tests, array $more = []): DiagBill
    {
        return Bills::write($this->centre, $more + ['tests' => array_map(fn (DiagTest $t) => (string) $t->getKey(), $tests), 'day' => '2027-01-12', 'whole' => true, 'account_id' => $this->till(), 'form_key' => (string) Str::uuid()], $this->by(), true);
    }

    /** All papers ready. */
    protected function ready(DiagBill $bill): DiagBill
    {
        return Ready::mark($this->centre, $bill, null, $this->by());
    }

    protected function openFees(string $on = '2027-01-01'): void
    {
        $admin = $this->signInAdmin();
        ReferralGates::open(['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => $on, 'words' => 'নমুনা মত, পরীক্ষার জন্য লেখা।'], $admin);
        $this->asOwner();
    }

    protected function asOwner(): void
    {
        auth()->guard('admin')->forgetUser();
        $this->actingAs($this->owner, 'web')->withSession([CurrentBusiness::SESSION_KEY => (string) $this->centre->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->owner, $this->centre);
    }

    protected function till(string $code = '1010'): string
    {
        return (string) SystemAccounts::ensure($this->centre, $code)->getKey();
    }

    /** credit - debit of an account in the ledger, in paisa */
    protected function ledger(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->centre->getKey())->where('a.code', $code)->selectRaw('coalesce(sum(l.credit) - sum(l.debit), 0) as n')->value('n');
    }

    /** @param list<string> $without @param list<string> $with */
    protected function asCentreStaff(string $role = 'data_entry', array $without = [], array $with = []): User
    {
        $user = $this->signInStaff($this->centre, $role);
        $row = Role::query()->withoutGlobalScope('business')->where('business_id', $this->centre->getKey())->where('key', $role)->firstOrFail();
        $row->syncPermissions(array_values(array_unique([...array_diff($row->permissionKeys(), $without), ...$with])));
        $this->freshAccess();
        $this->openBusinessAs($user, $this->centre);

        return $user;
    }

    /** Opens, and no word is missing. */
    protected function whole(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/@-])(diag_[a-z_]+|ui|panel)\.[a-z_.]+(?![\w(\/])/', strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $page->getContent())));

        return $page;
    }

    protected function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (\Throwable $e) {
            $got = $e->reason ?? $e->codeKey ?? throw $e;
            $this->assertSame($reason, $got);
            $this->assertStringNotContainsString('.errors.', method_exists($e, 'userMessage') ? $e->userMessage() : $e->getMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }
}
