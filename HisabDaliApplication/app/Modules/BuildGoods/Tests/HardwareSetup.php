<?php

namespace App\Modules\BuildGoods\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Support\BuildBook;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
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

/** M64 A shop of building materials with its modules, a store and books. The clock stands at 26 December 2026, noon in Dhaka. Added by hand (batch 38). */
trait HardwareSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-26 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('hardware');
        $this->hardwareOn($this->business);
    }

    protected function hardwareOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M64', 'M09', 'M11', 'M12', 'M14'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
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

    protected function account(string $code): string
    {
        return (string) Suppliers::accountId($this->business, $code);
    }

    protected function store(): string
    {
        return (string) Stores::ensureDefault($this->business)->id;
    }

    /** @param array<string, mixed> $good @param array<string, mixed> $item */
    protected function good(string $kind, array $good = [], array $item = []): BuildGood
    {
        return BuildBook::create($this->business, $good + ['kind' => $kind], $item, null, $this->by());
    }

    protected function party(string $name = 'করিম কন্ট্রাক্টর', string $role = 'customer', ?string $limit = null): Party
    {
        $party = Party::query()->create(['name' => $name, 'mobile' => '+88017'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT)]);
        $party->roles()->create(['role_key' => $role]);
        $limit === null || $party->forceFill(['credit_limit_paisa' => (int) $limit * 100])->save();

        return $party;
    }

    protected function buy(BuildGood $good, string $qty, string $unit, string $rate, string $day = '2026-12-10', string $pay = 'full'): Voucher
    {
        return PurchaseBook::purchase($this->business, ['voucher_date' => $day, 'pay_mode' => $pay, 'party_id' => $pay === 'none' ? (string) $this->party('নমুনা স্টিল', 'supplier')->id : null, 'lines' => [['item_id' => (string) $good->item_id, 'unit_id' => $this->unit($unit), 'qty' => $qty, 'rate' => $rate]]], $this->by());
    }

    /** @param list<array{0: BuildGood, 1: string, 2: string, 3: string}> $lines good, quantity, unit, price */
    protected function sell(array $lines, ?Party $to = null, string $paid = '0', string $day = '2026-12-12', array $more = []): Voucher
    {
        $total = $paid;

        if ($to === null) {
            $total = (string) array_sum(array_map(fn (array $l) => round((float) $l[1] * (float) $l[3], 2), $lines));
        }

        return SalesService::createSale($this->business, ['voucher_date' => $day, 'party_id' => $to === null ? null : (string) $to->id, 'items' => array_map(fn (array $l) => ['item_id' => (string) $l[0]->item_id, 'qty' => $l[1], 'unit_id' => $this->unit($l[2]), 'rate' => $l[3], 'stock_location_id' => $this->store()], $lines),
            'payments' => (float) $total > 0 ? [['account_id' => $this->account('1010'), 'amount' => $total]] : []] + $more, $this->by())[0];
    }

    /** What stands in the store, in thousandths of the base unit. */
    protected function here(BuildGood $good): string
    {
        return (string) DB::table('stock_balances')->where('item_id', $good->item_id)->value('qty_base');
    }

    /** What an account holds: debit less credit, in paisa; of one party when given. */
    protected function holds(string $code, ?string $party = null): int
    {
        return (int) DB::table('ledger_lines')->where('business_id', $this->business->id)->where('account_id', $this->account($code))->when($party, fn ($q) => $q->where('party_id', $party))->selectRaw('coalesce(sum(debit) - sum(credit), 0) as n')->value('n');
    }

    protected function balanced(): void
    {
        $sum = DB::table('ledger_lines')->where('business_id', $this->business->id)->selectRaw('coalesce(sum(debit), 0) as d, coalesce(sum(credit), 0) as c')->first();
        $this->assertSame((string) $sum->d, (string) $sum->c);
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(price_changes|build_quotes|quotations|build_goods|site_credits|site_deliveries|customer_sites|reports|items|sales|challans|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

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
