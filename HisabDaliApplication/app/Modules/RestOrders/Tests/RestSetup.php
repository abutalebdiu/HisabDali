<?php

namespace App\Modules\RestOrders\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestMenu\Models\RestDish;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Models\RestOrderLine;
use App\Modules\RestOrders\Support\OrderException;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestTables\Models\RestTable;
use App\Modules\RestTables\Support\Tables;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * M82.02 A rice hotel: biryani in full (180) and half (100), curry (120) and
 * a bottle of water (20) that does not go to the kitchen, tables 1 to 3. The
 * clock stands at 14 January 2027, noon in Dhaka. Added by hand (batch 46).
 */
trait RestSetup
{
    use RefreshDatabase;
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    /** @var array<string, string> full, half, curry, water => item id */
    protected array $food = [];

    /** @var array<string, RestDish> */
    protected array $dishes = [];

    /** @var array<int, RestTable> 1, 2, 3 */
    protected array $tables = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2027-01-14 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('restaurant');
        BusinessBooks::setUp($this->business);

        foreach (['M82', 'M09', 'M12', 'M14', 'M41'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => $module], ['enabled' => true]);
        }

        $me = (string) $this->user->id;
        $rice = MenuBook::saveSection($this->business, ['name' => 'ভাত', 'kitchen' => true]);
        $drink = MenuBook::saveSection($this->business, ['name' => 'পানীয়', 'kitchen' => false]);
        $this->dishes['biryani'] = MenuBook::add($this->business, ['name' => 'Biryani', 'section_id' => $rice->id, 'kind' => 'cooked', 'unit' => 'plate', 'sizes' => [['size' => 'full', 'share' => '1', 'price' => '180'], ['size' => 'half', 'share' => '0.5', 'price' => '100']]], $me);
        $this->dishes['curry'] = MenuBook::add($this->business, ['name' => 'Curry', 'section_id' => $rice->id, 'kind' => 'cooked', 'unit' => 'plate', 'sizes' => [['size' => 'full', 'share' => '1', 'price' => '120']]], $me);
        $this->dishes['water'] = MenuBook::add($this->business, ['name' => 'Water', 'section_id' => $drink->id, 'kind' => 'bought', 'unit' => 'piece', 'sizes' => [['size' => 'full', 'share' => '1', 'price' => '20']]], $me);
        $this->food = ['full' => $this->itemOf('biryani', 'full'), 'half' => $this->itemOf('biryani', 'half'), 'curry' => $this->itemOf('curry', 'full'), 'water' => $this->itemOf('water', 'full')];

        foreach (Tables::many($this->business, ['from' => '1', 'to' => '3', 'place' => 'নিচতলা', 'seats' => 4], $me) as $i => $table) {
            $this->tables[$i + 1] = $table;
        }
    }

    protected function itemOf(string $dish, string $size): string
    {
        return (string) $this->dishes[$dish]->sizes()->where('size', $size)->value('item_id');
    }

    /** @param array<string, int> $food full => 2 @return list<array{item_id: string, qty: int}> */
    protected function rows(array $food): array
    {
        return array_map(fn (string $k, int $n) => ['item_id' => $this->food[$k], 'qty' => $n], array_keys($food), $food);
    }

    /** @param array<string, int> $food @param array<string, mixed> $more */
    protected function order(array $food = ['full' => 2, 'water' => 1], int $table = 1, array $more = []): RestOrder
    {
        return Orders::open($this->business, $more + ['kind' => 'table', 'table_id' => (string) $this->tables[$table]->id, 'rows' => $this->rows($food)], (string) $this->user->id);
    }

    protected function lineOf(RestOrder $order, string $food): RestOrderLine
    {
        return $order->lines()->where('item_id', $this->food[$food])->firstOrFail();
    }

    protected function off(RestOrder $order, string $food, int $qty, bool $cooked = false): RestOrder
    {
        return Orders::cancelLine($order, $this->lineOf($order, $food), $qty, 'গেস্ট চান না', $cooked, (string) $this->user->id);
    }

    /** A sale of the books; what is on it does not matter here. */
    protected function voucherId(): string
    {
        $account = fn (string $code) => (string) DB::table('accounts')->where('business_id', $this->business->id)->where('code', $code)->value('id');

        return (string) CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2027-01-14', 'lines' => [['account_id' => $account('5130'), 'amount_paisa' => 100]], 'payments' => [['account_id' => $account('1010'), 'amount_paisa' => 100]]], (string) $this->user->id)->getKey();
    }

    /** @return list<array{0: string, 1: int, 2: int}> what a slip says: dish, plates, called off since */
    protected function onSlip(RestSlip $slip): array
    {
        return $slip->fresh('lines')->lines->map(fn ($l) => [$l->name, $l->qty, $l->qty_off])->all();
    }

    protected function refusal(\Closure $do): ?string
    {
        try {
            $do();
        } catch (OrderException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason();
        }

        return null;
    }

    /** A helper of this house with just these rights signs in. @param list<string> $keys last part of service.restaurant.* */
    protected function only(array $keys): User
    {
        $this->signInStaff($this->business, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->id)->delete();

        foreach ($keys as $key) {
            DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->id, 'permission' => 'service.restaurant.'.$key]);
        }

        $this->freshAccess();

        return auth()->user();
    }
}
