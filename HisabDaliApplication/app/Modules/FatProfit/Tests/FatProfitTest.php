<?php

namespace App\Modules\FatProfit\Tests;

use App\Modules\FatCattle\Support\FatBuys;
use App\Modules\FatCosts\Support\FatFarm;
use App\Modules\FatCosts\Support\LabourShares;
use App\Modules\FatCosts\Tests\FatFarmSetup;
use App\Modules\FatProfit\Support\AnimalResult;
use App\Modules\FatProfit\Support\FatResults;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Support\Books;
use App\Modules\LivestockBooks\Support\Trades;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M59.05 Cost and profit of cattle fattening, always the ledger to the paisa. Added by hand (batch 36). */
class FatProfitTest extends TestCase
{
    use FatFarmSetup;
    use RefreshDatabase;

    private string $lot;

    /** Two bulls and one that died; the first is sold. @return array{0: LivestockUnit, 1: LivestockUnit, 2: LivestockUnit} */
    private function farm(): array
    {
        $this->lot = $this->lot('কোরবানি ২০২৭');
        $cash = ['source' => 'bought', 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
        $bulls = [$this->bull('রাজা', $this->lot, 200, ['got_on' => '2026-12-02']), $this->bull('বাদশা', $this->lot, 250, ['got_on' => '2026-12-02']), $this->bull('কালু', $this->lot, null, ['got_on' => '2026-12-02'])];
        $buy = fn (LivestockUnit $u, int $price, array $more) => $this->trade('buy', $u, ['heads' => 1, 'amount_paisa' => $price], $more + ['counted' => true, 'done_on' => '2026-12-02']);
        $buy($bulls[0], 8000000, ['transport_paisa' => 50000, 'toll_paisa' => 40001, 'broker_paisa' => 30000]);
        $buy($bulls[1], 9000000, []);
        $buy($bulls[2], 5000000, []);
        $this->record($bulls[0], 'feed', ['name' => 'ভুসি', 'done_on' => '2026-12-05', 'cost_paisa' => 100001] + $cash);
        $this->record($bulls[1], 'feed', ['name' => 'ভুসি', 'done_on' => '2026-12-05', 'cost_paisa' => 90000] + $cash);
        $this->record($bulls[2], 'treatment', ['name' => 'ওষুধ', 'done_on' => '2026-12-06', 'cost_paisa' => 35000] + $cash);
        $this->record($bulls[2], 'death', ['done_on' => '2026-12-08', 'heads' => 1]);
        $this->record($bulls[0], 'weight', ['qty' => 210, 'done_on' => '2026-12-12']);
        LabourShares::write($this->business, ['form_key' => (string) Str::uuid(), 'account_id' => $this->account('5140'), 'amount_paisa' => 70001, 'from' => '2026-12-02', 'to' => '2026-12-11', 'done_on' => '2026-12-12', 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-13', 'asset_id' => (string) $bulls[1]->asset_id, 'lines' => [['account_id' => $this->account('5190'), 'amount_paisa' => 12345]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 12345]]], (string) $this->user->id);
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-13', 'lines' => [['account_id' => $this->account('5190'), 'amount_paisa' => 7777]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 7777]]], (string) $this->user->id);
        CategoryVouchers::record($this->business, 'income', ['voucher_date' => '2026-12-13', 'lines' => [['account_id' => $this->account('4090'), 'amount_paisa' => 5555]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 5555]]], (string) $this->user->id);

        return $bulls;
    }

    private function sell(LivestockUnit $bull, int $price = 11000000): \App\Modules\LivestockBooks\Models\LivestockTrade
    {
        return $this->trade('sale', $bull, ['heads' => 1, 'amount_paisa' => $price, 'qty' => 215], ['done_on' => '2026-12-22', 'toll_paisa' => 60000, 'broker_paisa' => 25000, 'transport_paisa' => 15000]);
    }

    /** All animals and what stands apart are the books, and each animal is what the common book of animals says. */
    private function agrees(): void
    {
        $units = FatFarm::units($this->business);
        $all = AnimalResult::many($this->business, $units);
        $books = Books::rows($this->business, null, '2026-12-22');

        foreach ($all as $id => $m) {
            $book = $books['u-'.$id]->money ?? null;
            $book === null ? $this->assertSame(AnimalResult::NONE, $m) : $this->assertSame([$book['cost'], $book['income'], $book['left'], $book['bought'], $book['feed'], $book['care']], [$m['cost'] + $m['sale_cost'], $m['sold_gross'] + $m['produce'], $m['left'], $m['bought'], $m['feed'], $m['care']]);
        }

        $sum = AnimalResult::sum($all);
        $apart = FatResults::apart($this->business);
        $this->assertSame([$this->ledger('expense'), $this->ledger('income')], [$sum['cost'] + $sum['sale_cost'] + $apart['cost'], $sum['sold_gross'] + $sum['produce'] + $apart['income']]);
        $this->assertSame($sum, AnimalResult::sum(array_column(FatResults::lots($this->business), 'sum')));
    }

    public function test_every_part_and_the_books_agree_to_the_paisa_also_after_undoing(): void
    {
        [$a, $b, $c] = $this->farm();
        $this->agrees();
        $sale = $this->sell($a);
        $r = AnimalResult::of($this->business, $a);
        // 10 days of raja, 10 of badsha and 7 of kalu: 27.
        $labour = $this->balance('5140', (string) $a->asset_id);
        $this->assertSame(['bought' => 8000000, 'bought_other' => 120001, 'feed' => 100001, 'care' => 0, 'labour' => $labour, 'other' => 0, 'cost' => 8220002 + $labour, 'sold' => 10900000, 'left' => 10900000 - 8220002 - $labour, 'sold_gross' => 11000000, 'sale_cost' => 100000, 'produce' => 0], $r);
        $this->assertGreaterThan(20000, $labour);
        $this->agrees();
        // What a dead one cost stays with it.
        $this->assertSame([5035000, 0, -5035000], [($m = AnimalResult::of($this->business, $c))['cost'], $m['sold'], $m['left']]);
        $this->assertSame(12345, AnimalResult::of($this->business, $b)['other']);
        // Only some days.
        $this->assertSame([0, 100001], [($m = AnimalResult::of($this->business, $a, '2026-12-03', '2026-12-10'))['bought'], $m['cost']]);

        Trades::undo($sale, 'ভুল পশু লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame([0, 0, 8220002 + $labour], [($m = AnimalResult::of($this->business, $a))['sold'], $m['sale_cost'], $m['cost']]);
        $this->agrees();
    }

    public function test_dung_sold_in_its_name_stands_apart_from_its_price(): void
    {
        [, $b] = $this->farm();
        $this->trade('sale', $b, ['qty' => 40, 'unit' => 'kg', 'amount_paisa' => 20000], ['what' => 'dung']);
        $this->assertSame([20000, 0], [($m = AnimalResult::of($this->business, $b))['produce'], $m['sold']]);
        $this->assertSame($m['cost'] - 20000, FatResults::least($m));
        $this->agrees();
    }

    public function test_days_growth_and_the_lot_side_by_side(): void
    {
        [$a, $b, $c] = $this->farm();
        $this->sell($a);
        $this->sell($b, 9500000);
        $r = FatResults::of($this->business, collect([$a->refresh()->load('asset')]))->first();
        $this->assertSame(['sold', 20, (int) round($r->money['left'] / 20)], [$r->state, $r->days, $r->per_day]);
        // From 200 kg on 2 December to 215 kg on the day of the sale: feed and labour, not price nor toll.
        $this->assertSame([15.0, $r->money['feed'] + $r->money['labour'], (int) round(($r->money['feed'] + $r->money['labour']) / 15)], [$r->grown->kg, $r->grown->cost, $r->grown->paisa]);
        $lots = FatResults::lots($this->business);
        $this->assertSame([1, 3, 0, (string) $a->id], [count($lots), $lots[0]['rows']->count(), $lots[0]['here'], (string) $lots[0]['best']->unit->id]);
        $this->assertSame(['sold', 'sold', 'died'], $lots[0]['rows']->pluck('state')->all());
        $this->assertNull(FatResults::of($this->business, collect([$c->refresh()->load('asset')]))->first()->grown);
        $this->get(route('panel.fat_profit.index'))->assertOk()->assertSee('কোরবানি ২০২৭')->assertSee(__('fat_profit.states.died'))->assertSee(__('fat_costs.loose'));
        $this->get(route('panel.fat_profit.index', ['lot' => $this->lot]))->assertOk()->assertDontSee(__('fat_profit.farm'));
        foreach (['pdf', 'xlsx', 'csv'] as $f) {
            $this->get(route('panel.fat_profit.index', ['export' => $f]))->assertOk();
        }
    }

    public function test_if_sold_now_with_bangla_digits_and_nothing_is_written(): void
    {
        [$a] = $this->farm();
        $m = AnimalResult::of($this->business, $a);
        $before = DB::table('vouchers')->count();
        $this->assertSame(['sale' => 10000000, 'left' => 10000000 - $m['cost']], FatResults::ifSold($m, 10000000, null, null));
        $this->assertSame(10500000, FatResults::ifSold($m, null, 50000, 210.0)['sale']);
        $this->assertNull(FatResults::ifSold($m, null, 50000, null));
        $left = \App\Modules\Ledger\Support\Money::show(10000000 - $m['cost']);
        $this->get(route('panel.fat_profit.show', [$a->id, 'price' => '১,০০,০০০']))->assertOk()->assertSee(__('fat_profit.if.left', ['left' => $left]))->assertSee(\App\Modules\Ledger\Support\Money::show($m['cost']));
        // His last weight stands in the field; the price of a kilo is enough.
        $this->get(route('panel.fat_profit.show', [$a->id, 'per_kg' => '৩০০']))->assertOk()->assertSee('৬৩,০০০');
        $this->get(route('panel.fat_profit.show', [$a->id, 'price' => 'অনেক', 'per_kg' => ['x']]))->assertOk();
        $this->assertSame($before, DB::table('vouchers')->count());
    }

    public function test_only_who_may_see_profit_and_never_another_farm(): void
    {
        [$a] = $this->farm();
        $this->only(['agri.livestock.unit.view', 'agri.livestock.record.create', 'agri.livestock.money.create']);
        $this->get(route('panel.fat_profit.index'))->assertForbidden();
        $this->get(route('panel.fat_profit.show', $a->id))->assertForbidden();
        [, $other] = $this->owner('cattle');
        $this->livestockOn($other);
        \App\Modules\Ledger\Support\BusinessBooks::setUp($other);
        $this->get(route('panel.fat_profit.index'))->assertOk()->assertDontSee('রাজা')->assertSee(__('fat_profit.none'));
        $this->get(route('panel.fat_profit.show', $a->id))->assertNotFound();
        $this->get(route('panel.fat_profit.index', ['lot' => $this->lot]))->assertOk()->assertDontSee('কোরবানি ২০২৭');
    }

    public function test_the_list_asks_the_database_the_same_few_times_for_more_animals(): void
    {
        $this->farm();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            FatResults::lots($this->business);

            return count(DB::getQueryLog());
        };
        $few = $count();
        foreach (range(1, 6) as $i) {
            $this->bull('ষাঁড় '.$i, $this->lot, 150 + $i);
        }
        $this->assertSame($few, $count());
    }

    public function test_an_animal_bought_by_mistake_is_not_in_the_lot(): void
    {
        $this->farm();
        $buy = FatBuys::write($this->business, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-10', 'place' => 'haat', 'lot_id' => $this->lot, 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'rows' => [['kind' => 'cow', 'sort' => 'bull', 'price_paisa' => 5000000]]], (string) $this->user->id);
        $this->assertSame(4, FatResults::lots($this->business)[0]['rows']->count());
        FatBuys::undo($buy, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame(['here', 'here', 'died'], FatResults::lots($this->business)[0]['rows']->pluck('state')->all());
        $this->agrees();
    }

    public function test_the_least_price_covers_what_selling_the_dung_cost_too(): void
    {
        [, $b] = $this->farm();
        $this->trade('sale', $b, ['qty' => 40, 'unit' => 'kg', 'amount_paisa' => 20000], ['what' => 'dung', 'transport_paisa' => 5000]);
        $m = AnimalResult::of($this->business, $b);
        $this->assertSame([-$m['left'], 0], [FatResults::least($m), FatResults::ifSold($m, FatResults::least($m), null, null)['left']]);
        $this->agrees();
    }

    /** A cattle farm may keep hens; their costs never stood here, so their income does not either. */
    public function test_a_flock_beside_the_animals_has_its_own_book(): void
    {
        $this->farm();
        $before = FatResults::apart($this->business);
        $hens = $this->hens();
        $this->trade('sale', $hens, ['qty' => 100, 'amount_paisa' => 100000], ['what' => 'eggs']);
        $this->record($hens, 'feed', ['name' => 'ফিড', 'cost_paisa' => 80000, 'source' => 'bought', 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $this->assertSame($before, FatResults::apart($this->business));
    }
}
