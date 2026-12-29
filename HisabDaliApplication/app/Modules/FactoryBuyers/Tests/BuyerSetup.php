<?php

namespace App\Modules\FactoryBuyers\Tests;

use App\Modules\BakeOrders\Support\BakeOrderException;
use App\Modules\FactoryBuyers\Models\FactoryBuyerMove;
use App\Modules\FactoryBuyers\Models\FactoryBuyerOrder;
use App\Modules\FactoryBuyers\Support\BuyerBook;
use App\Modules\FactoryBuyers\Support\BuyerException;
use App\Modules\FactoryBuyers\Support\BuyerOrders;
use App\Modules\FactoryGoods\Support\FactoryException;
use App\Modules\FactoryGoods\Tests\FactorySetup;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M70.05 The factory of FactorySetup with 60 buckets in the store, and an order of a shop: 100 buckets at 150 and 50 mugs at 40 = 17000 taka. Added by hand (batch 42). */
trait BuyerSetup
{
    use FactorySetup {
        setUp as setUpFactory;
        clean as cleanFactory;
    }

    protected function setUp(): void
    {
        $this->setUpFactory();
        $this->stock('bucket', 60, 3000);
    }

    protected function by(): string
    {
        return (string) $this->user->id;
    }

    /** @param array<string, mixed> $more */
    protected function buys(array $more = [], ?string $by = null): FactoryBuyerOrder
    {
        return BuyerOrders::make($this->business, $more + ['form_key' => (string) Str::uuid(), 'party_name' => 'Karim Store', 'party_mobile' => '+8801712345678', 'needed_on' => '2027-01-20', 'lines' => [$this->line('bucket', '100', '150'), $this->line('mug', '50', '40')]], $by ?? $this->by());
    }

    /** @return array{item_id: string, qty: string, rate: string} */
    protected function line(string $good, string $qty, string $rate): array
    {
        return ['item_id' => $this->goods[$good], 'qty' => $qty, 'rate' => $rate];
    }

    /** Order line of a good. */
    protected function lineId(FactoryBuyerOrder $order, string $good): string
    {
        return (string) $order->quotation->lines()->where('item_id', $this->goods[$good])->value('id');
    }

    /** @param array<string, string> $goods good => quantity @param array<string, mixed> $more */
    protected function gives(FactoryBuyerOrder $order, array $goods, array $more = [], ?string $by = null): FactoryBuyerMove
    {
        return BuyerOrders::hand($this->business, $order, $more + ['form_key' => (string) Str::uuid(), 'day' => now('Asia/Dhaka')->toDateString(), 'lines' => $this->byLine($order, $goods)], $by ?? $this->by());
    }

    /** @param array<string, string> $goods */
    protected function produces(FactoryBuyerOrder $order, array $goods, ?string $key = null): int
    {
        return BuyerOrders::produce($this->business, $order, ['form_key' => $key ?? (string) Str::uuid(), 'lines' => $this->byLine($order, $goods), 'start_on' => '2027-01-14', 'ready_on' => '2027-01-20'], $this->by());
    }

    /** @param array<string, string> $goods @return array<string, string> */
    protected function byLine(FactoryBuyerOrder $order, array $goods): array
    {
        return array_combine(array_map(fn (string $g) => $this->lineId($order, $g), array_keys($goods)), array_values($goods));
    }

    protected function again(FactoryBuyerOrder $order): FactoryBuyerOrder
    {
        return BuyerOrders::find($this->business, (string) $order->id);
    }

    /** @return array<string, mixed> */
    protected function of(FactoryBuyerOrder $order): array
    {
        return BuyerBook::figures($this->business, collect([$this->again($order)]))[(string) $order->id];
    }

    /** In whole pieces: ordered, given, store, making, still. @return list<int> */
    protected function where(FactoryBuyerOrder $order, string $good): array
    {
        $l = BuyerBook::lines($this->business, $this->again($order))[$this->lineId($order, $good)];

        return array_map(fn (string $k) => intdiv($l[$k], 1000), ['ordered', 'given', 'store', 'making', 'still']);
    }

    /** What a buyer owes in the books (1100), in paisa. */
    protected function owes(FactoryBuyerOrder $order): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', '1100')->where('l.party_id', $order->quotation->party_id)->selectRaw('coalesce(sum(l.debit) - sum(l.credit), 0) as n')->value('n');
    }

    protected function refused(Closure $do): ?string
    {
        try {
            // Inside a transaction, so that a refusal leaves nothing behind as on a page.
            DB::transaction($do);
        } catch (BuyerException|BakeOrderException|QuotationException|SalesException|FactoryException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        } catch (StockException $e) {
            return $e->reason;
        } catch (VoucherException $e) {
            return $e->codeKey;
        }

        return null;
    }

    /** Opens, and no word of these pages is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $this->cleanFactory($page);
        $this->assertSame(0, preg_match('/(?<![\w.\/])(factory_buyers|factory_costs|bake_orders)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }
}
