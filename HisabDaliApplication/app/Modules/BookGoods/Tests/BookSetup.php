<?php

namespace App\Modules\BookGoods\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M66 A shop of books and stationery with its modules, a store and books. The clock stands at 28 December 2026, noon in Dhaka. Added by hand (batch 39). */
trait BookSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-28 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('books');
        BusinessBooks::setUp($this->business);

        foreach (['M66', 'M09', 'M11', 'M12', 'M14'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    protected function by(): string
    {
        return (string) $this->user->id;
    }

    protected function unit(string $key): string
    {
        return (string) Unit::query()->where('key', $key)->value('id');
    }

    /** @param array<string, mixed> $good @param array<string, mixed> $item */
    protected function book(string $name, array $good = [], array $item = []): BookGood
    {
        return BookShelf::create($this->business, $item + ['item_type' => 'goods', 'name' => $name, 'category_id' => BookShelf::categoryId(), 'base_unit_id' => $this->unit('piece'), 'buy_price' => '100', 'sell_price' => '150', 'track_stock' => true], $good + ['kind' => 'book'], $this->by());
    }

    protected function buy(BookGood $good, string $qty, string $rate = '100', string $day = '2026-12-10', string $unit = 'piece'): Voucher
    {
        return PurchaseBook::purchase($this->business, ['voucher_date' => $day, 'pay_mode' => 'full', 'party_id' => null, 'payments' => [['account_id' => (string) Suppliers::accountId($this->business, '1010')]], 'lines' => [['item_id' => (string) $good->item_id, 'unit_id' => $this->unit($unit), 'qty' => $qty, 'rate' => $rate]]], $this->by());
    }

    protected function sell(BookGood $good, string $qty, string $rate = '150', string $day = '2026-12-12'): Voucher
    {
        return SalesService::createSale($this->business, ['voucher_date' => $day, 'party_id' => null, 'items' => [['item_id' => (string) $good->item_id, 'qty' => $qty, 'unit_id' => $this->unit('piece'), 'rate' => $rate, 'stock_location_id' => (string) Stores::ensureDefault($this->business)->id]],
            'payments' => [['account_id' => (string) Suppliers::accountId($this->business, '1010'), 'amount' => (string) ((float) $qty * (float) $rate)]]], $this->by())[0];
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(book_goods|small_goods|small_keys|reports|items|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says (names given in English in the test). */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace($this->business->name, '', (string) preg_replace('/<(script|style|nav|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
