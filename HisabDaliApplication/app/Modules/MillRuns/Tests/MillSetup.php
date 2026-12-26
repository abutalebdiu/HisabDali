<?php

namespace App\Modules\MillRuns\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\MillRuns\Models\MillGood;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\MillRuns\Support\MillException;
use App\Modules\MillRuns\Support\MillGoods;
use App\Modules\MillRuns\Support\Runs;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\PaddyBuys\Models\PaddyBuy;
use App\Modules\PaddyBuys\Support\PaddyBuys;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Stock\Support\Num;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M61.01 A rice mill with its usual goods and books. The clock stands at 22 December 2026, noon in Dhaka. Added by hand (batch 37). */
trait MillSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    /** @var array<string, string> kind => item id */
    protected array $goods = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-22 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('ricemill');
        $this->millOn($this->business);
        MillGoods::start($this->business, MillGoods::START, null, (string) $this->user->id);
        $this->goods = MillGoods::all($this->business)->mapWithKeys(fn (MillGood $g) => [$g->kind => (string) $g->item_id])->all();
    }

    protected function millOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M61', 'M09', 'M11', 'M12'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    protected function account(string $code): string
    {
        return (string) Suppliers::accountId($this->business, $code);
    }

    /** Paddy paid in full unless told; kilos on the scale, taka of a maund. @param array<string, mixed> $more */
    protected function buy(string $kind, int $kg, int $maundTaka, string $day = '2026-12-10', array $more = []): PaddyBuy
    {
        return PaddyBuys::write($this->business, $more + ['form_key' => (string) Str::uuid(), 'day' => $day, 'item_id' => $this->goods[$kind], 'gross' => $kg * 1000, 'maund_price_paisa' => $maundTaka * 100, 'pay' => 'full', 'account_id' => $this->account('1010')], (string) $this->user->id);
    }

    /** Milled: kilos of paddy, rice and [kind => [kilos, taka of a kilo]]. @param array<string, array{0: int|float, 1: int|float}> $beside @param array<string, mixed> $more */
    protected function mill(int $in, int $rice, array $beside = [], string $day = '2026-12-15', array $more = []): MillRun
    {
        return Runs::write($this->business, $more + ['form_key' => (string) Str::uuid(), 'kind' => 'mill', 'day' => $day, 'item_id' => $this->goods['paddy'], 'qty' => $in * 1000, 'out_item_id' => $this->goods['rice'], 'out_qty' => $rice * 1000,
            'beside' => array_map(fn (array $b, string $kind) => ['item_id' => $this->goods[$kind], 'qty' => (int) round($b[0] * 1000), 'price_paisa' => (int) round($b[1] * 100)], $beside, array_keys($beside))], (string) $this->user->id);
    }

    /** @param array<string, mixed> $more */
    protected function dry(int $in, int $out, string $day = '2026-12-12', array $more = []): MillRun
    {
        return Runs::write($this->business, $more + ['form_key' => (string) Str::uuid(), 'kind' => 'dry', 'day' => $day, 'item_id' => $this->goods['wet_paddy'], 'qty' => $in * 1000, 'out_item_id' => $this->goods['paddy'], 'out_qty' => $out * 1000], (string) $this->user->id);
    }

    /** What the store holds: thousandths of a kilo and paisa. @return array{0: int, 1: int} */
    protected function held(string $kind): array
    {
        $row = DB::table('item_costs')->where('business_id', $this->business->id)->where('item_id', $this->goods[$kind])->first();

        return $row === null ? [0, 0] : [Num::parse((string) $row->qty_on_hand, Num::QTY), (int) $row->value_paisa];
    }

    protected function net(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->value('net');
    }

    /** All that is in the store is what the books say. */
    protected function assertBooksHoldTheStock(): void
    {
        $this->assertSame((int) DB::table('item_costs')->where('business_id', $this->business->id)->sum('value_paisa'), $this->net('1200') + $this->net('1210') + $this->net('1220'));
    }

    protected function refusal(\Closure $do): ?string
    {
        try {
            $do();
        } catch (MillException $e) {
            $this->assertStringNotContainsString('mill_runs.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    /** A helper of this mill with just these rights signs in. @param list<string> $keys */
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(mill_runs|mill_goods|paddy_buys|dairy_cows|coop_savings|reports|livestock_books)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says (names given in English in the test). */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace($this->business->name, '', (string) preg_replace('/<(script|style|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }

    /** All that pays and that makes the names English, for the pages in English. */
    protected function englishNames(): void
    {
        foreach (['wet_paddy' => 'Wet paddy', 'paddy' => 'Paddy', 'rice' => 'Rice', 'bran' => 'Bran', 'broken' => 'Broken', 'husk' => 'Husk'] as $kind => $name) {
            DB::table('items')->where('id', $this->goods[$kind])->update(['name' => $name]);
        }
    }
}
