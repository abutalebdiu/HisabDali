<?php

namespace App\Modules\ColdLots\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Support\ColdLots;
use App\Modules\ColdLots\Support\LotDesk;
use App\Modules\ColdOuts\Models\ColdOut;
use App\Modules\ColdOuts\Support\OutDesk;
use App\Modules\ColdRooms\Models\ColdRoom;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\ColdRooms\Support\ColdException;
use App\Modules\ColdRooms\Support\Seasons;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M61 A cold storage with its modules and books, two rooms and a season with a rent of ৳280 for a sack of 50 kg. The clock stands at 22 December 2026, noon in Dhaka. Added by hand (batch 37). */
trait ColdSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected ColdRoom $one;

    protected ColdRoom $two;

    protected ColdSeason $season;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-22 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('ricemill');
        $this->storageOn($this->business);
        [$this->one, $this->two] = [$this->room('Room 1', 200), $this->room('Room 2', 100)];
        $this->season = Seasons::save($this->business, null, ['name' => 'Season 2026', 'starts_on' => '2026-11-01', 'ends_on' => '2027-01-20'], (string) $this->user->id);
        Seasons::rate($this->business, $this->season, ['goods' => 'Potatoes', 'sack_kilos' => 50, 'rent_paisa' => 28000], (string) $this->user->id);
    }

    protected function storageOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M61', 'M09', 'M34', 'M41'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    protected function room(string $name, ?int $fit, ?Business $of = null): ColdRoom
    {
        $room = new ColdRoom(['name' => $name, 'sacks_fit' => $fit, 'is_active' => true]);
        $room->forceFill(['business_id' => ($of ?? $this->business)->id])->save();

        return $room;
    }

    /** @param array<string, mixed> $more */
    protected function lot(string $farmer, int $sacks, array $more = []): ColdLot
    {
        return LotDesk::take($this->business, $more + ['form_key' => (string) Str::uuid(), 'season_id' => (string) $this->season->id, 'goods' => 'Potatoes', 'sacks' => $sacks, 'sack_kilos' => '50', 'room_id' => (string) $this->one->id, 'in_on' => '2026-12-01'] + (Str::isUuid($farmer) ? ['party_id' => $farmer] : ['party_name' => $farmer]), (string) $this->user->id);
    }

    /** @param array<string, mixed> $more */
    protected function letGo(ColdLot $lot, int $sacks, array $more = [], bool $bills = true): ColdOut
    {
        return OutDesk::letGo($this->business, $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $lot->party_id, 'sacks' => [(string) $lot->id => $sacks], 'out_on' => '2026-12-22', 'pay_all' => true, 'payment_account_id' => $this->account('1010')], (string) $this->user->id, $bills);
    }

    protected function left(ColdLot $lot): int
    {
        return ColdLots::left($lot);
    }

    protected function account(string $code): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    /** Debit less credit of an account (of one person), in taka. */
    protected function net(string $code, ?string $party = null): int
    {
        return intdiv((int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->when($party, fn ($q) => $q->where('l.party_id', $party))->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->value('net'), 100);
    }

    /** All income of the books, in taka. */
    protected function income(): int
    {
        return intdiv((int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.account_type', 'income')->selectRaw('coalesce(sum(l.credit), 0) - coalesce(sum(l.debit), 0) as net')->value('net'), 100);
    }

    protected function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (ColdException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('cold_lots.errors', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** A helper of this storage with just these rights signs in. @param list<string> $keys */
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(cold_lots|cold_rooms|cold_seasons|cold_outs|cold_rents|sack_advances)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says. */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace($this->business->name, '', (string) preg_replace('/<(script|style|nav|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
