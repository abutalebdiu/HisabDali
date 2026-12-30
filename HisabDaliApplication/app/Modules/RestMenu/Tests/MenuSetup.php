<?php

namespace App\Modules\RestMenu\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BakeRecipes\Models\BakeRecipe;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosSale;
use App\Modules\RestMenu\Models\RestDish;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\RestRecipes\Support\DishRecipes;
use App\Modules\RestRecipes\Support\RestHouse;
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
 * M82 A rice hotel: kacchi (full 200, half 110, a half is 0.5), dal (full 30)
 * and cola (bought, 25), with rice, meat and salt as raw material. The clock
 * stands at 20 January 2027, noon in Dhaka. Added by hand (batch 46).
 */
trait MenuSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    /** @var array<string, string> kacchi, kacchi_half, dal, cola, rice, meat, salt => item id */
    protected array $goods = [];

    /** @var array<string, RestDish> */
    protected array $dish = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2027-01-20 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('restaurant');
        $this->kitchenOn($this->business);
        $u = (string) $this->user->id;
        $this->dish['kacchi'] = MenuBook::add($this->business, ['name' => 'Kacchi', 'section_new' => 'Biryani', 'kind' => 'cooked', 'unit' => 'plate', 'sizes' => [['size' => 'full', 'price' => '200'], ['size' => 'half', 'price' => '110', 'share' => '0.5']]], $u);
        $this->dish['dal'] = MenuBook::add($this->business, ['name' => 'Dal', 'section_new' => 'Curry', 'kind' => 'cooked', 'unit' => 'plate', 'sizes' => [['size' => 'full', 'price' => '30']]], $u);
        $this->dish['cola'] = MenuBook::add($this->business, ['name' => 'Cola', 'section_new' => 'Drinks', 'kind' => 'bought', 'unit' => 'piece', 'sizes' => [['size' => 'full', 'price' => '25']]], $u);
        [$this->goods['kacchi'], $this->goods['kacchi_half']] = $this->dish['kacchi']->sizes()->pluck('item_id')->map(strval(...))->all();
        $this->goods['dal'] = (string) $this->dish['dal']->sizes()->value('item_id');
        $this->goods['cola'] = (string) $this->dish['cola']->sizes()->value('item_id');

        foreach (['rice' => 'Rice', 'meat' => 'Meat', 'salt' => 'Salt'] as $key => $name) {
            $this->goods[$key] = (string) DishRecipes::addMaterial($this->business, $name, 'kg')->getKey();
        }
    }

    protected function kitchenOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M82', 'M09', 'M12', 'M14'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    /** Came into the store for so many taka in all, with its line in the books. */
    protected function stock(string $key, float $qty, int $taka, string $day = '2027-01-01'): void
    {
        $item = Item::query()->withoutGlobalScope('business')->findOrFail($this->goods[$key]);
        StockAccounts::ensureBooks($this->business);
        $source = ['type' => 'test', 'id' => (string) Str::uuid()];
        StockService::move($this->business, [['item' => $item, 'store' => Stores::ensureDefault($this->business), 'type' => 'opening', 'qty_base' => (int) round($qty * 1000), 'total_paisa' => $taka * 100]], $source, $day);
        Posting::post(business: $this->business, date: $day, lines: [StockAccounts::stockAccount($this->business, $item) => ['debit' => $taka * 100], '3030' => ['credit' => $taka * 100]], source: $source, memo: 'test', userId: (string) $this->user->id);
    }

    /** @param array<string, array{0: string, 1: string}> $lines material => [quantity, key of the unit] */
    protected function recipe(string $good, string $yield, array $lines): BakeRecipe
    {
        $unit = DB::table('units')->pluck('id', 'key');

        return Recipes::save($this->business, ['item_id' => $this->goods[$good], 'yield_qty' => $yield, 'lines' => array_map(fn (array $l, string $k) => ['item_id' => $this->goods[$k], 'qty' => $l[0], 'unit_id' => $unit[$l[1]]], $lines, array_keys($lines))], (string) $this->user->id, new RestHouse);
    }

    /** A counter bill of these goods at their price, paid in cash. @param array<string, int|float> $plates */
    protected function sell(array $plates): Voucher
    {
        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', array_map(fn ($k) => $this->goods[$k], array_keys($plates)))->get()->keyBy('id');
        $outlet = PosOutlets::forUser($this->business, (string) $this->user->id)->first() ?? PosOutlets::ensureDefault($this->business, (string) $this->user->id);

        return PosSale::create($this->business, $outlet, ['party_id' => null, 'items' => array_map(fn (string $k) => ['item_id' => $this->goods[$k], 'unit_id' => (string) $items[$this->goods[$k]]->base_unit_id, 'qty' => (string) $plates[$k], 'rate' => (string) $items[$this->goods[$k]]->sell_price], array_keys($plates)),
            'payments' => [['account_id' => (string) $outlet->payment_account_id, 'amount' => '0']], 'auto_pay' => true], (string) $this->user->id)['voucher'];
    }

    /** What the house holds: thousandths and paisa. @return array{0: int, 1: int} */
    protected function held(string $key): array
    {
        $row = DB::table('item_costs')->where('business_id', $this->business->id)->where('item_id', $this->goods[$key])->first();

        return $row === null ? [0, 0] : [Num::parse((string) $row->qty_on_hand, Num::QTY), (int) $row->value_paisa];
    }

    protected function net(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->value('net');
    }

    protected function assertBooksHoldTheStock(): void
    {
        $this->assertSame((int) DB::table('item_costs')->where('business_id', $this->business->id)->sum('value_paisa'), $this->net('1200') + $this->net('1210') + $this->net('1220'));
    }

    /** A helper of this house with just these rights signs in. @param list<string> $keys */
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(rest_menu|rest_recipes|bake_recipes|dish_uses|ui|panel)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says. */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace([$this->business->name, '(হাফ)'], '', (string) preg_replace('/<(script|style|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
