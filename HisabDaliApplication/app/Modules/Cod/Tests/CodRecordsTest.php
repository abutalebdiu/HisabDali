<?php

namespace App\Modules\Cod\Tests;

use App\Modules\Cod\Models\CodRecord;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use App\Support\Site\ShopCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M18.01 Who has the money: the buyer, the one who carried the goods, the seller. Added by hand (batch 14). */
class CodRecordsTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup;

    private function byCourier(): SellerOrder
    {
        $this->add('5');
        $part = $this->place(600)->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);

        return SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'courier', 'carrier_name' => 'সুন্দরবন কুরিয়ার', 'carrier_mobile' => '+8801812345678'], $this->ownerId);
    }

    public function test_the_money_goes_from_hand_to_hand_and_the_page_follows(): void
    {
        $this->visitor();
        $part = $this->byCourier();
        $this->assertSame([CodRecord::WAITING, 60000], [CodRecords::of($part)->state, CodRecords::of($part)->amount_paisa]);
        $this->asSeller();
        $url = route('panel.cod_records.index');
        $this->get($url)->assertOk()->assertSee($part->number)->assertViewHas('tab', 'waiting');

        SellerOrders::delivered($this->business, $part, null, $this->ownerId, ['holder' => 'carrier']);
        $this->assertSame(CodRecord::CARRIED, CodRecords::of($part)->state);
        $summary = CodRecords::summary($this->business);
        $this->assertSame([['সুন্দরবন কুরিয়ার', 1, 60000]], $summary['carried']->map(fn ($h) => [$h['name'], $h['n'], $h['paisa']])->all());
        $this->assertSame([0, 0], [$summary['owed']['n'], $summary['waiting']['n']]);
        $this->get($url)->assertOk()->assertViewHas('tab', 'carried')->assertSee('সুন্দরবন কুরিয়ার')->assertSee('৳৬০০.০০')->assertSee('tel:+8801812345678', false);
        $this->get($url.'?tab=carried&q=নেই')->assertOk()->assertViewHas('records', fn ($r) => $r->total() === 0);
        $this->get($url.'?tab=carried&q='.urlencode('সুন্দরবন'))->assertOk()->assertViewHas('records', fn ($r) => $r->total() === 1);

        SellerOrders::paid($this->business, $part->refresh(), $this->cash, $this->ownerId);
        $record = CodRecords::of($part);
        $this->assertSame([CodRecord::RECEIVED, 60000, 3], [$record->state, $record->received_paisa, $record->moves->count()]);
        $this->assertSame($this->cash, (string) $record->moves->last()->account_id);
        $this->assertCount(0, CodRecords::summary($this->business)['carried']);
        $this->get($url.'?tab=received')->assertOk()->assertSee($part->number);
        $this->get($url.'?tab[]=x&q[]=y')->assertStatus(200);
    }

    public function test_goods_that_came_back_leave_no_money(): void
    {
        $this->visitor();
        $part = $this->byCourier();
        SellerOrders::cameBack($this->business, $part, 'বাসায় ছিলেন না', [], $this->ownerId, 'away');
        $this->assertSame([CodRecord::NOTHING, 'away'], [CodRecords::of($part)->state, $part->refresh()->came_back_kind]);
        $this->asSeller();
        $this->get(route('panel.cod_records.index'))->assertOk()->assertSee(__('cod.empty'));
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('cod.now.nothing'));
    }

    public function test_goods_fetched_at_the_shop_are_paid_there(): void
    {
        $this->visitor();
        $this->add('5');
        $part = $this->place(550, ['method' => [(string) ShopCatalog::product($this->listing)['seller_key'] => 'pickup']])->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        SellerOrders::pickedUp($this->business, $part, $this->cash, $this->ownerId);
        $this->assertSame([CodRecord::RECEIVED, 55000], [CodRecords::of($part)->state, CodRecords::of($part)->received_paisa]);
    }

    public function test_only_the_sellers_own_people_see_it(): void
    {
        $this->visitor();
        $part = $this->byCourier();
        $this->signInOwner();
        $this->get(route('panel.cod_records.index'))->assertDontSee($part->number);
    }
}
