<?php

namespace App\Modules\FurnitureOrders\Tests;

use App\Models\BusinessModule;
use App\Modules\FurnitureGoods\Support\FurnitureBook;
use App\Modules\FurnitureGoods\Support\Tallies;
use App\Modules\FurnitureGoods\Tests\FurnitureSetup;
use App\Modules\FurnitureOrders\Support\FurnitureMoney;
use App\Modules\FurnitureOrders\Support\FurnitureOrders;
use App\Modules\Parties\Models\Party;
use App\Modules\SalePlans\Support\SalePlans;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Tests\CountsQueries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M71 A workshop with many quotes, orders, instalments and pieces in the showroom. Added by hand (batch 42). */
class FurnitureManyRowsTest extends TestCase
{
    use CountsQueries;
    use FurnitureSetup;
    use RefreshDatabase;

    private int $n = 0;

    private function rows2(int $times): void
    {
        $by = (string) $this->user->id;
        $this->openBusinessAs($this->user, $this->business);

        for ($i = 0; $i < $times; $i++) {
            $this->n++;
            $party = new Party(['name' => 'Customer '.$this->n]);
            $party->forceFill(['business_id' => $this->business->id])->save();
            $make = fn (array $more = []) => FurnitureOrders::create($this->business, $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $party->id, 'ready_on' => '2027-01-14', 'pieces' => [['what' => 'Bed', 'qty' => 1, 'price_paisa' => 100000]]], $by);
            $make(['quote' => true]);
            $order = $make();
            $ready = $make();
            FurnitureOrders::step($ready, 'ready');
            $done = FurnitureMoney::bill($make(), ['form_key' => (string) Str::uuid(), 'delivered' => true], $by);
            SalePlans::make($this->business, ['form_key' => (string) Str::uuid(), 'sale_id' => (string) $done->voucher_id, 'freq' => 'monthly', 'rows' => [['due_on' => '2027-02-16', 'paisa' => 50000], ['due_on' => '2027-03-16', 'paisa' => 50000]]], $by);
            $who = (string) People::add($this->business, ['name' => 'Maker '.$this->n], $by)->id;
            Entries::write($this->business, 'furniture', ['party_id' => $who, 'day' => '2027-01-14', 'kind' => 'job', 'amount_paisa' => 5000, 'operation_id' => (string) $order->operation_id], $by);
            $this->goods['made'.$this->n] = (string) FurnitureBook::add($this->business, ['kind' => 'made', 'name' => 'Stool '.$this->n], $by)->item_id;
            $this->make('show', ['item_id' => $this->goods['made'.$this->n], 'qty' => 1, 'out' => $this->rows(['plank' => 1])]);
            $this->make('use', ['operation_id' => (string) $order->operation_id, 'out' => $this->rows(['plank' => 1])]);
            Tallies::save($this->business, ['form_key' => (string) Str::uuid(), 'kind' => 'log', 'day' => '2027-01-14', 'item_id' => $this->goods['log'], 'party_id' => null, 'from_words' => 'Yard', 'note' => null, 'rows' => [['length' => '10', 'girth' => '48', 'pieces' => '1']]], $by);
        }
    }

    public function test_lists_of_a_workshop(): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M79'], ['enabled' => true]);
        $this->business = $this->business->fresh();
        $this->asMember($this->user, $this->business);
        $this->stock('plank', 100, 100000);
        $this->rows2(2);
        $this->asksNoMoreWith([
            ...array_map(fn (string $n) => route('panel.furniture_orders.'.$n), ['index', 'quotes', 'ready', 'report', 'create']), route('panel.furniture_orders.report', ['by' => 'what']),
            ...array_map(fn (string $n) => route('panel.furniture_goods.'.$n), ['index', 'showroom', 'measure']), route('panel.furniture_makes.index'), route('panel.furniture_makes.report'), route('panel.furniture_makes.create', ['kind' => 'use']),
            ...array_map(fn (string $n) => route('panel.furniture_wages.'.$n), ['index', 'work', 'attendance', 'reckon', 'report']), route('panel.sale_plans.index'), route('panel.sale_plans.report'), route('panel.sale_plans.create'), route('panel.loans.index'), route('panel.vouchers.index'), route('panel.home'),
        ], fn () => $this->rows2(8));
    }
}
