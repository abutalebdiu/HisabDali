<?php

namespace App\Modules\LivestockBooks\Tests;

use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Support\Books;
use App\Modules\LivestockBooks\Support\Facts;
use App\Modules\LivestockBooks\Support\UnitMoney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M30.02 Cost and profit out of the ledger, and what is worked out from records. Added by hand (batch 25). */
class BooksTest extends TestCase
{
    use RefreshDatabase;
    use TradeSetup;

    public function test_every_cost_and_sale_stands_at_its_animal_or_batch(): void
    {
        $cow = $this->cow();
        $hens = $this->hens(100);
        $pond = $this->pond();
        $cycle = $this->cycle($pond);
        $this->trade('buy', $cow, ['amount_paisa' => 5000000]);
        $this->record($cow, 'feed', ['name' => 'খড়', 'qty' => 10, 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => 20000, 'payment_account_id' => $this->account('1010')]);
        $this->record($hens, 'feed', ['name' => 'ফিড', 'qty' => 5, 'source' => 'stock', 'item_id' => $this->feed()->id, 'stock_location_id' => $this->store()]);
        $this->spend('5140', 30000, ['operation_id' => $hens->operation_id]);
        $this->spend('5290', 7000, ['asset_id' => $pond->asset_id]);
        $this->spend(null, 9000, []);
        $this->spend('5140', 4000, []);
        $this->trade('sale', $hens, ['heads' => 10, 'amount_paisa' => 350000]);
        $this->trade('sale', $hens, ['qty' => '12', 'amount_paisa' => 14400], ['what' => 'eggs']);
        $this->trade('sale', $cycle, ['kind_id' => $cycle->kinds()->first()->id, 'qty' => '5', 'amount_paisa' => 120000]);

        $money = UnitMoney::of($this->business, null, '2026-12-22');
        $this->assertSame(['bought' => 5000000, 'feed' => 20000, 'care' => 0, 'other' => 0, 'sold' => 0, 'produce' => 0, 'cost' => 5020000, 'income' => 0, 'left' => -5020000], $money[Units::key($cow)]);
        $this->assertSame([25000, 30000, 350000, 14400, 364400 - 55000], [$money[Units::key($hens->unit, $hens)]['feed'], $money[Units::key($hens->unit, $hens)]['other'], $money[Units::key($hens->unit, $hens)]['sold'], $money[Units::key($hens->unit, $hens)]['produce'], $money[Units::key($hens->unit, $hens)]['left']]);
        $this->assertSame([7000, 120000, 9000], [$money[Units::key($pond)]['other'], $money[Units::key($pond, $cycle)]['sold'], $money['']['care']]);
        $this->assertCount(5, $money);

        // The same as the whole books, less what has nothing to do with animals.
        $sum = UnitMoney::sum($money);
        $this->assertSame([5020000 + 55000 + 7000 + 9000, 364400 + 120000], [$sum['cost'], $sum['income']]);

        $rows = Books::rows($this->business, null, '2026-12-22');
        $this->assertSame([Units::key($cow), Units::key($hens->unit, $hens), Units::key($pond, $cycle), Units::key($pond), ''], $rows->keys()->all());
        $still = Books::still($rows);
        $this->assertStringContainsString('লালী ১টি', $still);
        $this->assertStringContainsString('আন্দাজ ৪০০টি', $still);
        $this->assertCount(2, UnitMoney::lines($this->business, $cow, null, null, '2026-12-22', 50));
        $this->assertSame([], UnitMoney::of($this->business, '2026-11-01', '2026-11-30'));
    }

    public function test_cost_of_an_egg_and_a_litre(): void
    {
        $hens = $this->hens(100);
        $this->spend('5140', 60000, ['operation_id' => $hens->operation_id]);
        $this->record($hens, 'eggs', ['qty' => 80, 'broken' => 5]);
        $this->assertSame(['egg' => '৳৭.৫০'], $this->facts($hens));

        $cow = $this->cow();
        $this->assertSame([], $this->facts($cow));
        $this->spend('5140', 40000, ['asset_id' => $cow->asset_id]);
        $this->record($cow, 'milk', ['morning' => 5, 'evening' => 3]);
        $this->assertSame(['litre' => '৳৫০.০০'], $this->facts($cow));
        // Outside the days looked at.
        $this->assertSame([], $this->facts($cow, '2026-12-01', '2026-12-10'));
    }

    public function test_growth_of_an_animal_between_two_weighings(): void
    {
        $cow = $this->cow();
        $this->trade('buy', $cow, ['qty' => '100', 'amount_paisa' => 5000000], ['done_on' => '2026-12-02']);
        $this->assertStringContainsString('দুই দিনের ওজন', $this->needs($cow)[0]);
        $this->record($cow, 'weight', ['qty' => 120, 'done_on' => '2026-12-20']);
        $this->assertStringContainsString('খাবারের পরিমাণ', $this->needs($cow)[0]);
        $this->record($cow, 'feed', ['name' => 'ভুসি', 'qty' => 50, 'unit' => 'kg', 'done_on' => '2026-12-10', 'source' => 'bought', 'cost_paisa' => 200000, 'payment_account_id' => $this->account('1010')]);
        $this->record($cow, 'feed', ['name' => 'ঘাস', 'qty' => 1, 'unit' => 'maund', 'done_on' => '2026-12-11']);
        // After the last weighing: not in it.
        $this->record($cow, 'feed', ['name' => 'ভুসি', 'qty' => 99, 'unit' => 'kg', 'done_on' => '2026-12-21']);

        // The price of the cow is no cost of growth: 2,000 taka for 20 kg; 90 kg of feed.
        $this->assertSame(['kg' => '৳১০০.০০', 'fcr' => '৪.৫ কেজি'], $this->facts($cow));
        $this->record($cow, 'feed', ['name' => 'ঘাস', 'qty' => 2, 'unit' => 'bundle', 'done_on' => '2026-12-12']);
        $this->assertSame(['kg' => '৳১০০.০০'], $this->facts($cow));
        $this->assertStringContainsString('কেজিতে লেখা নেই', $this->needs($cow)[0]);
    }

