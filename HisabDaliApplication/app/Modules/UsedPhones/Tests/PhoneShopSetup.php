<?php

namespace App\Modules\UsedPhones\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\PhoneGoods\Support\PhoneBook;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Serials\Support\Serials;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\UsedPhones\Support\UsedBook;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M63 A phone shop for the tests: call setUpPhones() in setUp(). It is
 * Saturday 26 December 2026, 11:00 in Dhaka. New phones "Nova 9" at ৳15,000
 * (cost ৳12,000), two in the store with IMEIs 1 and 2; covers at ৳200 (cost
 * ৳80), 20 in the store. Names, mobiles and IMEIs are invented (they start
 * with 00). Added by hand (batch 38).
 */
trait PhoneShopSetup
{
    protected Business $shop;

    protected User $owner;

    protected string $by;

    protected string $cash;

    protected Item $nova;

    protected Item $cover;

    protected Party $kamal;

    protected function setUpPhones(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clock('2026-12-26 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->owner, 'business' => $this->shop] = $this->signInOwner('electronics');
        BusinessBooks::setUp($this->shop);

        foreach (['M63', 'M09', 'M11', 'M12', 'M14', 'M41'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $this->shop->getKey(), 'module' => $module], ['enabled' => true]);
        }

        $this->shop->unsetRelations();
        $this->by = (string) $this->owner->getKey();
        $this->cash = (string) SalesBook::cashAccountId($this->shop);
        $this->nova = $this->goods('Nova 9', '15000', '12000', '2');
        PhoneBook::put($this->shop, $this->nova, ['kind' => 'phone', 'brand' => 'Nova', 'model' => '9', 'number_kind' => 'imei', 'warranty_by' => 'none'], $this->by);
        Serials::add($this->shop, $this->nova, [['number' => $this->imei(1)], ['number' => $this->imei(2)]], null, $this->by);
        $this->cover = $this->goods('কভার', '200', '80', '20');
        $this->kamal = $this->person('কামাল হোসেন', '+8801711223344');
    }

    protected function clock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** Fifteen digits with a right check digit, starting 00: nobody's. */
    protected function imei(int $n): string
    {
        $first = '00'.str_pad((string) $n, 12, '0', STR_PAD_LEFT);

        return $first.collect(range(0, 9))->first(fn (int $d) => Serials::imeiOk($first.$d));
    }

    protected function goods(string $name, string $sell, string $buy, string $qty): Item
    {
        return ItemBook::create(['item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', 'electronics')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'piece')->value('id'), 'track_stock' => true, 'buy_price' => $buy, 'sell_price' => $sell, 'opening_qty' => $qty, 'opening_rate' => $buy]);
    }

    protected function person(string $name, ?string $mobile = null): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->shop->getKey()])->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    /** A used phone as the form sends it: Samsung A54 for ৳8,000, all paid, wanted ৳10,000. @return array<string, mixed> */
    protected function used(int $n = 11, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->kamal->getKey(), 'number' => $this->imei($n), 'brand' => 'Samsung', 'model' => 'A54', 'grade' => 'good', 'price' => '8000', 'paid' => '8000', 'account_id' => $this->cash, 'wanted' => '10000'];
    }

    protected function bought(int $n = 11, array $more = []): UsedPhone
    {
        return UsedBook::buy($this->shop, $this->used($n, $more), $this->by);
    }

    /** Debits less credits of an account, of one party when given, in paisa. */
    protected function balance(string $code, ?string $partyId = null): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->shop->getKey())->where('accounts.code', $code)->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    /** Balance of all accounts whose code starts so, in paisa (income is below zero). */
    protected function group(string $start): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->shop->getKey())->where('accounts.code', 'like', $start.'%')->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    protected function booksBalance(): void
    {
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->shop->getKey())->sum(DB::raw('debit - credit')));
    }

    protected function asOwner(): void
    {
        $this->actingAs($this->owner)->withSession([CurrentBusiness::SESSION_KEY => $this->shop->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->owner, $this->shop);
    }

    /** A helper of this shop with just these rights signs in. @param list<string> $keys */
    protected function only(array $keys): User
    {
        $user = $this->signInStaff($this->shop, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->shop->getKey())->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->getKey())->delete();

        foreach ($keys as $key) {
            DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->getKey(), 'permission' => $key]);
        }

        $this->freshAccess();

        return $user;
    }

    /** Opens, no word of these pages is missing, and no whole mobile stands on it. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $html = (string) $page->getContent();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(used_phones|used_papers|sale_plans)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/(href|action|src|for|id|name|formaction)="[^"]*"/', '', $html), $m), $m[0] ?? '');
        $this->assertStringNotContainsString('1711223344', $html);

        return $page;
    }
}
