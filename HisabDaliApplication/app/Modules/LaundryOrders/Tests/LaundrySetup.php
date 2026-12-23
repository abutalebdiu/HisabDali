<?php

namespace App\Modules\LaundryOrders\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryPrices\Models\LaundryGarment;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\LaundryPrices\Support\Catalog;
use App\Modules\LaundryPrices\Support\Prices;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * M43 A laundry for the tests of its parts (L1 to L3): call
 * $this->setUpLaundry() in setUp(). It is Wednesday 23 December 2026, 11:00
 * in Dhaka; the owner is signed in, the business is open, it has books and
 * no VAT. Names and mobiles are invented. Added by hand (batch 27).
 */
trait LaundrySetup
{
    protected Business $laundry;

    protected User $laundryOwner;

    protected string $laundryUserId;

    /** Id of the money account "cash". */
    protected string $laundryCash;

    protected LaundryGarment $shirt;

    protected LaundryGarment $saree;

    protected LaundryGarment $blanket;

    /** By the piece, 2 days. A shirt ৳30. */
    protected LaundryWork $washIron;

    /** By the piece, 3 days. A saree ৳150. */
    protected LaundryWork $dryWash;

    /** By the kilo, 3 days, ৳80. */
    protected LaundryWork $kiloWash;

    /** রাশেদা বেগম, +8801711556677. */
    protected Party $rasheda;

    protected function setUpLaundry(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->laundryClock('2026-12-23 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->laundryOwner, 'business' => $this->laundry] = $this->signInOwner('laundry');
        BusinessBooks::setUp($this->laundry);
        foreach (['M09', 'M12', 'M14'] as $module) {
            $this->laundryModule($module);
        }
        $this->laundryUserId = (string) $this->laundryOwner->getKey();
        $this->laundryCash = (string) SalesBook::cashAccountId($this->laundry);

        $this->shirt = Catalog::saveGarment($this->laundry, null, ['name_bn' => 'শার্ট', 'name_en' => 'Shirt', 'sort' => 1], $this->laundryUserId);
        $this->saree = Catalog::saveGarment($this->laundry, null, ['name_bn' => 'শাড়ি', 'name_en' => 'Saree', 'sort' => 2], $this->laundryUserId);
        $this->blanket = Catalog::saveGarment($this->laundry, null, ['name_bn' => 'কম্বল', 'name_en' => 'Blanket', 'sort' => 3], $this->laundryUserId);
        $this->washIron = Catalog::saveWork($this->laundry, null, ['name_bn' => 'ধোয়া ও ইস্ত্রি', 'name_en' => 'Wash and iron', 'days' => 2, 'sort' => 1], $this->laundryUserId);
        $this->dryWash = Catalog::saveWork($this->laundry, null, ['name_bn' => 'ড্রাই ওয়াশ', 'name_en' => 'Dry wash', 'days' => 3, 'sort' => 2], $this->laundryUserId);
        $this->kiloWash = Catalog::saveWork($this->laundry, null, ['name_bn' => 'কেজি হিসাবে ধোয়া', 'name_en' => 'Wash by the kilo', 'unit' => 'kg', 'days' => 3, 'sort' => 3], $this->laundryUserId);
        Prices::save($this->laundry, [
            (string) $this->washIron->getKey() => [(string) $this->shirt->getKey() => 3000],
            (string) $this->dryWash->getKey() => [(string) $this->saree->getKey() => 15000],
            (string) $this->kiloWash->getKey() => ['' => 8000],
        ]);
        $this->rasheda = $this->laundryCustomer('রাশেদা বেগম', '+8801711556677');
    }

    protected function laundryClock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** Some of a garment with a kind of work. @return array<string, mixed> */
    protected function clothes(LaundryGarment $garment, LaundryWork $work, int $count = 1, array $more = []): array
    {
        return $more + ['garment_id' => (string) $garment->getKey(), 'work_id' => (string) $work->getKey(), 'qty' => (string) $count];
    }

    /** Blankets by weight. @return array<string, mixed> */
    protected function kilos(string $kg, int $pieces = 1, array $more = []): array
    {
        return $more + ['garment_id' => (string) $this->blanket->getKey(), 'work_id' => (string) $this->kiloWash->getKey(), 'qty' => $kg, 'pieces' => $pieces];
    }

    /**
     * An order of রাশেদা; without $lines: 3 shirts and a saree = ৳240, four pieces with the tags <serial>-1 to -4,
     * ready on Friday 25 December.
     *
     * @param  list<array<string, mixed>>|null  $lines
     * @param  array<string, mixed>  $more  as Orders::create()
     */
    protected function laundryOrder(?array $lines = null, array $more = []): LaundryOrder
    {
        return Orders::create($this->laundry, $this->orderData($lines, $more), $this->laundryUserId);
    }

    /** @return array<string, mixed> */
    protected function orderData(?array $lines = null, array $more = []): array
    {
        $who = array_key_exists('party_id', $more) || isset($more['name']) || isset($more['mobile']) ? [] : ['party_id' => (string) $this->rasheda->getKey()];

        return $more + $who + ['lines' => $lines ?? [$this->clothes($this->shirt, $this->washIron, 3), $this->clothes($this->saree, $this->dryWash)], 'due_on' => '2026-12-25', 'key' => (string) Str::uuid(), 'own_price' => true, 'express_seen' => false];
    }

    protected function laundryCustomer(string $name, ?string $mobile = null): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->laundry->getKey()])->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    protected function laundryModule(string $module, bool $on = true): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $this->laundry->getKey(), 'module' => $module], ['enabled' => $on]);
        $this->laundry->unsetRelations();
    }

    /** Somebody else signs in to the laundry, with a template role: manager, data_entry or viewer. */
    protected function asLaundryStaff(string $role = 'data_entry'): User
    {
        $user = $this->signInStaff($this->laundry, $role);
        $this->openBusinessAs($user, $this->laundry);

        return $user;
    }

    protected function asLaundryOwner(): void
    {
        $this->actingAs($this->laundryOwner)->withSession([CurrentBusiness::SESSION_KEY => $this->laundry->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->laundryOwner, $this->laundry);
    }

    /** Debits less credits of an account of the laundry, of one party when given. */
    protected function laundryBalance(string $code, ?string $partyId = null): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->laundry->getKey())->where('accounts.code', $code)
            ->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }
}
