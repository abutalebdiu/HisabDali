<?php

namespace App\Modules\Serials\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\PhoneGoods\Support\PhoneBook;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\Serials;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/** M63 A phone shop with its modules, a store and books. The clock stands at 26 December 2026, noon in Dhaka. Added by hand (batch 38). */
trait PhoneSetup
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
        [$this->user, $this->business] = $this->owner('electronics');
        $this->phonesOn($this->business);
    }

    protected function phonesOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M63', 'M09', 'M11', 'M12', 'M14', 'M34', 'M41'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    /** The n-th invented IMEI with its right check digit. */
    protected static function imei(int $n): string
    {
        $body = '00'.str_pad((string) $n, 12, '0', STR_PAD_LEFT);

        for ($d = 0; $d < 10; $d++) {
            if (Serials::imeiOk($body.$d)) {
                return $body.$d;
            }
        }
    }

    protected function piece(): string
    {
        return (string) Unit::query()->where('key', 'piece')->value('id');
    }

    protected function store(): string
    {
        return (string) Stores::ensureDefault($this->business)->id;
    }

    protected function cash(): string
    {
        return (string) Suppliers::accountId($this->business, '1010');
    }

    /** @param array<string, mixed> $good */
    protected function phone(string $name = 'নমুনা ফোন এ১', array $good = [], string $buy = '10000', string $sell = '12000'): PhoneGood
    {
        return PhoneBook::create($this->business, ['item_type' => 'goods', 'name' => $name, 'category_id' => PhoneBook::categoryId(), 'base_unit_id' => $this->piece(), 'buy_price' => $buy, 'sell_price' => $sell, 'track_stock' => true],
            $good + ['kind' => 'phone', 'brand' => 'নমুনা', 'model' => 'এ১', 'number_kind' => 'imei', 'warranty_by' => 'company', 'warranty_months' => 12], (string) $this->user->id);
    }

    protected function customer(string $name = 'রহিম মিয়া', ?string $mobile = '+8801711223344'): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    protected function buy(PhoneGood $good, int $qty, string $day = '2026-12-10', string $rate = '10000', string $supplier = 'নমুনা ডিলার'): Voucher
    {
        $party = Party::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('name', $supplier)->first() ?? $this->customer($supplier, null);
        Suppliers::ensureRole($party);

        return PurchaseBook::purchase($this->business, ['voucher_date' => $day, 'party_id' => (string) $party->id, 'pay_mode' => 'none', 'lines' => [['item_id' => (string) $good->item_id, 'unit_id' => $this->piece(), 'qty' => (string) $qty, 'rate' => $rate]]], (string) $this->user->id);
    }

    /** Numbers from the n-th on. @return Collection<int, SerialUnit> */
    protected function numbers(PhoneGood $good, ?Voucher $purchase, int $from, int $count): Collection
    {
        return Serials::add($this->business, $good->item, array_map(fn (int $n) => ['number' => self::imei($n)], range($from, $from + $count - 1)), $purchase, (string) $this->user->id);
    }

    /** @param list<string> $serials ids */
    protected function sell(PhoneGood $good, int $qty, array $serials = [], ?Party $to = null, string $day = '2026-12-20', string $rate = '12000', string $origin = 'web', ?string $channel = null): Voucher
    {
        return SalesService::createSale($this->business, ['voucher_date' => $day, 'party_id' => $to?->id, 'items' => [['item_id' => (string) $good->item_id, 'qty' => (string) $qty, 'unit_id' => $this->piece(), 'stock_location_id' => $this->store(), 'rate' => $rate, 'serials' => $serials]],
            'payments' => [['account_id' => $this->cash(), 'amount' => (string) ($qty * (float) $rate)]]], (string) $this->user->id, $origin, $channel)[0];
    }

    /** @return array<string, mixed> the common sale form */
    protected function saleForm(PhoneGood $good, string $qty, string $numbers = '', array $more = []): array
    {
        return $more + ['voucher_date' => '2026-12-26', 'items' => [['item_id' => (string) $good->item_id, 'stock_location_id' => $this->store(), 'qty' => $qty, 'unit_id' => $this->piece(), 'rate' => '12000', 'numbers' => $numbers]], 'payments' => [['account_id' => $this->cash(), 'amount' => (string) (12000 * (int) strtr($qty, ['১' => '1', '২' => '2', '৩' => '3']))]], 'confirm_below_cost' => '1'];
    }

    protected function state(SerialUnit $unit): string
    {
        return (string) $unit->refresh()->state;
    }

    /** Opens, and no word of these pages is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(phone_goods|serials|warranties|warranty_claims|service_centers|reports|items|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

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
