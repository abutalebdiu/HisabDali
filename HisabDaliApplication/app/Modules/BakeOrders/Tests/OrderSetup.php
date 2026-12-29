<?php

namespace App\Modules\BakeOrders\Tests;

use App\Modules\BakeGoods\Tests\BakeSetup;
use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\BakeOrders\Models\BakeOrderMove;
use App\Modules\BakeOrders\Support\BakeOrderException;
use App\Modules\BakeOrders\Support\BakeOrders;
use App\Modules\BakeOrders\Support\OrderBook;
use App\Modules\BakeOrders\Support\OrderMoney;
use App\Modules\BakeSupplies\Support\SupplyException;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M67.03 The sweet shop of BakeSetup with 200 rasgulla and 50 kilos of sandesh, and an order: 100 rasgulla and 10 kilos of sandesh = 8000 taka. Added by hand (batch 40). */
trait OrderSetup
{
    use BakeSetup {
        setUp as setUpBakery;
    }

    protected function setUp(): void
    {
        $this->setUpBakery();
        $this->stock('rasgulla', 200, 1600);
        $this->stock('sandesh', 50, 20000);
    }

    protected function by(): string
    {
        return (string) $this->user->id;
    }

    /** @param array<string, mixed> $more */
    protected function order(array $more = [], ?string $by = null): BakeOrder
    {
        return BakeOrders::make($this->business, $more + ['form_key' => (string) Str::uuid(), 'party_name' => 'Karim Uddin', 'party_mobile' => '+8801712345678', 'occasion' => 'wedding', 'needed_on' => '2027-01-15', 'needed_at' => '10:00', 'given_how' => 'fetch',
            'lines' => [['item_id' => $this->goods['rasgulla'], 'qty' => '100', 'rate' => '20'], ['item_id' => $this->goods['sandesh'], 'qty' => '10', 'rate' => '600']]], $by ?? $this->by());
    }

    /** @param array<string, string> $goods key of the good => quantity @param array<string, mixed> $more */
    protected function hand(BakeOrder $order, array $goods, array $more = [], ?string $by = null): BakeOrderMove
    {
        $lines = [];

        foreach (OrderBook::lines(collect([$order]))[(string) $order->id] as $id => $l) {
            $key = array_search($l['item_id'], $this->goods, true);
            isset($goods[$key]) && $lines[$id] = $goods[$key];
        }

        return BakeOrders::hand($this->business, $order, $more + ['form_key' => (string) Str::uuid(), 'day' => now('Asia/Dhaka')->toDateString(), 'lines' => $lines], $by ?? $this->by());
    }

    protected function pay(BakeOrder $order, string $taka): void
    {
        OrderMoney::take($this->business, $order, ['form_key' => (string) Str::uuid(), 'day' => now('Asia/Dhaka')->toDateString(), 'paid' => $taka], $this->by());
    }

    /** @param array<string, mixed> $more */
    protected function off(BakeOrder $order, array $more = []): void
    {
        BakeOrders::callOff($this->business, $order, $more + ['form_key' => (string) Str::uuid(), 'word' => 'not wanted any more'], $this->by());
    }

    /** @return array<string, mixed> */
    protected function of(BakeOrder $order): array
    {
        return OrderBook::figures($this->business, collect([BakeOrders::find($this->business, (string) $order->id)]))[(string) $order->id];
    }

    /** What a customer owes in the books (1100), in paisa. */
    protected function owes(BakeOrder $order): int
    {
        return $this->debt((string) $order->quotation->party_id);
    }

    protected function debt(string $partyId): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', '1100')->where('l.party_id', $partyId)->selectRaw('coalesce(sum(l.debit) - sum(l.credit), 0) as n')->value('n');
    }

    protected function refused(Closure $do): ?string
    {
        try {
            $do();
        } catch (BakeOrderException|SupplyException|QuotationException|SalesException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        } catch (StockException $e) {
            return $e->reason;
        } catch (VoucherException $e) {
            return $e->codeKey;
        }

        return null;
    }
}
