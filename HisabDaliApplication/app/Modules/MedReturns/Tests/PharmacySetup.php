<?php

namespace App\Modules\MedReturns\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\CompanyDues\Models\CompanyTerm;
use App\Modules\CompanyDues\Support\Companies;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Lots\Models\Lot;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M83 A pharmacy with its modules, a store and books. The clock stands at 22 December 2026, noon in Dhaka. No medicine here is a real one. Added by hand (batch 46). */
trait PharmacySetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-22 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('pharmacy');
        $this->pharmacyOn($this->business);
    }

    /** @param list<string> $more */
    protected function pharmacyOn(Business $business, array $more = []): void
    {
        BusinessBooks::setUp($business);

        foreach (['M83', 'M09', 'M11', 'M12', 'M14', 'M34', ...$more] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    protected function unit(string $key): string
    {
        return (string) Unit::query()->where('key', $key)->value('id');
    }

    protected function account(string $code): string
    {
        return (string) Suppliers::accountId($this->business, $code);
    }

    protected function company(string $name = 'নমুনা ফার্মা', ?int $days = 30): CompanyTerm
    {
        return Companies::add($this->business, ['party_name' => $name, 'pays_in_days' => $days], (string) $this->user->id);
    }

    /** Tablets by the piece, a strip of ten. @param array<string, mixed> $good @param array<string, mixed> $item */
    protected function medicine(string $name = 'নমুনা ট্যাব ৫০০', array $good = [], array $item = []): Item
    {
        return Goods::create($this->business, $item + ['item_type' => 'goods', 'name' => $name, 'category_id' => Goods::categoryId('medicine'), 'base_unit_id' => $this->unit('piece'), 'pack_unit_id' => $this->unit('strip'), 'pack_factor' => '10', 'buy_price' => '1', 'sell_price' => '1.50', 'track_stock' => true], $good + ['kind' => 'medicine'], null, (string) $this->user->id)->item;
    }

    /** Strips bought on credit with a batch and expiry. @param array<string, mixed> $line @param array<string, mixed> $more */
    protected function buy(string $party, Item $item, string $day, string $strips, string $rate, ?string $batch = null, ?string $expiry = null, array $line = [], array $more = []): Voucher
    {
        return PurchaseBook::purchase($this->business, $more + ['voucher_date' => $day, 'party_id' => $party, 'pay_mode' => 'none', 'lines' => [$line + ['item_id' => (string) $item->id, 'unit_id' => $this->unit('strip'), 'qty' => $strips, 'rate' => $rate, 'batch_no' => $batch, 'expiry_date' => $expiry]]], (string) $this->user->id);
    }

    /** A cash sale: rows of [item, unit key, quantity, price of one, less in taka]. @param list<array{0: Item, 1: string, 2: string, 3: string, 4?: string}> $rows */
    protected function sell(string $day, array $rows, bool $paid = true): Voucher
    {
        $items = array_map(fn (array $r) => ['item_id' => (string) $r[0]->id, 'unit_id' => $this->unit($r[1]), 'qty' => $r[2], 'rate' => $r[3], 'stock_location_id' => $this->store()] + (isset($r[4]) ? ['discount_type' => 'amount', 'discount_value' => $r[4]] : []), $rows);
        $sum = array_sum(array_map(fn (array $r) => Num::mulDiv(Num::parse($r[2], Num::QTY), Num::parse($r[3], 2), 1000) - Num::parse($r[4] ?? '0', 2), $rows));

        return SalesService::createSale($this->business, ['voucher_date' => $day, 'party_id' => $paid ? null : (string) $this->company('নমুনা ক্রেতা '.Str::random(4))->party_id, 'items' => $items, 'payments' => $paid ? [['account_id' => $this->account('1010'), 'amount' => Num::taka($sum)]] : []], (string) $this->user->id)[0];
    }

    protected function lot(string $no): Lot
    {
        return Lot::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('lot_no', $no)->firstOrFail();
    }

    protected function store(): string
    {
        return (string) Stores::ensureDefault($this->business)->getKey();
    }

    protected function net(string $code, ?string $party = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->when($party !== null, fn ($q) => $q->where('l.party_id', $party))->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->value('net');
    }

    /** What the stock is worth in the books. */
    protected function stock(): int
    {
        return array_sum(array_map($this->net(...), ['1200', '1210', '1220', '1230', '1240']));
    }

    /** What the stock is worth by the cost of its goods. */
    protected function worth(): int
    {
        return (int) DB::table('item_costs')->where('business_id', $this->business->id)->sum('value_paisa');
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

    /** Opens, and no word of these pages is missing; nothing of a feed shop or a vet is on it. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $html = (string) $page->getContent();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(feed_goods|med_goods|med_returns|med_report|company_dues|items|lots|expiry_watch|licences)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', $html, $m), $m[0] ?? '');
        $main = strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/su', '', strstr($html, '<h1') ?: $html));
        $this->assertSame(0, preg_match('/.{0,40}(ফিড|খামারি|পশু|বস্তা|\bfeed\b|\bfarmer|\bvet\b|\banimal|\bbags?\b).{0,40}/ui', $main, $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says (names given in English in the test). */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace([$this->business->name, $this->user->name], '', (string) preg_replace('/<(script|style|nav|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
