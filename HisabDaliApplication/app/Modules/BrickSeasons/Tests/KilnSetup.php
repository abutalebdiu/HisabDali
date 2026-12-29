<?php

namespace App\Modules\BrickSeasons\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\BrickDadons\Support\Sardars;
use App\Modules\BrickSeasons\Models\BrickLot;
use App\Modules\BrickSeasons\Models\BrickRaw;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\BrickException;
use App\Modules\BrickSeasons\Support\KilnWork;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use App\Modules\WorkWages\Support\WageException;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M72 A brick kiln without HR, purchases and sales. The clock stands at 16 January 2027, noon in Dhaka. Added by hand (batch 42). */
trait KilnSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2027-01-16 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('brick');
        $this->modulesOn(['M72', 'M09', 'M34', 'M41']);
        BusinessBooks::setUp($this->business);
    }

    /** @param list<string> $modules */
    protected function modulesOn(array $modules, ?Business $business = null): void
    {
        foreach ($modules as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => ($business ?? $this->business)->id, 'module' => $module], ['enabled' => true]);
        }

        ModuleCatalog::flush();
    }

    /** @param array<string, mixed> $more */
    protected function season(string $name = '2026-27', string $from = '2026-11-01', array $more = []): BrickSeason
    {
        return Seasons::create($this->business, $more + ['form_key' => (string) Str::uuid(), 'name' => $name, 'starts_on' => $from, 'ends_on' => null, 'note' => null], (string) $this->user->id);
    }

    /** @return string party id */
    protected function sardar(string $name = 'Sardar One'): string
    {
        return (string) Sardars::save($this->business, null, ['who' => $name, 'works' => ['raw'], 'is_active' => true])->party_id;
    }

    /** @param array<string, mixed> $more */
    protected function raw(BrickSeason $s, int $qty, array $more = []): BrickRaw
    {
        return KilnWork::made($s, $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-10', 'qty' => $qty], (string) $this->user->id);
    }

    /** @param array<string, mixed> $more */
    protected function load(BrickSeason $s, int $qty, array $more = []): BrickLot
    {
        return KilnWork::load($s, $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-11', 'qty' => $qty], (string) $this->user->id);
    }

    /** Money in the box, so that costs can be paid. */
    protected function cashIn(int $taka = 1000000): void
    {
        Posting::post($this->business, '2026-10-01', ['1010' => $taka * 100, '3010' => -$taka * 100], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
    }

    protected function cash(): string
    {
        return (string) DB::table('accounts')->where('business_id', $this->business->id)->where('code', '1010')->value('id');
    }

    protected function net(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->value('net');
    }

    protected function refusal(\Closure $do): ?string
    {
        try {
            $do();
        } catch (BrickException|WageException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    /** A helper of this kiln with just these rights signs in. @param list<string> $keys */
    protected function only(array $keys): void
    {
        $this->signInStaff($this->business, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->id)->delete();

        foreach ($keys as $key) {
            DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->id, 'permission' => $key]);
        }

        $this->freshAccess();
    }

    /** Opens, and no word of these pages is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(brick_seasons|brick_costs|reports|panel)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says (names are given in English in the tests). */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace([$this->business->name, $this->user->name], '', (string) preg_replace('/<(script|style|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
