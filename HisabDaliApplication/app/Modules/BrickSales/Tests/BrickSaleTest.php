<?php

namespace App\Modules\BrickSales\Tests;

use App\Models\Voucher;
use App\Modules\BrickGoods\Support\Classes;
use App\Modules\BrickGoods\Support\StockBook;
use App\Modules\BrickGoods\Tests\BrickYard;
use App\Modules\BrickSales\Models\BrickSale;
use App\Modules\BrickSales\Support\BrickSales;
use App\Modules\BrickSales\Support\SoldBricks;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\StockException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.04 Selling bricks: the bill, the books, the stock, money ahead, returns, and a report that says what the ledger says. Added by hand (batch 43). */
class BrickSaleTest extends TestCase
{
    use BrickYard, RefreshDatabase;

    private function begin(): void
    {
        $this->yard();
        Classes::change($this->business, $this->class['one'], ['grade' => 'one', 'rate' => '12500']);
        $this->sorted(['one' => 5000, 'two' => 2000, 'broken' => 1000]);
        $this->classes();
    }

    private function buyer(string $name = 'Karim'): string
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $this->business->id])->save();

        return (string) $party->id;
    }

    /** @param array<string, array{0: int, 1: string}> $rows grade => [bricks, rate] @param array<string, mixed> $more */
    private function sell(array $rows, array $more = []): BrickSale
    {
        return BrickSales::write($this->business, $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-15', 'pay' => 'now', 'rows' => collect($rows)->mapWithKeys(fn (array $r, string $g) => [(string) $this->class[$g]->id => ['pieces' => $r[0], 'rate' => $r[1]]])->all()], (string) $this->user->id);
    }

    /** Income of goods in the ledger. */
    private function income(): int
    {
        return -(int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.account_type', 'income')->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
    }

    public function test_a_truck_is_an_ordinary_sale(): void
    {
        $this->begin();
        $cash = $this->net('1010');
        $key = (string) Str::uuid();
        $sale = $this->sell(['one' => [2500, '12500'], 'broken' => [500, '4000']], ['form_key' => $key, 'truck' => 'Dhaka Metro 11', 'driver' => 'Rafiq', 'place' => 'Sreepur', 'hire' => '1500', 'discount' => '750']);
        $this->assertTrue($sale->is($this->sell(['one' => [1, '1']], ['form_key' => $key])), 'the form sent twice');
        $v = $sale->voucher;
        // 2.5 thousand at 12,500 and half a thousand at 4,000, the truck, less 750.
        $this->assertSame([3125000 + 200000 + 150000 - 75000, 0, 75000], [(int) $v->total_paisa, (int) $v->due_paisa, (int) $v->discount_paisa]);
        $this->assertSame(3400000, $this->net('1010') - $cash);
        $this->assertSame([2500, 500], [$this->stock('one'), $this->stock('broken')]);
        $this->assertSame(1250000, $this->net('5010'), 'half of what the 5,000 cost; broken ones count nothing');
        $row = DB::table('brick_sales')->first();
        foreach (['truck', 'driver', 'place'] as $k) {
            $this->assertStringNotContainsString($sale->$k, (string) $row->$k);
        }
        $this->assertStringNotContainsString('Rafiq', (string) DB::table('audit_logs')->get()->toJson());
    }

    public function test_refusals_leave_nothing(): void
    {
        $this->begin();
        $this->assertSame('nothing', $this->refusal(fn () => $this->sell([])));
        $this->assertSame('no_rate', $this->refusal(fn () => $this->sell(['two' => [10, '']])));
        $this->assertSame('paid', $this->refusal(fn () => $this->sell(['two' => [1000, '100']], ['pay' => 'part', 'paid' => '101', 'party_id' => $this->buyer()])));
        foreach ([[SalesException::class, fn () => $this->sell(['one' => [10, '1000']], ['pay' => 'due'])], [StockException::class, fn () => $this->sell(['one' => [5001, '1000']])]] as [$class, $do]) {
            try {
                $do();
                $this->fail($class);
            } catch (\Throwable $e) {
                $this->assertInstanceOf($class, $e);
            }
        }
        $this->salesOff();
        $this->assertSame('off', $this->refusal(fn () => $this->sell(['one' => [10, '1000']])));
        $this->assertSame([0, 0], [BrickSale::query()->count(), Voucher::query()->ofType('sale')->count()]);
    }

    public function test_money_given_ahead_is_taken_first(): void
    {
        $this->begin();
        $karim = $this->buyer();
        SalesService::createCollection($this->business, ['party_id' => $karim, 'voucher_date' => '2027-01-14', 'payments' => [['account_id' => $this->cash(), 'amount' => '10000']]], (string) $this->user->id);
        $this->assertSame([$karim => 1000000], BrickSales::aheadOfAll($this->business));
        $cash = $this->net('1010');
        $sale = $this->sell(['one' => [1000, '12500']], ['party_id' => $karim, 'use_advance' => true]);
        $this->assertSame([250000, 1000000, 0], [$this->net('1010') - $cash, BrickSales::covered($sale->voucher), SalesBook::openOn($sale->voucher)]);
        $this->assertSame([0, []], [SalesBook::receivable((string) $this->business->id, $karim), BrickSales::aheadOfAll($this->business)]);

        // When he does not want it, it stays his; more than the sale is not taken.
        SalesService::createCollection($this->business, ['party_id' => $karim, 'voucher_date' => '2027-01-14', 'payments' => [['account_id' => $this->cash(), 'amount' => '50000']]], (string) $this->user->id);
        $this->assertSame(1250000, (int) $this->sell(['one' => [1000, '12500']], ['party_id' => $karim])->voucher->paid_paisa);
        $this->assertSame(0, (int) $this->sell(['one' => [1000, '12500']], ['party_id' => $karim, 'use_advance' => true])->voucher->paid_paisa);
        $this->assertSame(5000000 - 1250000, BrickSales::ahead($this->business, $karim));
    }

    public function test_the_report_is_the_ledger_and_returns_come_off(): void
    {
        $this->begin();
        $karim = $this->buyer();
        $sale = $this->sell(['one' => [3000, '12500'], 'two' => [1000, '9000']], ['party_id' => $karim, 'pay' => 'part', 'paid' => '20000', 'discount' => '500']);
        $this->sell(['one' => [500, '13000']], ['day' => '2027-01-16', 'hire' => '700']);
        $undone = $this->sell(['two' => [500, '9000']]);
        SalesService::reverseSale($undone->voucher, 'written on the wrong day', (string) $this->user->id);
        $line = SalesBook::lines($sale->voucher, 'item')->firstWhere('item_id', $this->class['two']->item_id);
        SalesService::createReturn($this->business, $sale->voucher, ['voucher_date' => '2027-01-16', 'return_reason' => 'half of them were wet', 'lines' => [(string) $line->id => ['qty' => '0.4']]], (string) $this->user->id);

        foreach (SoldBricks::BY as $by) {
            $f = SoldBricks::figures($this->business, '2027-01-01', '2027-01-31', $by);
            $this->assertSame([4100, 70000], [$f['qty'], $f['hire']], $by);
            $this->assertSame($this->income(), $f['sum'] + $f['hire'], $by);
            $this->assertSame($this->net('5010'), $f['cost'], $by);
            $this->assertSame([$f['qty'], $f['sum'], $f['cost']], [array_sum(array_column($f['rows'], 'qty')), array_sum(array_column($f['rows'], 'sum')), array_sum(array_column($f['rows'], 'cost'))], $by);
            $this->assertSame(max(0, SalesBook::receivable((string) $this->business->id, $karim)), $f['owed'], $by);
        }

        $classes = SoldBricks::figures($this->business, '2027-01-01', '2027-01-31', 'class')['rows'];
        $this->assertSame([3500, 600], array_column($classes, 'qty'));
        $this->assertSame(intdiv($classes[0]['sum'] * 10 + 17, 35), $classes[0]['rate']);
        $rows = StockBook::rows($this->business, Classes::all($this->business), $this->now);
        $this->assertSame(['sorted' => 5000, 'left' => 1500, 'sold' => 3500], array_intersect_key($rows[(string) $this->class['one']->id], ['sorted' => 1, 'left' => 1, 'sold' => 1]));
        $this->assertSame([], SoldBricks::figures($this->business, '2026-01-01', '2026-12-31', 'class')['rows']);
    }
}
