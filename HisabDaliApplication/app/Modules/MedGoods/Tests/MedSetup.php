<?php

namespace App\Modules\MedGoods\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\MedGoods\Support\Medicines;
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

/** M83 A pharmacy with its modules, a store and books. The clock stands at 28 December 2026, noon in Dhaka. Added by hand (batch 46). */
trait MedSetup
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
        [$this->user, $this->business] = $this->owner('pharmacy');
        $this->pharmacyOn($this->business);
    }

    protected function pharmacyOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M83', 'M09', 'M11', 'M12', 'M14', 'M34'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    protected function by(): string
    {
        return (string) $this->user->id;
    }

    protected function unit(string $key): string
    {
        return Medicines::unitId($key);
    }

    /** Tablets by the strip of 10, a box of 10 strips, 2 taka a piece. @param array<string, mixed> $data @param array<string, mixed>|null $opening */
    protected function med(string $brand, array $data = [], ?array $opening = null): MedDetail
    {
        return Medicines::create($this->business, $data + ['brand' => $brand, 'generic' => 'Generic A', 'strength' => '500 mg', 'form' => 'tablet', 'kind' => 'medicine', 'strip_pieces' => 10, 'box_count' => 10, 'sell_piece' => '2'], $opening, $this->by());
    }

    /** Bought for cash, a batch with its day. */
    protected function buy(MedDetail $med, string $qty, string $unit, string $rate, ?string $lot = null, ?string $expires = null, string $day = '2026-12-10'): Voucher
    {
        return PurchaseBook::purchase($this->business, ['voucher_date' => $day, 'pay_mode' => 'full', 'party_id' => null, 'payments' => [['account_id' => (string) Suppliers::accountId($this->business, '1010')]],
            'lines' => [['item_id' => (string) $med->item_id, 'unit_id' => $this->unit($unit), 'qty' => $qty, 'rate' => $rate] + ($lot === null ? [] : ['batch_no' => $lot, 'expiry_date' => $expires])]], $this->by());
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(med_goods|feed_goods|reports|items|ui|pos)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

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
