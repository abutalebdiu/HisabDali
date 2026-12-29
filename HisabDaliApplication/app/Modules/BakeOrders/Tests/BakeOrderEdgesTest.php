<?php

namespace App\Modules\BakeOrders\Tests;

use App\Models\Voucher;
use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\BakeOrders\Models\BakeOrderMove;
use App\Modules\BakeOrders\Support\BakeOrders;
use App\Modules\BakeOrders\Support\OrderBook;
use App\Modules\BakeOrders\Support\OrderMoney;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67.03 Goods that come back, papers taken back in every order, odd paisa: found by the review of money. Added by hand (batch 40). */
class BakeOrderEdgesTest extends TestCase
{
    use OrderSetup;
    use RefreshDatabase;

    /** What the page says of an order is what its customer owes in the books. */
    private function assertBooks(BakeOrder ...$orders): void
    {
        $sum = 0;

        foreach ($orders as $o) {
            $of = $this->of($o);
            $sum += $of['billed'] - $of['back'] - $of['paid'];
        }

        $this->assertSame($this->owes($orders[0]), $sum);
    }

    private function back(BakeOrderMove $move, string $key, string $qty, ?string $refund = null): Voucher
    {
        $sale = Voucher::query()->findOrFail($move->voucher_id);
        $line = SalesBook::lines($sale, 'item')->firstWhere('item_id', $this->goods[$key]);

        return SalesService::createReturn($this->business, $sale, ['voucher_date' => now('Asia/Dhaka')->toDateString(), 'return_reason' => 'Too many', 'lines' => [(string) $line->id => ['qty' => $qty]], 'refunds' => $refund === null ? [] : [['account_id' => SalesBook::cashAccountId($this->business), 'amount' => $refund]]], $this->by());
    }

    public function test_goods_of_a_paid_order_come_back_and_his_money_is_seen(): void
    {
        $order = $this->order(['paid' => '8000']);
        $first = $this->hand($order, ['rasgulla' => '100']);
        $this->assertSame([800000, 800000, 0, 600000], array_values(array_intersect_key($this->of($order), ['total' => 1, 'paid' => 1, 'due' => 1, 'free' => 1])));

        // 20 of 100 come back, no money yet: 400 taka of his stand here, and the page says so.
        $this->back($first, 'rasgulla', '20');
        $this->assertSame([760000, 800000, 40000], array_values(array_intersect_key($this->of($order), ['total' => 1, 'paid' => 1, 'over' => 1])));
        $this->assertBooks($order);
        $second = $this->hand($order, ['sandesh' => '10']);
        $this->assertSame([0, 40000, -40000], [$this->of($order)['due'], $this->of($order)['over'], $this->owes($order)]);

        // It is given back from the page of the order, once.
        $this->assertSame('back_over', $this->refused(fn () => OrderMoney::settleLater($this->business, $order, ['form_key' => (string) Str::uuid(), 'back' => '401'], $this->by())));
        $form = ['form_key' => (string) Str::uuid(), 'back' => '300', 'keep' => '100'];
        OrderMoney::settleLater($this->business, $order, $form, $this->by());
        OrderMoney::settleLater($this->business, $order, $form, $this->by());
        $this->assertSame([0, 0, 0, 760000], [$this->owes($order), $this->of($order)['due'], $this->of($order)['over'], $this->of($order)['paid']]);
        $this->assertBooks($order);

        // Then that bill is taken back as well, and handed over again.
        Vouchers::reverse(Voucher::query()->findOrFail($second->voucher_id), 'Wrong goods written', $this->by());
        $this->assertSame([760000, 760000, 600000], array_values(array_intersect_key($this->of($order), ['total' => 1, 'paid' => 1, 'free' => 1])));
        $this->assertBooks($order);
        $this->hand($order, ['sandesh' => '10']);
        $this->assertSame([0, 0, 0], [$this->owes($order), $this->of($order)['due'], $this->of($order)['over']]);
    }

    public function test_goods_that_come_back_with_their_money_leave_nothing_over(): void
    {
        $order = $this->order(['paid' => '8000']);
        $move = $this->hand($order, ['rasgulla' => '100', 'sandesh' => '10']);
        $this->back($move, 'rasgulla', '20', '400');
        $this->assertSame([760000, 760000, 0, 0], array_values(array_intersect_key($this->of($order), ['total' => 1, 'paid' => 1, 'due' => 1, 'over' => 1])));
        $this->assertBooks($order);
    }

    public function test_the_advance_of_one_order_never_pays_another(): void
    {
        $one = $this->order(['paid' => '5000']);
        $two = $this->order(['party_id' => (string) $one->quotation->party_id, 'party_name' => null, 'party_mobile' => null]);
        $this->hand($two, ['rasgulla' => '100', 'sandesh' => '10']);
        $this->assertSame([800000, 300000], [$this->of($two)['due'], $this->of($one)['due']]);
        $this->assertBooks($one, $two);
        // Paid after all is billed: the money is for that bill, not for the other order.
        $this->pay($two, '8000');
        $this->assertSame([0, 300000, 500000], [$this->of($two)['due'], $this->of($one)['due'], $this->of($one)['free']]);
        $this->off($one, ['back' => '2000', 'keep' => '1000']);
        $this->assertSame([200000, 0], [$this->of($one)['over'], $this->of($two)['due']]);
        $this->assertBooks($one, $two);
    }

    public function test_parts_of_kilos_a_discount_and_vat_come_to_what_was_agreed(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->business->getKey(), 'name' => '7.5%', 'percent' => 7.5, 'kind' => 'standard', 'active' => true]);
        $this->business->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => false]] + (array) $this->business->fresh()->settings])->save();
        $order = $this->order(['given_how' => 'take', 'place' => 'Hall road', 'carry' => '333.33', 'discount_type' => 'percent', 'discount_value' => '3.33', 'lines' => [['item_id' => $this->goods['rasgulla'], 'qty' => '99', 'rate' => '19.99'], ['item_id' => $this->goods['sandesh'], 'qty' => '10.333', 'rate' => '601.01']]]);
        $told = $this->of($order)['total'];
        $this->assertGreaterThan(0, (int) $order->quotation->vat_paisa);
        $this->pay($order, number_format($told / 100, 2, '.', ''));
        $this->hand($order, ['rasgulla' => '33', 'sandesh' => '3.333']);
        $this->assertBooks($order);
        $this->hand($order, ['rasgulla' => '33', 'sandesh' => '3.5']);
        $this->hand($order, ['rasgulla' => '33', 'sandesh' => '3.5']);
        $of = $this->of($order);
        // Three bills are rounded on their own: no more than a paisa for each line and bill, and what the page says is what the books say.
        $this->assertLessThanOrEqual(6, abs($of['total'] - $told));
        $this->assertSame($this->owes($order), $of['due'] - $of['over']);
        $this->assertBooks($order);
    }
}