    public function test_growth_of_a_batch_with_what_was_sold_and_what_is_left(): void
    {
        $hens = $this->hens(100);
        $this->record($hens, 'feed', ['name' => 'ফিড', 'qty' => 200, 'unit' => 'kg', 'done_on' => '2026-12-05', 'source' => 'bought', 'cost_paisa' => 1000000, 'payment_account_id' => $this->account('1010')]);
        $this->record($hens, 'weight', ['qty' => 1.5, 'done_on' => '2026-12-20']);
        $this->assertStringContainsString('শুরুর ওজন', $this->needs($hens)[0]);
        $this->record($hens, 'weight', ['qty' => 0.5, 'done_on' => '2026-12-03']);
        $this->record($hens, 'death', ['heads' => 10, 'done_on' => '2026-12-06']);
        $this->trade('sale', $hens, ['heads' => 40, 'qty' => '50', 'amount_paisa' => 800000], ['done_on' => '2026-12-15']);

        // 50 kg sold + 50 x 1.5 kg there - 100 x 0.5 kg at the start = 75 kg; 200 kg of feed, 10,000 taka.
        $this->assertSame(['kg' => '৳১৩৩.৩৩', 'fcr' => '২.৬৭ কেজি'], $this->facts($hens));
        $this->trade('sale', $hens, ['heads' => 1, 'amount_paisa' => 30000], ['done_on' => '2026-12-16']);
        $this->assertStringContainsString('ওজন লেখা নেই', $this->needs($hens)[0]);
    }

    public function test_fish_by_kind_and_said_to_be_an_estimate(): void
    {
        // 6 kg and 3 kg at the start; 300 and 100 fish.
        $cycle = $this->cycle();
        [$rui, $katla] = $cycle->kinds()->get()->all();
        $this->spend('5140', 90000, ['operation_id' => $cycle->operation_id, 'day' => '2026-12-05']);
        $this->record($cycle, 'weight', ['qty' => 0.1, 'kind_id' => $rui->id]);
        $this->assertStringContainsString('একটা ওজন লিখলে', $this->needs($cycle)[0]);
        $this->record($cycle, 'weight', ['qty' => 0.15, 'kind_id' => $katla->id]);

        // 30 + 15 - 9 = 36 kg.
        $this->assertSame(['kg' => '৳২৫.০০'], $this->facts($cycle));
        $said = Facts::of($this->business, $cycle->unit, $cycle, UnitMoney::NONE, null, '2026-12-22')['facts'][0]['from'];
        $this->assertStringContainsString('আন্দাজ', end($said));
    }

    public function test_the_weight_written_with_the_price_of_chicks_is_the_start(): void
    {
        $hens = $this->hens(100, ['why' => 'bought']);
        $this->trade('buy', $hens, ['heads' => 100, 'qty' => '4', 'amount_paisa' => 500000], ['counted' => true, 'done_on' => '2026-12-01']);
        $this->spend('5140', 96000, ['operation_id' => $hens->operation_id, 'day' => '2026-12-05']);
        $this->record($hens, 'weight', ['qty' => 1]);
        $this->assertSame(['kg' => '৳১০.০০'], $this->facts($hens));
        $this->assertSame(100, Heads::of($hens)->alive);
    }

    /** @return array<string, string> */
    private function facts(LivestockUnit|LivestockBatch $of, ?string $from = null, string $to = '2026-12-22'): array
    {
        [$unit, $batch] = $of instanceof LivestockBatch ? [$of->unit, $of] : [$of, null];

        return array_column(Facts::of($this->business, $unit, $batch, UnitMoney::of($this->business, $from, $to)[Units::key($unit, $batch)] ?? UnitMoney::NONE, $from, $to)['facts'], 'value', 'key');
    }

    /** @return list<string> */
    private function needs(LivestockUnit|LivestockBatch $of): array
    {
        [$unit, $batch] = $of instanceof LivestockBatch ? [$of->unit, $of] : [$of, null];

        return Facts::of($this->business, $unit, $batch, UnitMoney::NONE, null, '2026-12-22')['needs'];
    }

    /** An expense of the general form; without a code on treatment of animals. @param array<string, string> $tags */
    private function spend(?string $code, int $paisa, array $tags): void
    {
        $account = $code === null ? (string) SystemAccounts::ensure($this->business, '5982')->id : $this->account($code);
        CategoryVouchers::record($this->business, 'expense', $tags + ['voucher_date' => $tags['day'] ?? '2026-12-20', 'lines' => [['account_id' => $account, 'amount_paisa' => $paisa]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => $paisa]]], (string) $this->user->id);
    }
}
