<?php

namespace App\Modules\VetVaccines\Tests;

use App\Models\Business;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetVaccines\Models\VetVaccine;
use App\Modules\VetVaccines\Support\Vaccines;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M78 A vet clinic with its modules, a store and books. The clock stands at 20 January 2027, noon in Dhaka. Added by hand (batch 45). */
trait VetSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $clinic;

    protected string $by;

    protected function setUpClinic(): void
    {
        Http::preventStrayRequests();
        $this->clockAt('2027-01-20 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->clinic] = $this->owner('vet');
        $this->clinic->forceFill(['name' => 'নমুনা পশু ক্লিনিক'])->save();
        $this->by = (string) $this->user->id;
    }

    /** @param array<string, mixed> $data */
    protected function animal(string $owner = 'করিম মিয়া', array $data = [], ?string $mobile = '01711111111'): VetAnimal
    {
        $old = Party::query()->withoutGlobalScope('business')->where('business_id', $this->clinic->id)->where('name', $owner)->value('id');

        return Animals::save($this->clinic, null, $data + ['species' => 'cow', 'name' => 'লালি', 'form_key' => (string) Str::uuid()] + ($old !== null ? ['party_id' => (string) $old] : ['owner_name' => $owner, 'owner_mobile' => $mobile]), $this->by)->load('party');
    }

    /** A vaccine or a medicine of the clinic with one lot in the store. */
    protected function good(string $name = 'এফএমডি টিকা', string $kind = 'vaccine', string $expires = '2027-06-30', string $qty = '10', string $buy = '80', string $sell = '120', string $lot = 'L1'): FeedGood
    {
        $unit = (string) Unit::query()->where('key', 'piece')->value('id');

        return Goods::create($this->clinic, ['item_type' => 'goods', 'name' => $name, 'category_id' => Goods::categoryId($kind), 'base_unit_id' => $unit, 'buy_price' => $buy, 'sell_price' => $sell, 'track_stock' => true], ['kind' => $kind],
            ['qty' => $qty, 'unit_id' => $unit, 'rate' => $buy, 'date' => '2027-01-01', 'lot_no' => $lot, 'expires_on' => $expires], $this->by);
    }

    /** @param VetAnimal|list<VetAnimal> $animals @param array<string, mixed> $data @return Collection<int, VetVaccine> */
    protected function given(VetAnimal|array $animals, array $data = []): Collection
    {
        return Vaccines::give($this->clinic, $data + ['form_key' => (string) Str::uuid(), 'animals' => array_map(fn (VetAnimal $a) => (string) $a->id, is_array($animals) ? $animals : [$animals]), 'name' => 'এফএমডি', 'given_on' => '2027-01-20'], $this->by);
    }

    /** What a sum on an account is, in paisa (debit less credit). */
    protected function onAccount(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->clinic->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->value('net');
    }
}
