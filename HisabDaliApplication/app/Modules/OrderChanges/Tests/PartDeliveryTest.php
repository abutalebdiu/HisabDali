<?php

namespace App\Modules\OrderChanges\Tests;

use App\Modules\Cod\Models\CodRecord;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M17.08, M18.01 The buyer takes a part or gets a lower price at the door: stock, sale, cash and money's place follow. Added by hand (batch 14). */
class PartDeliveryTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup;

    private function inCash(): int
    {
        return (int) DB::table('ledger_lines')->where('account_id', $this->cash)->selectRaw('coalesce(sum(debit) - sum(credit), 0) as s')->value('s');
    }

    public function test_less_at_a_lower_price_with_a_spoiled_part(): void
    {
        $this->visitor();
        $part = $this->sent();
        $line = (string) $part->lines->sole()->id;
        $this->asSeller();
        $url = route('panel.seller_orders.delivered', $part);
        $this->post($url, ['account_id' => $this->cash, 'took' => [$line => '6']])->assertSessionHasErrors();
        $this->post($url, ['account_id' => $this->cash, 'rates' => [$line => '120']])->assertSessionHasErrors();
        $this->post($url, ['account_id' => $this->cash, 'took' => [$line => '0']])->assertSessionHas('error');
        $this->assertSame([SellerOrder::HANDED_OVER, 0], [$part->refresh()->state, $this->inCash()]);

        $this->post($url, ['account_id' => $this->cash, 'took' => [$line => '৩'], 'rates' => [$line => '১০০'], 'spoiled' => [$line => '০.৫']])->assertSessionHasNoErrors()->assertSessionHas('success');
        $part->refresh()->load('lines');
        $this->assertSame([SellerOrder::DELIVERED, 30000, 35000], [$part->state, (int) $part->items_paisa, (int) $part->total_paisa]);
        $this->assertSame([30000, 35000], [(int) $part->sale->total_paisa, $this->inCash()]);
        // 100 kg: 3 sold, 0.5 spoiled, 1.5 back in the store.
        $this->assertSame('96.500', number_format((float) DB::table('stock_balances')->where('item_id', $this->item->id)->sum('qty_base'), 3, '.', ''));
        $record = CodRecords::of($part);
        $this->assertSame([CodRecord::RECEIVED, 35000, [CodRecord::WAITING, CodRecord::RECEIVED]], [$record->state, $record->received_paisa, $record->moves->pluck('to_state')->all()]);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee('৳৩৫০.০০')->assertSee(__('cod.title'));
    }

    public function test_one_line_not_taken_at_all(): void
    {
        $other = $this->makeListing($this->makeItem('মিনিকেট চাল'));
        $this->visitor();
        $this->add('5');
        $this->add('2', $other);
        $order = $this->place(820);
        $part = $order->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'own'], $this->ownerId);
        $gone = $part->refresh()->load('lines')->lines->firstWhere('item_id', $this->item->id);
        $left = $part->lines->firstWhere('item_id', '!=', $this->item->id);
        $part = SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId, ['took' => [(string) $gone->id => 0]]);
        $this->assertSame([(int) $left->amount_paisa, 1], [(int) $part->items_paisa, $part->load('lines')->takenLines()->count()]);
        $this->assertSame([100, 0], $this->stock());
        $this->assertSame((int) $part->total_paisa, $this->inCash());
        $this->get(route('shop.order', $order->number))->assertOk();
    }

    public function test_the_buyer_owes_it_and_pays_later(): void
    {
        $this->visitor();
        $part = $this->sent();
        $this->asSeller();
        $this->post(route('panel.seller_orders.delivered', $part), ['account_id' => 'owes'])->assertSessionHasNoErrors();
        $this->assertSame([CodRecord::OWED, SellerOrder::DUE], [CodRecords::of($part)->state, $part->refresh()->payment_state]);
        $this->post(route('panel.seller_orders.paid', $part), ['account_id' => 'later'])->assertSessionHasErrors('account_id');
        $this->post(route('panel.seller_orders.paid', $part), ['account_id' => $this->cash])->assertSessionHasNoErrors();
        $this->assertSame([CodRecord::RECEIVED, 60000], [CodRecords::of($part)->state, CodRecords::of($part)->received_paisa]);
    }
}
