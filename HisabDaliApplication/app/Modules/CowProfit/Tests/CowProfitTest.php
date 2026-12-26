<?php

namespace App\Modules\CowProfit\Tests;

use App\Modules\CowProfit\Support\CowMoney;
use App\Modules\CowProfit\Support\CowResults;
use App\Modules\DairyCosts\Support\CowCosts;
use App\Modules\DairyCosts\Support\Feedings;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Tests\DairySetup;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\LivestockBooks\Support\UnitMoney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M58.06 Profit by cow, always the ledger to the paisa. Added by hand (batch 36). */
class CowProfitTest extends TestCase
{
    use DairySetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more */
    private function sellMilk(int $paisa, string $day, array $more = []): \App\Modules\LivestockBooks\Models\LivestockTrade
    {
        return $this->trade('sale', null, ['qty' => 10, 'unit' => 'litre', 'amount_paisa' => $paisa], $more + ['what' => 'milk', 'done_on' => $day]);
    }

    private function wage(int $paisa, string $day, ?LivestockUnit $cow = null): void
    {
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => $day, 'asset_id' => $cow?->asset_id, 'lines' => [['account_id' => $this->account('5140'), 'amount_paisa' => $paisa]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => $paisa]]], (string) $this->user->id);
    }

    /** @return array{0: LivestockUnit, 1: LivestockUnit, 2: LivestockUnit} */
    private function farm(): array
    {
        $cows = [$this->dairyCow('লালী'), $this->dairyCow('কালী'), $this->dairyCow('ধলী', ['stage' => 'dry', 'in_milk_since' => null, 'dry_since' => '2026-12-01'])];
        $cash = ['source' => 'bought', 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
        $this->milk($cows[0], '2026-12-20', 'morning', 6);
        $this->milk($cows[1], '2026-12-20', 'morning', 3);
        $this->milk($cows[0], '2026-12-21', 'morning', 7);
        Feedings::write($this->business, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-20', 'name' => 'ভুসি', 'who' => 'all', 'cost_paisa' => 100001] + $cash, null);
        $this->record($cows[0], 'breeding', ['name' => 'বীজ', 'cost_paisa' => 30000] + $cash);
        $this->record($cows[1], 'treatment', ['name' => 'ওষুধ', 'cost_paisa' => 20000] + $cash);
        $this->wage(50001, '2026-12-15');

        return $cows;
    }

    /** All rows and what stands apart are the books, and each cow is what the common book says. */
    private function agrees(string $from = '2026-12-01', string $to = '2026-12-31'): array
    {
        $book = CowResults::of($this->business, $from, $to);
        $ledger = fn (string $side) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->whereBetween('l.entry_date', [$from, $to])->where('a.account_type', $side)->selectRaw('coalesce(sum(l.credit) - sum(l.debit), 0) as n')->value('n');
        $this->assertSame($ledger('income') + $ledger('expense'), $book['sum']['left'] + $book['more_sum'] - $book['loose_sum'] + $book['sold'] - $book['bought']);
        $units = UnitMoney::of($this->business, $from, $to);

        foreach ($book['rows'] as $r) {
            $this->assertSame(($units['u-'.$r->unit->id] ?? UnitMoney::NONE)['left'], $r->money['left'] + $r->money['sold'] - $r->money['bought']);
        }

        return $book;
    }

    public function test_milk_money_against_her_costs_and_all_of_it_is_the_ledger(): void
    {
        [$a, $b, $c] = $this->farm();
        $this->sellMilk(90001, '2026-12-20');
        $sale = $this->sellMilk(40000, '2026-12-21', ['commission_paisa' => 0, 'transport_paisa' => 1500]);
        $this->trade('sale', $a, ['qty' => 20, 'unit' => 'kg', 'amount_paisa' => 5000], ['what' => 'dung']);
        $book = $this->agrees();
        $rows = $book['rows']->keyBy(fn ($r) => (string) $r->unit->id);
        $this->assertSame([13.0, 60001 + 40000, 5000, 30000], [$rows[(string) $a->id]->money['litres'], $rows[(string) $a->id]->money['milk'], $rows[(string) $a->id]->money['more'], $rows[(string) $a->id]->money['breeding']]);
        $this->assertSame([3.0, 30000, 20000], [$rows[(string) $b->id]->money['litres'], $rows[(string) $b->id]->money['milk'], $rows[(string) $b->id]->money['treatment']]);
        $this->assertSame([true, false, 0], [$rows[(string) $c->id]->dry, $rows[(string) $c->id]->milks, $rows[(string) $c->id]->money['income']]);
        $this->assertSame(51501, $book['loose_sum']);
        // The same costs as the page of costs.
        $costs = CowCosts::of($this->business, '2026-12-01', '2026-12-31');
        $this->assertSame([$costs['running'], $costs['cows']['feed'], $costs['cows']['breeding'], $costs['cows']['treatment']], [$book['sum']['cost'] + $book['loose_sum'], $book['sum']['feed'], $book['sum']['breeding'], $book['sum']['treatment']]);
        // Alike over the three cows, whole paisa.
        $this->assertSame([3, 51501], [$book['sharers'], (int) $book['rows']->sum('share')]);

        Trades::undo($sale, 'ভুল দিনে লেখা', (string) $this->user->id);
        $this->assertSame([90001, 50001], [($book = $this->agrees())['sum']['milk'], $book['loose_sum']]);
        $this->get(route('panel.cow_profit.index'))->assertOk()->assertSee(__('cow_profit.dry'))->assertDontSee(__('cow_profit.columns.after'));
        $this->get(route('panel.cow_profit.index', ['common' => 1]))->assertOk()->assertSee(__('cow_profit.columns.after'))->assertSee('১৬৬.৬৭');
        foreach (['pdf', 'xlsx', 'csv'] as $f) {
            $this->get(route('panel.cow_profit.index', ['export' => $f, 'common' => 1]))->assertOk();
        }
    }

    public function test_buying_and_selling_a_cow_is_not_in_the_month(): void
    {
        [$a] = $this->farm();
        $this->sellMilk(90000, '2026-12-20');
        $new = Cows::add($this->business, ['form_key' => (string) Str::uuid(), 'name' => 'কেনা গাভী', 'sex' => 'female', 'got' => 'bought', 'got_on' => '2026-12-21'], ['amount_paisa' => 9000000, 'transport_paisa' => 30000, 'pay' => 'now', 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
        $before = CowResults::of($this->business, '2026-12-01', '2026-12-31')['sum']['left'];
        $this->trade('sale', $a, ['heads' => 1, 'amount_paisa' => 8000000], ['done_on' => '2026-12-22', 'transport_paisa' => 20000]);
        $book = $this->agrees();
        $this->assertSame([$before, 9030000, 7980000], [$book['sum']['left'], $book['bought'], $book['sold']]);
        $rows = $book['rows']->keyBy(fn ($r) => (string) $r->unit->id);
        $this->assertSame([0, false], [$rows[(string) $new->id]->money['cost'], $rows[(string) $a->id]->there]);
        $this->get(route('panel.cow_profit.index'))->assertOk()->assertSee('৯০,৩০০')->assertSee('৭৯,৮০০');
        $this->get(route('panel.cow_profit.show', $a->id))->assertOk();
    }

    public function test_milk_of_the_round_stands_apart_until_the_bill(): void
    {
        [$a, $b] = $this->farm();
        $party = $this->party('করিম');
        $customer = (string) Str::uuid();
        DB::table('milk_customers')->insert(['id' => $customer, 'business_id' => $this->business->id, 'party_id' => $party->id, 'kind' => 'house', 'starts_on' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('milk_prices')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->business->id, 'milk_customer_id' => null, 'price_paisa' => 7000, 'from_on' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('milk_deliveries')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->business->id, 'milk_customer_id' => $customer, 'day' => '2026-12-20', 'time' => 'morning', 'qty' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $book = $this->agrees();
        $this->assertSame([['litres' => 5.0, 'paisa' => 35000], 0], [$book['open'], $book['sum']['milk']]);
        $this->get(route('panel.cow_profit.index'))->assertOk()->assertSee(__('cow_profit.open', ['n' => '৫', 'sum' => \App\Modules\Ledger\Support\Money::show(35000)]));
    }

    public function test_twelve_months_of_one_cow_and_the_calm_hint(): void
    {
        $a = $this->dairyCow('লালী', ['got_on' => '2026-08-01', 'in_milk_since' => '2026-08-01']);
        $b = $this->dairyCow('কালী', ['got_on' => '2026-08-01', 'in_milk_since' => '2026-08-01']);
        foreach (['2026-09', '2026-10', '2026-11'] as $m) {
            // Milk may be written only some days back: the clock goes along.
            $this->clockAt($m.'-20 12:00');
            $this->milk($a, $m.'-10', 'morning', 5);
            $this->milk($b, $m.'-10', 'morning', 5);
            $this->sellMilk(100000, $m.'-10');
            $this->wage(80000, $m.'-11', $a);
            $this->wage(20000, $m.'-11', $b);
        }
        $this->clockAt('2026-12-22 12:00');
        $this->assertSame([(string) $a->id => 90000], CowResults::behind($this->business));
        $year = CowResults::year($this->business, $a);
        $this->assertSame([12, '2026-12', '2026-01', -30000, 0], [count($year), array_key_first($year), array_key_last($year), $year['2026-10']['left'], $year['2026-12']['left']]);
        $this->assertSame(CowMoney::sum($year), CowMoney::sum(CowMoney::months($this->business, '2026-01-01', '2026-12-31', (string) $a->id)[(string) $a->id]));
        $this->get(route('panel.cow_profit.index'))->assertOk()->assertSee(__('cow_profit.behind_by', ['sum' => '৳৯০০.০০']), false);
        $this->get(route('panel.cow_profit.show', $a->id))->assertOk()->assertSee('নভেম্বর')->assertSee(__('cow_profit.behind_note'));
        $this->get(route('panel.cow_profit.show', $b->id))->assertOk()->assertDontSee(__('cow_profit.behind_note'));
        // A month without milk says nothing about her.
        config(['hisabdali.cow_profit.hint_months' => 4]);
        $this->wage(80000, '2026-08-11', $a);
        $this->assertSame([], CowResults::behind($this->business));
    }

    public function test_only_who_may_see_profit_never_another_farm_and_both_languages(): void
    {
        [$a] = $this->farm();
        $this->sellMilk(90001, '2026-12-20');
        foreach (['bn', 'en'] as $locale) {
            $this->language($locale);
            foreach ([route('panel.cow_profit.index', ['common' => 1]), route('panel.cow_profit.show', $a->id)] as $url) {
                $html = (string) $this->clean($this->get($url))->getContent();
                $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/])(cow_profit|dairy_costs|reports)\.[a-z_]+\.?[a-z_]*(?=[\s<"])/', preg_replace('/(href|action|name|id|src|value)="[^"]*"/', '', $html), $url);
            }
        }
        $this->only(['agri.livestock.unit.view', 'agri.livestock.record.create', 'agri.livestock.money.create']);
        $this->get(route('panel.cow_profit.index'))->assertForbidden();
        $this->get(route('panel.cow_profit.show', $a->id))->assertForbidden();
        [, $other] = $this->owner('dairy');
        $this->livestockOn($other);
        \App\Modules\Ledger\Support\BusinessBooks::setUp($other);
        $this->get(route('panel.cow_profit.index'))->assertOk()->assertDontSee('লালী');
        $this->get(route('panel.cow_profit.show', $a->id))->assertNotFound();
        [, $cattle] = $this->owner('cattle');
        $this->livestockOn($cattle);
        $this->get(route('panel.cow_profit.index'))->assertStatus(302);
    }
}
