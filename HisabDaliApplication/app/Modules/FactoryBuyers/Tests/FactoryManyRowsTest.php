<?php

namespace App\Modules\FactoryBuyers\Tests;

use App\Models\BusinessModule;
use App\Modules\FactoryCosts\Support\Costs;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Tests\CountsQueries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M70 A factory with many orders, makers and costs. Added by hand (batch 42). */
class FactoryManyRowsTest extends TestCase
{
    use BuyerSetup;
    use CountsQueries;
    use RefreshDatabase;

    private int $n = 0;

    private function rows(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->n++;
            $order = $this->buys(['party_name' => 'Store '.$this->n, 'party_mobile' => null, 'paid' => '100', 'account_id' => null]);
            $this->produces($order, ['mug' => '10']);
            $this->n % 2 === 0 && $this->gives($order, ['bucket' => '2']);
            $who = (string) People::add($this->business, ['name' => 'Maker '.$this->n], $this->by())->id;
            $make = $this->order('mug', 5);
            $this->make($make, 5, 0, ['lines' => [['item_id' => $this->goods['grain'], 'qty' => '1', 'unit_id' => $this->unit('kg')]], 'people' => [['id' => $who, 'step' => 'cut']]]);
            Entries::write($this->business, 'factory', ['party_id' => $who, 'day' => '2027-01-14', 'kind' => 'job', 'amount_paisa' => 5000, 'operation_id' => (string) $make->operation_id], $this->by());
            $this->n % 2 === 0 && Reckon::save($this->business, 'factory', '2027-01-14', [$who => ['seen' => 5000]], (string) Str::uuid(), $this->by());
            Costs::write($this->business, ['form_key' => (string) Str::uuid(), 'kind' => 'repair', 'paisa' => 1000, 'day' => '2027-01-14', 'order' => $make->getKey(), 'pay' => 'owed', 'who' => 'Workshop '.$this->n], $this->by());
        }
    }

    public function test_lists_of_a_factory(): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M79'], ['enabled' => true]);
        $this->business = $this->business->fresh();
        $this->freshAccess();
        $this->stock('grain', 1000, 100000);
        $this->rows(2);
        $this->asksNoMoreWith([
            ...array_map(fn (string $n) => route('panel.factory_buyers.'.$n), ['index', 'due', 'to_make', 'report', 'create']), route('panel.factory_buyers.report', ['by' => 'product']),
            ...array_map(fn (string $n) => route('panel.factory_costs.'.$n), ['index', 'costs', 'create']), route('panel.factory_costs.show', $this->goods['mug']),
            ...array_map(fn (string $n) => route('panel.factory_wages.'.$n), ['index', 'work', 'attendance', 'reckon', 'pay', 'report']), route('panel.factory_orders.index'), route('panel.home'),
        ], fn () => $this->rows(8));
    }
}
