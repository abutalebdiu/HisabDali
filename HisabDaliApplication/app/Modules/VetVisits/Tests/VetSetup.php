<?php

namespace App\Modules\VetVisits\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetFees\Models\VetFee;
use App\Modules\VetFees\Support\VetFees;
use App\Modules\VetVisits\Models\VetVisit;
use App\Modules\VetVisits\Support\Visits;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M78 A vet clinic for tests: $this->setUpVet() in setUp(). It is Tuesday 12
 * January 2027, 11:00 in Dhaka. Names, sums and medicines are invented.
 * Added by hand (batch 45).
 */
trait VetSetup
{
    protected Business $clinic;

    protected User $vet;

    protected function setUpVet(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-12 11:00', 'Asia/Dhaka')->utc());
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->vet, 'business' => $this->clinic] = $this->signInOwner('vet');
        BusinessBooks::setUp($this->clinic);
    }

    /** A medicine of the clinic with so many bottles in the store, bought at 60 and sold at 100. */
    protected function medicine(string $name = 'নমুনা ওষুধ', int $qty = 10, ?string $expires = '2027-06-30', ?string $sell = '100', string $kind = 'medicine'): Item
    {
        $piece = (string) Unit::query()->where('key', 'piece')->value('id');

        return Goods::create($this->clinic, ['item_type' => 'goods', 'name' => $name, 'category_id' => Goods::categoryId($kind), 'base_unit_id' => $piece, 'buy_price' => '60', 'sell_price' => $sell, 'track_stock' => true], ['kind' => $kind],
            ['qty' => (string) $qty, 'unit_id' => $piece, 'rate' => '60', 'date' => '2027-01-01', 'lot_no' => 'L1-'.Str::random(4), 'expires_on' => $expires], $this->by())->item;
    }

    protected function inStore(Item $item): float
    {
        return (float) DB::table('stock_balances')->where('item_id', $item->getKey())->sum('qty_base');
    }

    protected function by(): string
    {
        return (string) $this->vet->getKey();
    }

    /** @param array<string, mixed> $more */
    protected function animal(string $owner = 'রহিম মিয়া', array $more = []): VetAnimal
    {
        $party = DB::table('parties')->where('business_id', $this->clinic->getKey())->where('name', $owner)->value('id');

        return Animals::save($this->clinic, null, $more + ['form_key' => (string) Str::uuid(), 'party_id' => $party, 'owner_name' => $owner, 'owner_mobile' => null, 'species' => 'cow', 'count' => 1], $this->by());
    }

    /** @param array<string, mixed> $more */
    protected function fee(string $kind, int $taka, array $more = []): VetFee
    {
        return VetFees::save($this->clinic, null, $more + ['kind' => $kind, 'amount_paisa' => $taka * 100, 'starts_on' => '2027-01-01', 'within_days' => $kind === 'again' ? 7 : null], $this->by());
    }

    /** @param VetAnimal|list<VetAnimal> $animals @param array<string, mixed> $more */
    protected function visit(VetAnimal|array $animals, array $more = []): VetVisit
    {
        return Visits::save($this->clinic, null, $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-12', 'place' => 'clinic', 'animals' => array_map(fn (VetAnimal $a) => (string) $a->getKey(), is_array($animals) ? $animals : [$animals])], $this->by());
    }

    protected function till(string $code = '1010'): string
    {
        return (string) SystemAccounts::ensure($this->clinic, $code)->getKey();
    }

    /** credit - debit of an account in the ledger, in taka */
    protected function ledger(string $code): float
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->clinic->getKey())->where('a.code', $code)->selectRaw('coalesce(sum(l.credit) - sum(l.debit), 0) as n')->value('n') / 100;
    }

    /** @param list<string> $without @param list<string> $with */
    protected function asVetStaff(string $role = 'data_entry', array $without = [], array $with = []): User
    {
        $user = $this->signInStaff($this->clinic, $role);
        $row = Role::query()->withoutGlobalScope('business')->where('business_id', $this->clinic->getKey())->where('key', $role)->firstOrFail();
        $row->syncPermissions(array_values(array_unique([...array_diff($row->permissionKeys(), $without), ...$with])));
        $this->freshAccess();
        $this->openBusinessAs($user, $this->clinic);

        return $user;
    }

    /** Opens, and no word is missing. */
    protected function whole(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/@-])(vet_[a-z_]+|ui|panel)\.[a-z_.]+(?![\w(\/])/', strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $page->getContent())));

        return $page;
    }
}
