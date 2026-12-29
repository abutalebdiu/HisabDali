<?php

namespace App\Modules\BrickDadons\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\BrickDadons\Models\BrickDadon;
use App\Modules\BrickDadons\Models\BrickSardar;
use App\Modules\BrickDadons\Models\BrickSettling;
use App\Modules\BrickDadons\Support\DadonBook;
use App\Modules\BrickDadons\Support\DadonException;
use App\Modules\BrickDadons\Support\Dadons;
use App\Modules\BrickDadons\Support\Sardars;
use App\Modules\BrickDadons\Support\Settling;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Loans\Support\LoanException;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use App\Modules\WorkWages\Support\WageException;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M72.03 A brick kiln without HR, purchases and sales: a season that runs
 * since 1 November 2026, the one before it closed, ৳5,00,000 in cash and two
 * sardars. The clock stands at 14 January 2027, noon in Dhaka. Names
 * invented. Added by hand (batch 42).
 */
trait DadonSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected string $by;

    protected string $cash;

    protected BrickSeason $before;

    protected BrickSeason $season;

    protected BrickSardar $kalam;

    protected BrickSardar $jobbar;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2027-01-14 12:00');
        $this->seed([UnitSeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('brick');
        $this->kilnOn($this->business);
        $this->by = (string) $this->user->id;
        $this->cash = (string) SalesBook::cashAccountId($this->business);
        Posting::post($this->business, '2025-10-01', ['1010' => 500000_00, '3010' => -500000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
        $this->before = Seasons::close(Seasons::create($this->business, ['form_key' => (string) Str::uuid(), 'name' => '2025-26', 'starts_on' => '2025-11-01', 'ends_on' => '2026-05-31', 'note' => null], $this->by), 'over');
        $this->season = Seasons::create($this->business, ['form_key' => (string) Str::uuid(), 'name' => '2026-27', 'starts_on' => '2026-11-01', 'ends_on' => '2027-05-31', 'note' => null], $this->by);
        $this->kalam = $this->sardar('Kalam', ['raw', 'load'], '01711000042');
        $this->jobbar = $this->sardar('Jobbar', ['unload']);
    }

    protected function kilnOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M72', 'M09', 'M34', 'M41'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }

        foreach (['M11', 'M12', 'M79'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => false]);
        }

        $business->refresh();
        $this->freshAccess();
    }

    protected function hr(bool $on): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M79'], ['enabled' => $on]);
        $this->business = $this->business->fresh();
        $this->freshAccess();
    }

    /** One of the staff; HR has to be on. */
    protected function worker(string $name): Party
    {
        return People::add($this->business, ['name' => $name]);
    }

    /** @param list<string> $works */
    protected function sardar(string $name, array $works = ['raw'], ?string $mobile = null): BrickSardar
    {
        return Sardars::save($this->business, null, ['who' => $name, 'who_mobile' => $mobile, 'works' => $works, 'people' => 20, 'from_where' => 'Satkhira', 'note' => null, 'is_active' => true]);
    }

    protected function give(string $partyId, int $taka, string $day = '2026-11-05', ?BrickSeason $season = null, ?string $key = null): BrickDadon
    {
        return Dadons::give($this->business, ['form_key' => $key ?? (string) Str::uuid(), 'operation_id' => (string) ($season ?? $this->season)->operation_id, 'party_id' => $partyId, 'day' => $day, 'paisa' => $taka * 100, 'account_id' => $this->cash, 'words' => null], $this->by);
    }

    /** Work for an agreed sum, reckoned up to today. */
    protected function earn(string $partyId, int $taka, bool $contract = true, bool $reckon = true): void
    {
        Entries::write($this->business, Trades::BRICK, ['party_id' => $partyId, 'contract' => $contract, 'day' => '2027-01-10', 'kind' => 'job', 'source_type' => 'hand', 'source_id' => (string) Str::uuid(), 'operation_id' => (string) $this->season->operation_id, 'amount_paisa' => $taka * 100, 'words' => 'bricks'], $this->by);
        $reckon && $this->reckon($partyId);
    }

    protected function reckon(string $partyId, string $to = '2027-01-14'): void
    {
        $plan = Reckon::plan($this->business, Trades::BRICK, $to, $partyId);
        Reckon::save($this->business, Trades::BRICK, $to, [$partyId => ['seen' => $plan['people'][$partyId]['sum'] ?? 0, 'add' => 0, 'add_words' => null, 'less' => 0, 'less_words' => null]], (string) Str::uuid(), $this->by);
    }

    /** @param array<string, mixed> $more in taka: off, pay, back */
    protected function settle(string $partyId, array $more = [], ?string $key = null): BrickSettling
    {
        $plan = Settling::plan($this->business, $partyId, $this->season);

        return Settling::save($this->business, Party::query()->withoutGlobalScope('business')->findOrFail($partyId), $this->season, $more + [
            'form_key' => $key ?? (string) Str::uuid(), 'day' => '2027-01-14', 'seen' => $plan['seen'], 'off_paisa' => ($more['off'] ?? 0) * 100, 'pay_paisa' => ($more['pay'] ?? 0) * 100, 'account_id' => $this->cash,
            'rest' => 'stay', 'back_paisa' => ($more['back'] ?? 0) * 100, 'back_account_id' => $this->cash, 'sure' => true, 'words' => 'agreed',
        ], $this->by);
    }

    protected function left(string $partyId): int
    {
        return (int) DadonBook::rows($this->business, null, $partyId)->sum('left');
    }

    protected function owed(string $partyId): int
    {
        return WageBook::owedTo((string) $this->business->id, Trades::BRICK, $partyId);
    }

    protected function net(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->value('net');
    }

    protected function refusal(\Closure $do): ?string
    {
        try {
            $do();
        } catch (DadonException|WageException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        } catch (LoanException $e) {
            $this->assertNotSame($e->key, $e->userMessage());

            return $e->key;
        } catch (VoucherException $e) {
            return $e->getMessage();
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(brick_dadons|brick_sardars|work_wages|reports|panel|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }
}
