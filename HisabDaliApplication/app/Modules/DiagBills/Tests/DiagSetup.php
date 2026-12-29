<?php

namespace App\Modules\DiagBills\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M77 A diagnostic centre for the tests of all its parts: $this->setUpCentre()
 * in setUp(). It is Wednesday 20 January 2027, 11:00 in Dhaka, both gates are
 * shut. Tests and sums are invented. Added by hand (batch 45).
 */
trait DiagSetup
{
    protected Business $centre;

    protected User $boss;

    protected function setUpCentre(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-20 11:00', 'Asia/Dhaka')->utc());
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->boss, 'business' => $this->centre] = $this->signInOwner('diagnostic');
    }

    protected function by(): string
    {
        return (string) $this->boss->getKey();
    }

    protected function diagTest(string $name = 'নমুনা রক্ত', int $taka = 400, string $kind = 'blood', ?int $hours = null, string $from = '2027-01-01'): DiagTest
    {
        return Tests::save($this->centre, null, ['name' => $name, 'kind' => $kind, 'hours' => $hours, 'price_paisa' => $taka * 100, 'starts_on' => $from], $this->by());
    }

    protected function till(string $code = '1010'): string
    {
        return (string) SystemAccounts::ensure($this->centre, $code)->getKey();
    }

    /** @param list<DiagTest> $tests @param array<string, mixed> $more as Bills::write() */
    protected function bill(array $tests, array $more = [], bool $mayLess = true): DiagBill
    {
        return Bills::write($this->centre, $more + ['tests' => array_map(fn (DiagTest $t) => (string) $t->getKey(), $tests), 'form_key' => $this->key()], $this->by(), $mayLess);
    }

    protected function key(): string
    {
        return (string) Str::uuid();
    }

    /** credit - debit of an account in the ledger, in taka */
    protected function ledger(string $code): float
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->centre->getKey())->where('a.code', $code)->selectRaw('coalesce(sum(l.credit) - sum(l.debit), 0) as n')->value('n') / 100;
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
        $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/@-])(diag_[a-z_]+|chamber_[a-z_]+|ui|panel|reports)\.[a-z_.]+(?![\w(\/])/', strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $page->getContent())));

        return $page;
    }
}
