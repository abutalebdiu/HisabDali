<?php

namespace App\Modules\FurnitureOrders\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Support\FurnitureException;
use App\Modules\FurnitureOrders\Support\FurnitureMoney;
use App\Modules\FurnitureOrders\Support\FurnitureOrders;
use App\Modules\FurnitureOrders\Support\OrderBook;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M71.01 A carpenter with a small showroom for the tests: call setUpOrders()
 * in setUp(). It is Saturday 16 January 2027, 11:00 in Dhaka. One customer,
 * হাসান সাহেব. HR is off. Names and mobiles are invented. Added by hand
 * (batch 42).
 */
trait OrderSetup
{
    protected Business $shop;

    protected User $owner;

    protected string $by;

    protected string $cash;

    protected Party $hasan;

    protected function setUpOrders(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clock('2027-01-16 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->owner, 'business' => $this->shop] = $this->signInOwner('furniture');
        BusinessBooks::setUp($this->shop);
        $this->modules(['M71', 'M09', 'M12', 'M14', 'M41']);
        $this->by = (string) $this->owner->getKey();
        $this->cash = (string) SalesBook::cashAccountId($this->shop);
        $this->hasan = $this->customer('হাসান সাহেব', '+8801711555111');
    }

    /** @param list<string> $modules */
    protected function modules(array $modules, bool $on = true): void
    {
        foreach ($modules as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->shop->getKey(), 'module' => $module], ['enabled' => $on]);
        }

        $this->shop->unsetRelations();
    }

    protected function customer(string $name, ?string $mobile = null): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->shop->getKey()])->save();

        return $party;
    }

    protected function clock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka'));
    }

    /** As FurnitureOrders::create() takes it: a bed for ৳40,000 and two chairs of ৳5,000. @param array<string, mixed> $more @return array<string, mixed> */
    protected function typed(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->hasan->getKey(), 'ready_on' => '2027-01-30', 'pieces' => [
            ['what' => 'খাট', 'qty' => 1, 'length' => '84', 'width' => '72', 'unit' => 'inch', 'wood' => 'সেগুন', 'finish' => 'লেকার পালিশ', 'price_paisa' => 4000000], ['what' => 'চেয়ার', 'qty' => 2, 'wood' => 'মেহগনি', 'price_paisa' => 500000]]];
    }

    /** @param array<string, mixed> $more */
    protected function order(array $more = []): FurnitureOrder
    {
        return FurnitureOrders::create($this->shop, $this->typed($more), $this->by);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    protected function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid()];
    }

    /** What a person owes by the books, in paisa; below zero = an advance. */
    protected function owed(?Party $party = null): int
    {
        return SalesBook::receivable((string) $this->shop->getKey(), (string) ($party ?? $this->hasan)->getKey());
    }

    /** Balance of an account, debit less credit, in paisa. */
    protected function balance(string $code): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->shop->getKey())->where('accounts.code', $code)->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    /** What the pages say of all orders is what stands on 1100. */
    protected function assertBooks(): void
    {
        $this->assertSame($this->balance('1100'), OrderBook::onAccounts($this->shop, FurnitureOrders::query($this->shop)->get()));
    }

    /** @return list<int> total, paid, due, over */
    protected function sums(FurnitureOrder $order): array
    {
        $m = FurnitureMoney::figures($order->fresh());

        return [$m['total'], $m['paid'], $m['due'], $m['over']];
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

    protected function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (FurnitureException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** Opens, no word of these pages is missing, and no whole mobile stands on it. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $html = (string) $page->getContent();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(furniture_orders|sale_plans|used_phones|furniture_makes|work_wages)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/(href|action|src|for|id|name|formaction)="[^"]*"/', '', $html), $m), $m[0] ?? '');
        $this->assertStringNotContainsString('1711555111', $html);

        return $page;
    }
}
