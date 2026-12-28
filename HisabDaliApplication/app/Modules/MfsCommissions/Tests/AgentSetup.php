<?php

namespace App\Modules\MfsCommissions\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\MfsCommissions\Models\MfsCommissionRate;
use App\Modules\MfsCommissions\Support\RateBook;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsEntries\Support\Entries;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\Floats;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M65 The counter of an agent for the tests: ৳50,000 in the drawer, a bKash
 * and a Nagad float of ৳20,000 each, a Grameenphone balance of ৳5,000. It is
 * Tuesday 29 December 2026, 11:00 in Dhaka. The rates are invented. Added by
 * hand (batch 39).
 */
trait AgentSetup
{
    protected Business $shop;

    protected User $owner;

    protected string $by;

    protected MfsFloat $bkash;

    protected MfsFloat $nagad;

    protected MfsFloat $gp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-29 11:00', 'Asia/Dhaka')->utc());
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->owner, 'business' => $this->shop] = $this->signInOwner('mfs_agent');
        BusinessBooks::setUp($this->shop);

        foreach (['M65', 'M41'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $this->shop->getKey(), 'module' => $module], ['enabled' => true]);
        }

        $this->shop->unsetRelations();
        $this->by = (string) $this->owner->getKey();
        Floats::start($this->shop, [
            ['kind' => 'agent', 'provider' => 'bkash', 'name' => 'বিকাশ এজেন্ট', 'now' => 20000_00], ['kind' => 'agent', 'provider' => 'nagad', 'name' => 'নগদ এজেন্ট', 'now' => 20000_00], ['kind' => 'recharge', 'provider' => 'gp', 'name' => 'জিপি লোড', 'now' => 5000_00],
        ], 50000_00, $this->by);
        [$this->bkash, $this->nagad, $this->gp] = array_map(fn (string $p) => MfsFloat::query()->withoutGlobalScopes()->where('provider', $p)->sole(), ['bkash', 'nagad', 'gp']);
        $this->asOwner();
    }

    protected function rate(MfsFloat $float, string $kind, int $ppm, ?string $way = null, string $from = '2026-01-01'): MfsCommissionRate
    {
        return RateBook::save($this->shop, null, ['float_id' => (string) $float->getKey(), 'kind' => $kind, 'basis' => 'thousand', 'rate_ppm' => $ppm, 'starts_on' => $from, 'way' => $way], $this->by);
    }

    /** @param array<string, mixed> $options */
    protected function entry(MfsFloat $float, string $kind, int $paisa, int $n = 1, array $options = []): MfsEntry
    {
        return Entries::write($this->shop, $float, $kind, $paisa, $n, $options + ['key' => (string) Str::uuid()], $this->by);
    }

    /** Debit less credit of an account of this business, in paisa. */
    protected function balance(string $code): int
    {
        return $this->ledger('accounts.code', $code);
    }

    protected function inFloat(MfsFloat $float): int
    {
        return $this->ledger('accounts.id', (string) $float->account_id);
    }

    private function ledger(string $column, string $value): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->shop->getKey())->where($column, $value)->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    protected function asOwner(): void
    {
        $this->actingAs($this->owner)->withSession([CurrentBusiness::SESSION_KEY => $this->shop->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->owner, $this->shop);
    }

    /** A helper of this counter with just these rights signs in. @param list<string> $keys */
    protected function only(array $keys): User
    {
        $user = $this->signInStaff($this->shop, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->shop->getKey())->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->getKey())->delete();

        foreach ($keys as $key) {
            DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->getKey(), 'permission' => $key]);
        }

        $this->freshAccess();

        return $user;
    }

    /** Opens, no word is missing, and no field asks for anything of a customer. */
    protected function clean(TestResponse $page): TestResponse
    {
        $html = (string) $page->assertOk()->getContent();
        $this->assertSame(0, preg_match('/(?<![\w.\/])mfs_(commissions|commission_rates|recharges|entries|floats|days)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/(href|action|src|for|id|name|formaction)="[^"]*"/', '', $html), $m), $m[0] ?? '');
        $this->assertSame(0, preg_match('/name="[^"]*(mobile|phone|customer|party|note|reason|trx)[^"]*"/', substr($html, (int) strpos($html, '<main')), $m), $m[0] ?? '');

        return $page;
    }
}
