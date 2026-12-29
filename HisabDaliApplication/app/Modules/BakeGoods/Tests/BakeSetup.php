<?php

namespace App\Modules\BakeGoods\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\BakeBatches\Support\Batches;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Support\BakeException;
use App\Modules\BakeRecipes\Models\BakeRecipe;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M67 A sweet shop with flour, sugar and milk, and rasgulla (piece) and
 * sandesh (kilo) that it makes. The clock stands at 14 January 2027, noon in
 * Dhaka. Added by hand (batch 40).
 */
trait BakeSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    /** @var array<string, string> flour, sugar, milk, rasgulla, sandesh => item id */
    protected array $goods = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2027-01-14 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('bakery');
        $this->bakeryOn($this->business);

        foreach (['flour' => ['raw', 'Flour', 'kg'], 'sugar' => ['raw', 'Sugar', 'kg'], 'milk' => ['raw', 'Milk', 'litre'], 'rasgulla' => ['made', 'Rasgulla', 'piece', '20', 2], 'sandesh' => ['made', 'Sandesh', 'kg', '600', null]] as $key => $g) {
            $this->goods[$key] = (string) BakeBook::add($this->business, ['kind' => $g[0], 'name' => $g[1], 'unit' => $g[2], 'sell_price' => $g[3] ?? null, 'shelf_days' => $g[4] ?? null], (string) $this->user->id)->item_id;
        }
    }

    /** @param list<string> $more */
    protected function bakeryOn(Business $business, array $more = []): void
    {
        BusinessBooks::setUp($business);

        foreach (['M67', 'M09', 'M11', 'M12', 'M14', ...$more] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    protected function store(): StockLocation
    {
        return Stores::ensureDefault($this->business);
    }

    /** Came into the store, bought before for so many taka in all, with its line in the books. */
    protected function stock(string $key, float $qty, int $taka, string $day = '2027-01-01'): void
    {
        $item = Item::query()->withoutGlobalScope('business')->findOrFail($this->goods[$key]);
        \App\Modules\Stock\Support\StockAccounts::ensureBooks($this->business);
        $source = ['type' => 'test', 'id' => (string) Str::uuid()];
        StockService::move($this->business, [['item' => $item, 'store' => $this->store(), 'type' => 'opening', 'qty_base' => (int) round($qty * 1000), 'total_paisa' => $taka * 100]], $source, $day);
        \App\Modules\Ledger\Support\Posting::post(business: $this->business, date: $day, lines: [StockAccounts::stockAccount($this->business, $item) => ['debit' => $taka * 100], '3030' => ['credit' => $taka * 100]], source: ['type' => 'test', 'id' => $source['id']], memo: 'test', userId: (string) $this->user->id);
    }

    /** @param array<string, array{0: string, 1: string}> $lines material => [quantity, key of the unit] */
    protected function recipe(string $good, string $yield, array $lines): BakeRecipe
    {
        $unit = DB::table('units')->pluck('id', 'key');

        return Recipes::save($this->business, ['item_id' => $this->goods[$good], 'yield_qty' => $yield, 'method' => 'Secret way', 'lines' => array_map(fn (array $l, string $k) => ['item_id' => $this->goods[$k], 'qty' => $l[0], 'unit_id' => $unit[$l[1]]], $lines, array_keys($lines))], (string) $this->user->id);
    }

    /** @param array<string, mixed> $more */
    protected function bake(string $good, float $qty, array $more = [], string $day = '2027-01-14'): BakeBatch
    {
        return Batches::write($this->business, $more + ['form_key' => (string) Str::uuid(), 'item_id' => $this->goods[$good], 'day' => $day, 'qty' => (int) round($qty * 1000)], (string) $this->user->id);
    }

    /** What the shop holds: thousandths and paisa. @return array{0: int, 1: int} */
    protected function held(string $key): array
    {
        $row = DB::table('item_costs')->where('business_id', $this->business->id)->where('item_id', $this->goods[$key])->first();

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
        } catch (BakeException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    /** A helper of this shop with just these rights signs in. @param list<string> $keys */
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(bake_goods|bake_recipes|bake_batches|bake_days|bake_orders|bake_supplies|baker_wages|reports|panel)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says (names are given in English in the tests). */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace($this->business->name, '', (string) preg_replace('/<(script|style|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
