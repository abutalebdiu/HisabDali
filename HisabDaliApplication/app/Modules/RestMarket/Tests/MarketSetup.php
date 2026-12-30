<?php

namespace App\Modules\RestMarket\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\RestMarket\Models\RestMarket;
use App\Modules\RestMarket\Support\Markets;
use App\Modules\RestMenu\Models\RestDish;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\RestRecipes\Support\RestHouse;
use App\Modules\Stock\Support\Num;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M82.04 A rice hotel without the module of purchases, ৳50,000 in the till, on 20 January 2027 (a Wednesday), noon in Dhaka. Added by hand (batch 46). */
trait MarketSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected string $by;

    protected string $cash;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2027-01-20 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('restaurant');
        $this->by = (string) $this->user->id;
        $this->restaurantOn($this->business);
        $this->cash = $this->account('1010');
    }

    protected function restaurantOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M82' => true, 'M09' => true, 'M12' => true, 'M14' => true, 'M41' => true, 'M11' => false] as $module => $on) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => $on]);
        }

        Posting::post($business, '2027-01-01', ['1010' => 50000_00, '3010' => -50000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
    }

    protected function account(string $code): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    /** What stands on an account in paisa, debit less credit. */
    protected function on(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    /** On hand in thousandths of the smallest unit. */
    protected function held(string $name): int
    {
        $id = $this->item($name)->id;

        return Num::parse((string) (DB::table('item_costs')->where('item_id', $id)->value('qty_on_hand') ?? '0'), Num::QTY);
    }

    protected function item(string $name): Item
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('name', $name)->sole();
    }

    protected function unit(string $key): string
    {
        return (string) Unit::query()->where('key', $key)->value('id');
    }

    /**
     * @param  list<array{0: string, 1: string, 2: int, 3?: string}>  $goods  name, quantity as typed, paisa, key of the unit
     * @param  array<string, mixed>  $more
     */
    protected function market(array $goods, array $more = []): RestMarket
    {
        return Markets::write($this->business, $more + ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash,
            'goods' => array_map(fn (array $g) => ['name' => $g[0], 'qty' => $g[1], 'paisa' => $g[2], 'unit_id' => $this->unit($g[3] ?? 'kg'), 'new' => true], $goods)], $this->by);
    }

    /** @param array<string, array{0: string, 1: string}> $recipe material => quantity and key of its unit, for ten full plates */
    protected function dish(string $name, int $full, ?int $half = null, array $recipe = [], string $kind = 'cooked'): RestDish
    {
        $dish = MenuBook::add($this->business, ['name' => $name, 'section_new' => 'Rice', 'section_id' => DB::table('rest_sections')->where('business_id', $this->business->id)->value('id'), 'kind' => $kind, 'unit' => $kind === 'cooked' ? 'plate' : 'piece',
            'sizes' => array_filter([['size' => 'full', 'share' => '1', 'price' => (string) $full], $half === null ? null : ['size' => 'half', 'share' => '0.5', 'price' => (string) $half]])], $this->by);

        if ($recipe !== []) {
            Recipes::save($this->business, ['item_id' => (string) $dish->sizes()->first()->item_id, 'yield_qty' => '10', 'method' => null, 'lines' => array_map(fn (string $m) => ['item_id' => (string) $this->item($m)->id, 'qty' => $recipe[$m][0], 'unit_id' => $this->unit($recipe[$m][1])], array_keys($recipe))], $this->by, new RestHouse);
        }

        return $dish;
    }

    /** Debit and credit of every entry are the same. */
    protected function booksEven(): void
    {
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->business->id)->selectRaw('sum(debit) - sum(credit) as n')->value('n'));
        $this->assertSame((int) DB::table('item_costs')->where('business_id', $this->business->id)->sum('value_paisa'), $this->on('1200') + $this->on('1210') + $this->on('1220'));
    }

    protected function posted(string $type): int
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('voucher_type', $type)->where('status', 'posted')->count();
    }
}
