<?php

namespace App\Modules\BrickSales\Tests;

use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickGoods\Models\BrickSorting;
use App\Modules\BrickGoods\Support\Classes;
use App\Modules\BrickGoods\Support\GoodsSettings;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickGoods\Support\StockBook;
use App\Modules\BrickGoods\Support\Worth;
use App\Modules\BrickGoods\Tests\BrickYard;
use App\Modules\BrickSales\Models\BrickSale;
use App\Modules\BrickSales\Support\BrickSales;
use App\Modules\BrickSales\Support\SoldBricks;
use App\Modules\BrickSeasons\Support\BrickException;
use App\Modules\Parties\Models\Party;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.04 Money review of batch 43: worth to the paisa, money ahead that comes free again, and a long row of steps after which pages, stock and books must say the same. Added by hand (batch 43). */
class BrickMoneyReviewTest extends TestCase
{
    use BrickYard, RefreshDatabase;

    private function buyer(string $name): string
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $this->business->id])->save();

        return (string) $party->id;
    }

    /** @param array<string, mixed> $more */
    private function sell(string $grade, int $pieces, string $rate, array $more = []): BrickSale
    {
        return BrickSales::write($this->business, $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-15', 'pay' => 'now', 'rows' => [(string) $this->class[$grade]->id => ['pieces' => $pieces, 'rate' => $rate]]], (string) $this->user->id);
    }

    public function test_the_worth_is_shared_to_the_paisa_and_no_class_gets_less_than_nothing(): void
    {
        foreach ([[2, [1, 1, 1, 1]], [3, [5, 5, 5, 5, 5, 1]], [1, [7, 7]], [100001, [333, 333, 334, 1]], [0, [4, 5]]] as [$paisa, $n]) {
            $out = Worth::share($paisa, $n);
            $this->assertSame($paisa, array_sum($out));
            $this->assertGreaterThanOrEqual(0, min($out), json_encode($out));
        }
    }

    public function test_money_ahead_comes_free_when_the_sale_is_taken_back(): void
    {
        $this->yard();
        $this->sorted(['one' => 5000]);
        $karim = $this->buyer('Karim');
        SalesService::createCollection($this->business, ['party_id' => $karim, 'voucher_date' => '2027-01-14', 'payments' => [['account_id' => $this->cash(), 'amount' => '10000']]], (string) $this->user->id);
        $sale = $this->sell('one', 1000, '12500', ['party_id' => $karim, 'use_advance' => true]);
        SalesService::reverseSale($sale->voucher, 'written on the wrong day', (string) $this->user->id);
        $this->assertSame(1000000, BrickSales::ahead($this->business, $karim));
        $again = $this->sell('one', 1000, '12500', ['party_id' => $karim, 'use_advance' => true]);
        $this->assertSame([1000000, 250000], [BrickSales::covered($again->voucher), (int) $again->voucher->paid_paisa]);
        $this->assertSame(0, SalesBook::receivable((string) $this->business->id, $karim));
    }

    public function test_pages_stock_and_books_say_the_same_after_any_row_of_steps(): void
    {
        $this->yard(33333);
        mt_srand(5);
        $u = (string) $this->user->id;
        $buyers = [$this->buyer('Karim'), $this->buyer('Rahim')];
        $grades = ['one', 'two', 'picket', 'broken'];
        $done = [];

        foreach (range(1, 45) as $i) {
            $grade = $grades[mt_rand(0, 3)];
            $what = ['sort', 'sort', 'sort', 'sell', 'sell', 'sell', 'unsort', 'unsell', 'giveback', 'cost', 'out', 'own', 'ahead', 'unsell', 'sell'][mt_rand(0, 14)];

            try {
                match ($what) {
                    'sort' => $this->sorted(['one' => mt_rand(0, 900), 'two' => mt_rand(0, 700), 'picket' => mt_rand(1, 333), 'broken' => mt_rand(0, 90)]),
                    'sell' => $this->sell($grade, mt_rand(1, 700), mt_rand(3000, 14000).'.'.mt_rand(10, 99), ['party_id' => $buyers[mt_rand(0, 1)], 'use_advance' => mt_rand(0, 1) === 1, 'pay' => ['now', 'due'][mt_rand(0, 1)], 'hire' => mt_rand(0, 1) ? '750' : null, 'discount' => mt_rand(0, 1) ? '7.33' : null]),
                    'unsort' => Sortings::undo(BrickSorting::query()->standing()->orderBy('created_at')->skip(mt_rand(0, 3))->firstOrFail(), 'wrong class', $u),
                    'unsell' => SalesService::reverseSale((BrickSale::query()->whereHas('voucher', fn ($q) => $q->where('status', 'posted'))->with('voucher')->orderBy('id')->get()->first(fn (BrickSale $s) => SalesBook::returnsOf($s->voucher)->isEmpty()) ?? throw new \Illuminate\Database\Eloquent\ModelNotFoundException)->voucher, 'written on the wrong day', $u),
                    'giveback' => $this->giveBack($u),
                    'cost' => $this->cost(mt_rand(100, 3000)),
                    'out' => $this->takeOut(mt_rand(100, 700), mt_rand(0, 50)),
                    'own' => GoodsSettings::setWorth($this->business, mt_rand(0, 1) ? null : mt_rand(300000, 900000)),
                    'ahead' => SalesService::createCollection($this->business, ['party_id' => $buyers[mt_rand(0, 1)], 'voucher_date' => '2027-01-14', 'payments' => [['account_id' => $this->cash(), 'amount' => '1500']]], $u),
                };
                $done[$what] = ($done[$what] ?? 0) + 1;
            } catch (BrickException|SalesException|StockException|VoucherException|\Illuminate\Database\Eloquent\ModelNotFoundException) {
                // Refused: nothing may have changed.
            }

            $this->same($i.' '.$what);
        }

        // Profit and loss: what went into the stock stands apart, less than nothing as a cost, and the profit is that of the books.
        $id = (string) $this->business->id;
        $sections = ProfitService::sections($id, '2026-11-01', '2027-01-31');
        $this->assertSame($this->net('5901'), (int) $sections['moved_to_stock']['total']);
        $net = -(int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $id)->whereIn('a.account_type', ['income', 'expense'])->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
        $this->assertSame($net, (int) ProfitService::totals($id, '2026-11-01', '2027-01-31')['profit']);
        $this->assertCount(9, $done, implode(' ', array_keys($done)));
    }

    private function giveBack(string $u): void
    {
        $sale = BrickSale::query()->whereHas('voucher', fn ($q) => $q->where('status', 'posted'))->orderByDesc('created_at')->firstOrFail();
        $line = SalesBook::lines($sale->voucher, 'item')->first();
        SalesService::createReturn($this->business, $sale->voucher, ['voucher_date' => '2027-01-16', 'return_reason' => 'some of them were wet', 'lines' => [(string) $line->id => ['qty' => number_format((float) $line->qty / 3, 3, '.', '')]]], $u);
    }

    private function same(string $after): void
    {
        $id = (string) $this->business->id;
        $costs = KilnCosts::season($this->business, $this->now);
        $this->assertSame(-$this->net('5901'), $costs['moved'], $after);
        $this->assertLessThanOrEqual($costs['total'], $costs['moved'], $after);
        $this->assertSame($costs['total'], (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $id)->where('l.operation_id', $this->now->operation_id)->where('a.account_type', 'expense')->where('a.code', '!=', '5901')->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n'), $after);

        $rows = StockBook::rows($this->business, Classes::all($this->business), $this->now);
        $this->assertSame($this->net('1210') + $this->net('1200') + $this->net('1220'), array_sum(array_column($rows, 'worth')), $after.': worth in the store');

        foreach ($rows as $r) {
            $this->assertSame($r['sorted'] - $r['sold'], $r['left'], $after);
        }

        $income = -(int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $id)->where('a.account_type', 'income')->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');

        foreach (SoldBricks::BY as $by) {
            $f = SoldBricks::figures($this->business, '2027-01-01', '2027-01-31', $by);
            $this->assertSame([$income, $this->net('5010')], [$f['sum'] + $f['hire'], $f['cost']], $after.' '.$by);
        }
    }
}
