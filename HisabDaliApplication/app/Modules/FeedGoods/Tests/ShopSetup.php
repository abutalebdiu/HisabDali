<?php

namespace App\Modules\FeedGoods\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\CompanyDues\Models\CompanyTerm;
use App\Modules\CompanyDues\Support\Companies;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M60 A feed shop with its modules, a store and books. The clock stands at 22 December 2026, noon in Dhaka. Added by hand (batch 36). */
trait ShopSetup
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
        [$this->user, $this->business] = $this->owner('feed');
        $this->shopOn($this->business);
    }

    protected function shopOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M60', 'M09', 'M11', 'M12', 'M14'] as $module) {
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

    protected function company(string $name = 'সোনালী ফিড', ?int $days = 30): CompanyTerm
    {
        return Companies::add($this->business, ['party_name' => $name, 'pays_in_days' => $days], (string) $this->user->id);
    }

    /** Feed by the kilo with a bag of 50. @param array<string, mixed> $good */
    protected function goods(string $name = 'লেয়ার ফিড', array $good = [], array $item = []): FeedGood
    {
        return Goods::create($this->business, $item + ['item_type' => 'goods', 'name' => $name, 'category_id' => Goods::categoryId($good['kind'] ?? 'feed'), 'base_unit_id' => $this->unit('kg'), 'pack_unit_id' => $this->unit('bag'), 'pack_factor' => '50', 'buy_price' => '60', 'sell_price' => '65', 'track_stock' => true], $good + ['kind' => 'feed'], null, (string) $this->user->id);
    }

    /** Bought on credit: bags of one feed, or $line of its own. @param array<string, mixed> $line @param array<string, mixed> $more */
    protected function buy(string $party, Item|FeedGood $item, string $day, string $bags, string $rate, array $line = [], array $more = []): Voucher
    {
        return PurchaseBook::purchase($this->business, $more + ['voucher_date' => $day, 'party_id' => $party, 'pay_mode' => 'none', 'lines' => [$line + ['item_id' => (string) ($item instanceof FeedGood ? $item->item_id : $item->id), 'unit_id' => $this->unit('bag'), 'qty' => $bags, 'rate' => $rate]]], (string) $this->user->id);
    }

    protected function pay(string $party, string $day, string $taka): Voucher
    {
        return PurchaseBook::payment($this->business, ['party_id' => $party, 'voucher_date' => $day, 'payments' => [['account_id' => $this->account('1010'), 'amount' => $taka]]], (string) $this->user->id);
    }

    /** Bags given back; all of it off what is owed unless $off is told. */
    protected function giveBack(Voucher $purchase, string $day, string $bags, ?string $off = null): Voucher
    {
        $line = $purchase->lines()->where('line_kind', VoucherLine::ITEM)->firstOrFail();

        return PurchaseBook::purchaseReturn($this->business, $purchase, ['voucher_date' => $day, 'reason' => 'নষ্ট বস্তা ফেরত দিলাম', 'lines' => [$line->id => ['qty' => $bags]]] + ($off === null ? [] : ['settle_due' => $off]), (string) $this->user->id);
    }

    /** What the ledger says is owed to a company (2010), below zero when it owes us. */
    protected function owed(string $party): int
    {
        return Suppliers::owed($this->business, $party);
    }

    protected function net(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->value('net');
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(feed_goods|company_dues|dairy_cows|items|lots|expiry_watch|licences)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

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
