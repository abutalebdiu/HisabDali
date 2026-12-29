<?php

namespace App\Modules\FactoryGoods\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FactoryBoms\Models\FactoryBom;
use App\Modules\FactoryBoms\Support\Boms;
use App\Modules\FactoryGoods\Support\FactoryBook;
use App\Modules\FactoryGoods\Support\FactoryException;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\FactoryOrders\Support\FactoryRuns;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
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
 * M70 A workshop with granules, colour and wire that makes a bucket out of
 * granules and a handle, and the handle out of wire. The clock stands at 14
 * January 2027, noon in Dhaka. Added by hand (batch 41).
 */
trait FactorySetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    /** @var array<string, string> grain, colour, wire, carton, handle, bucket, mug, scrap => item id */
    protected array $goods = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2027-01-14 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('factory');
        $this->factoryOn($this->business);

        foreach (['grain' => ['raw', 'Grain', 'kg'], 'colour' => ['raw', 'Colour', 'kg'], 'wire' => ['raw', 'Wire', 'foot'], 'scrap' => ['raw', 'Scrap', 'kg'], 'carton' => ['pack', 'Carton', 'piece'], 'handle' => ['part', 'Handle', 'piece'], 'bucket' => ['made', 'Bucket', 'piece', '150'], 'mug' => ['made', 'Mug', 'piece', '40']] as $key => $g) {
            $this->goods[$key] = (string) FactoryBook::add($this->business, ['kind' => $g[0], 'name' => $g[1], 'unit' => $g[2], 'sell_price' => $g[3] ?? null], (string) $this->user->id)->item_id;
        }
    }

    protected function factoryOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M70', 'M09', 'M11', 'M12', 'M41'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    protected function store(): StockLocation
    {
        return Stores::ensureDefault($this->business);
    }

    /** Came into the store, bought before for so many taka in all, with its line in the books. */
    protected function stock(string $key, float $qty, int $taka, string $day = '2027-01-01', ?StockLocation $store = null): void
    {
        $item = Item::query()->withoutGlobalScope('business')->findOrFail($this->goods[$key]);
        StockAccounts::ensureBooks($this->business);
        $source = ['type' => 'test', 'id' => (string) Str::uuid()];
        StockService::move($this->business, [['item' => $item, 'store' => $store ?? $this->store(), 'type' => 'opening', 'qty_base' => (int) round($qty * 1000), 'total_paisa' => $taka * 100]], $source, $day);
        Posting::post(business: $this->business, date: $day, lines: [StockAccounts::stockAccount($this->business, $item) => ['debit' => $taka * 100], '3030' => ['credit' => $taka * 100]], source: $source, memo: 'test', userId: (string) $this->user->id);
    }

    protected function unit(string $key): string
    {
        return (string) DB::table('units')->where('key', $key)->value('id');
    }

    /** @param array<string, array{0: string, 1: string, 2?: string, 3?: string}> $lines material => [quantity, key of the unit, percent lost, words] */
    protected function bom(string $good, string $yield, array $lines): FactoryBom
    {
        return Boms::save($this->business, ['item_id' => $this->goods[$good], 'yield_qty' => $yield, 'note' => 'Secret way', 'lines' => $this->rows($lines)], (string) $this->user->id);
    }

    /** @param array<string, array{0: string, 1: string, 2?: string, 3?: string}> $lines @return list<array<string, ?string>> */
    protected function rows(array $lines): array
    {
        return array_map(fn (array $l, string $k) => ['item_id' => $this->goods[$k], 'qty' => $l[0], 'unit_id' => $this->unit($l[1]), 'loss_pct' => $l[2] ?? null, 'words' => $l[3] ?? null], array_values($lines), array_keys($lines));
    }

    /** @param array<string, mixed> $more */
    protected function order(string $good, float $qty, array $more = []): FactoryOrder
    {
        return Orders::create($this->business, $more + ['form_key' => (string) Str::uuid(), 'item_id' => $this->goods[$good], 'qty' => (int) round($qty * 1000), 'start_on' => '2027-01-14'], (string) $this->user->id);
    }

    /** @param array<string, mixed> $more */
    protected function make(FactoryOrder $order, float $good, float $spoilt = 0, array $more = [], string $day = '2027-01-14'): FactoryRun
    {
        return FactoryRuns::write($order, $more + ['form_key' => (string) Str::uuid(), 'day' => $day, 'good' => (int) round($good * 1000), 'spoilt' => (int) round($spoilt * 1000), 'spoilt_reason' => $spoilt > 0 ? 'burnt' : null], (string) $this->user->id);
    }

    /** What the factory holds: thousandths and paisa. @return array{0: int, 1: int} */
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
        } catch (FactoryException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    /** A helper of this factory with just these rights signs in. @param list<string> $keys */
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(factory_goods|factory_boms|factory_orders|reports|panel)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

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
