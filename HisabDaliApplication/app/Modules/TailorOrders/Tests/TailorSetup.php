<?php

namespace App\Modules\TailorOrders\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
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
use App\Modules\Sales\Support\SalesBook;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorMeasures\Support\Garments;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorOrders\Support\OrderMoney;
use App\Modules\TailorOrders\Support\Orders;
use App\Modules\TailorWork\Support\Work;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M62 A shop of clothes with a tailor for the tests: call setUpTailor() in
 * setUp(). It is Saturday 26 December 2026, 11:00 in Dhaka. Panjabi ৳450 (7
 * days), pyjama ৳250 (5 days), shirt without a charge; 40 pieces of cloth in
 * the store, bought at ৳100, sold at ৳150. Names and mobiles are invented.
 * Added by hand (batch 37).
 */
trait TailorSetup
{
    protected Business $shop;

    protected User $owner;

    protected string $by;

    protected string $cash;

    protected TailorGarment $panjabi;

    protected TailorGarment $pyjama;

    protected TailorGarment $shirt;

    protected Item $cloth;

    protected Party $malek;

    protected function setUpTailor(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clock('2026-12-26 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->owner, 'business' => $this->shop] = $this->signInOwner('clothing');
        BusinessBooks::setUp($this->shop);

        foreach (['M62', 'M09', 'M12', 'M14', 'M41'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $this->shop->getKey(), 'module' => $module], ['enabled' => true]);
        }

        $this->shop->unsetRelations();
        $this->by = (string) $this->owner->getKey();
        $this->cash = (string) SalesBook::cashAccountId($this->shop);
        $this->panjabi = $this->garment('পাঞ্জাবি', 'Panjabi', 45000, 7, ['length', 'chest', 'sleeve']);
        $this->pyjama = $this->garment('পায়জামা', 'Pyjama', 25000, 5, ['length', 'waist']);
        $this->shirt = $this->garment('শার্ট', 'Shirt', null, 5, ['length', 'chest']);
        $this->malek = $this->customer('আবদুল মালেক', '+8801711556677');
        $this->cloth = ItemBook::create(['item_type' => 'goods', 'name' => 'থান কাপড়', 'name_en' => 'Cloth', 'category_id' => \App\Models\ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'piece')->value('id'), 'track_stock' => true, 'buy_price' => '100', 'sell_price' => '150', 'opening_qty' => '40', 'opening_rate' => '100']);
    }

    protected function clock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    protected function garment(string $bn, string $en, ?int $wage, int $days, array $places): TailorGarment
    {
        return Garments::save($this->shop, null, ['name_bn' => $bn, 'name_en' => $en, 'wage_paisa' => $wage, 'days' => $days, 'places' => $places], $this->by);
    }

    protected function customer(string $name, ?string $mobile = null): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->shop->getKey()])->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    /** @return array<string, mixed> */
    protected function sew(TailorGarment $garment, int $pieces = 1, array $more = []): array
    {
        return $more + ['garment_id' => (string) $garment->getKey(), 'pieces' => $pieces];
    }

    /** An order of আবদুল মালেক; without $lines two panjabis and a pyjama = ৳1,150, to be delivered on 2 January 2027. */
    protected function order(?array $lines = null, array $more = []): TailorOrder
    {
        return Orders::create($this->shop, $more + ['party_id' => (string) $this->malek->getKey(), 'lines' => $lines ?? [$this->sew($this->panjabi, 2), $this->sew($this->pyjama)], 'form_key' => (string) Str::uuid(), 'own_price' => true, 'own_figures' => true], $this->by);
    }

    /** So many steps on, all pieces or some. @param list<int>|null $numbers */
    protected function steps(TailorOrder $order, int $times = 3, ?array $numbers = null): TailorOrder
    {
        for ($i = 0; $i < $times; $i++) {
            Work::step($order, $order->pieces()->get()->when($numbers, fn ($p) => $p->whereIn('no', $numbers))->mapWithKeys(fn (TailorPiece $p) => [(string) $p->getKey() => $p->step])->all(), $this->by);
        }

        return $order->refresh();
    }

    /** @param list<int>|null $numbers */
    protected function give(TailorOrder $order, ?array $numbers = null, array $data = []): ?\App\Modules\TailorOrders\Models\TailorBill
    {
        return OrderMoney::deliver($order, $order->pieces()->get()->when($numbers, fn ($p) => $p->whereIn('no', $numbers))->map(fn (TailorPiece $p) => (string) $p->getKey())->values()->all(), $data + ['form_key' => (string) Str::uuid()], $this->by);
    }

    /** @return array{0: int, 1: int, 2: int} all, paid, left in taka */
    protected function sums(TailorOrder $order): array
    {
        $m = OrderMoney::figures($order->refresh());

        return [intdiv($m['total'], 100), intdiv($m['paid'], 100), intdiv($m['due'], 100)];
    }

    /** Debits less credits of an account, of one party when given, in paisa. */
    protected function balance(string $code, ?string $partyId = null): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->shop->getKey())->where('accounts.code', $code)->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    /** All income accounts together, as a positive number of paisa. */
    protected function income(): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->shop->getKey())->where('accounts.code', 'like', '4%')->sum(DB::raw('ledger_lines.credit - ledger_lines.debit'));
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

    /** Opens, and no word of these pages is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])tailor_(garments|measures|orders|work|sms)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/(href|action|src|for|id|name|formaction)="[^"]*"/', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }
}
