<?php

namespace App\Modules\SchoolOrders\Tests;

use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Tests\BookSetup;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\SchoolOrders\Models\BookList;
use App\Modules\SchoolOrders\Models\School;
use App\Modules\SchoolOrders\Models\SchoolOrder;
use App\Modules\SchoolOrders\Models\SchoolOrderMove;
use App\Modules\SchoolOrders\Support\BookLists;
use App\Modules\SchoolOrders\Support\OrderBook;
use App\Modules\SchoolOrders\Support\SchoolOrders;
use App\Modules\SchoolOrders\Support\Schools;
use App\Modules\SchoolOrders\Support\SchoolSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M66.03 A book shop with a school, three goods and a list of a class; the clock stands at 28 December 2026. Added by hand (batch 39). */
trait SchoolSetup
{
    use BookSetup;

    protected BookGood $bangla;

    protected BookGood $maths;

    protected BookGood $copy;

    protected School $school;

    protected BookList $six;

    /** 40 Bangla books, 200 exercise books, no maths book in the shop. */
    protected function goods(): void
    {
        $this->bangla = $this->book('Bangla One', ['publisher' => 'North House', 'class_key' => 'c6', 'year' => 2027]);
        $this->maths = $this->book('Maths One', ['publisher' => 'South House', 'class_key' => 'c6'], ['sell_price' => '200']);
        $this->copy = $this->book('Ruled Copy', ['kind' => 'exercise_book'], ['sell_price' => '40', 'buy_price' => '30']);
        $this->buy($this->bangla, '40');
        $this->buy($this->copy, '200', '30');
        $this->school = $this->newSchool('Green School', ['discount_percent' => '10', 'credit_days' => 30]);
        $this->six = $this->newList($this->school, 'c6', [[$this->bangla, '1'], [$this->maths, '1'], [$this->copy, '3']]);
    }

    /** @param array<string, mixed> $more */
    protected function newSchool(string $name, array $more = []): School
    {
        return Schools::add($this->business, $more + ['party_name' => $name, 'kind' => 'school'], $this->by());
    }

    /** @param list<array{0: BookGood, 1: string}> $goods @param array<string, mixed> $more */
    protected function newList(School $school, string $class, array $goods, array $more = []): BookList
    {
        return BookLists::save($this->business, null, $more + ['school_id' => (string) $school->id, 'class_key' => $class, 'year' => 2027, 'lines' => array_map(fn (array $g) => ['item_id' => (string) $g[0]->item_id, 'qty' => $g[1]], $goods)], $this->by());
    }

    /** Ten pupils of class six: 10 Bangla, 10 maths, 30 copies, 10% off = 1500 + 2000 + 1200 - 470 = 4230 taka. @param array<string, mixed> $more */
    protected function order(int $pupils = 10, array $more = [], string $percent = '10'): SchoolOrder
    {
        $line = fn (BookGood $g, int $n, string $rate) => ['item_id' => (string) $g->item_id, 'qty' => (string) $n, 'rate' => $rate, 'percent' => $percent, 'list_id' => (string) $this->six->id, 'pupils' => $pupils];

        return SchoolOrders::make($this->business, $this->school, $more + ['form_key' => (string) Str::uuid(), 'needed_by' => '2026-12-30', 'year' => 2027, 'lines' => [$line($this->bangla, $pupils, '150'), $line($this->maths, $pupils, '200'), $line($this->copy, 3 * $pupils, '40')]], $this->by());
    }

    /** Quantities by the good of the line. @param array<string, string> $by item id => quantity @return array<string, string> order line => quantity */
    protected function lines(SchoolOrder $order, array $by): array
    {
        $out = [];

        foreach (OrderBook::lines($this->business, collect([$order]))[(string) $order->id] as $id => $l) {
            isset($by[$l['item_id']]) && $out[$id] = $by[$l['item_id']];
        }

        return $out;
    }

    /** @param array<string, string> $by */
    protected function deliver(SchoolOrder $order, array $by, bool $bill = false, array $more = []): SchoolOrderMove
    {
        return SchoolOrders::deliver($this->business, $order, $more + ['form_key' => (string) Str::uuid(), 'day' => SchoolSettings::today(), 'to_name' => 'Head teacher', 'lines' => $this->lines($order, $by)], $bill, true, $this->by());
    }

    /** @param array<string, string> $by */
    protected function bill(SchoolOrder $order, array $by): SchoolOrderMove
    {
        return SchoolOrders::bill($this->business, $order, ['form_key' => (string) Str::uuid(), 'day' => SchoolSettings::today(), 'lines' => $this->lines($order, $by)], $this->by());
    }

    /** @return array<string, mixed> */
    protected function of(SchoolOrder $order): array
    {
        return OrderBook::figures($this->business, collect([SchoolOrders::find($this->business, (string) $order->id)]))[(string) $order->id];
    }

    protected function account(string $code): string
    {
        return (string) Suppliers::accountId($this->business, $code);
    }

    /** What a party owes in the books (1100), in paisa. */
    protected function owes(School $school): int
    {
        return (int) DB::table('ledger_lines')->where('business_id', $this->business->id)->where('account_id', $this->account('1100'))->where('party_id', $school->party_id)->selectRaw('coalesce(sum(debit) - sum(credit), 0) as n')->value('n');
    }

    protected function here(BookGood $good): int
    {
        return (int) DB::table('stock_balances')->where('item_id', $good->item_id)->sum('qty_base');
    }

    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(school_orders|schools|book_lists|site_credits|farmer_credits|challans|reports|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }
}
