<?php

namespace App\Modules\FatCosts\Tests;

use App\Modules\DairyCosts\Models\DairyFeeding;
use App\Modules\FatCattle\Support\FatBuys;
use App\Modules\FatCosts\Support\FatBook;
use App\Modules\FatCosts\Support\LabourShares;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Records;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Vouchers\Support\Vouchers;
use App\Models\Account;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M59.02 Feed, treatment and labour of cattle fattening. Added by hand (batch 36). */
class FatCostsTest extends TestCase
{
    use FatFarmSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function form(array $data = []): array
    {
        return $data + ['form_key' => (string) Str::uuid(), 'done_on' => '২০২৬-১২-২২', 'name' => 'ভুসি', 'qty' => '১০', 'unit' => 'kg', 'who' => 'all', 'split' => 'alike', 'source' => 'none'];
    }

    /** @return array<string, float> name => kilos of the last feeding */
    private function got(string $food): array
    {
        return LivestockRecord::query()->standing()->where('kind', 'feed')->where('details->name', $food)->with('unitRow.asset')->get()->mapWithKeys(fn ($r) => [$r->unitRow->asset->name => (float) $r->qty])->sortKeys()->all();
    }

    public function test_feed_for_all_for_a_lot_and_by_weight(): void
    {
        $lot = $this->lot('কোরবানি ২০২৭');
        $a = $this->bull('রাজা', $lot, 200);
        $b = $this->bull('বাদশা', $lot, 300);
        $c = $this->bull('খাসি', null, null);
        $this->get(route('panel.fat_costs.feed.index'))->assertOk()->assertSee('কোরবানি ২০২৭ (২টা)')->assertSee(__('fat_costs.feed.splits.weight'));
        $bought = $this->form(['source' => 'bought', 'cost' => '৫০০', 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $this->post(route('panel.fat_costs.feed.store'), $bought)->assertSessionHasNoErrors()->assertRedirect(route('panel.fat_costs.feed.index', ['day' => '2026-12-22']));
        $this->post(route('panel.fat_costs.feed.store'), $bought)->assertSessionHasNoErrors();
        $this->assertSame([1, 3, 50000], [DairyFeeding::query()->count(), LivestockRecord::query()->where('kind', 'feed')->count(), $this->balance('5981')]);

        $this->post(route('panel.fat_costs.feed.store'), $this->form(['who' => 'lot:'.$lot, 'name' => 'দানাদার', 'split' => 'weight']))->assertSessionHasNoErrors();
        $this->assertSame(['বাদশা' => 6.0, 'রাজা' => 4.0], $this->got('দানাদার'));
        // One that was never weighed counts at the average of the others.
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['name' => 'খড়', 'split' => 'weight', 'qty' => '15']))->assertSessionHasNoErrors();
        $this->assertSame(['খাসি' => 5.0, 'বাদশা' => 6.0, 'রাজা' => 4.0], $this->got('খড়'));
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['who' => 'chosen', 'name' => 'খৈল', 'split' => 'own', 'units' => [(string) $a->id, (string) $b->id], 'shares' => [(string) $a->id => '৩', (string) $b->id => '১', (string) $c->id => '9']]))->assertSessionHasNoErrors();
        $this->assertSame(['বাদশা' => 2.5, 'রাজা' => 7.5], $this->got('খৈল'));
        // Shares that were typed count only when he says so.
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['name' => 'লবণ', 'qty' => '3', 'shares' => [(string) $a->id => '5']]))->assertSessionHasNoErrors();
        $this->assertSame(['খাসি' => 1.0, 'বাদশা' => 1.0, 'রাজা' => 1.0], $this->got('লবণ'));

        $this->post(route('panel.fat_costs.feed.store'), $this->form(['who' => 'chosen']))->assertSessionHasErrors('units');
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['who' => 'milking']))->assertSessionHasErrors('who');
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['who' => 'lot:'.Str::uuid()]))->assertSessionHasErrors('who');
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['split' => '']))->assertSessionHasErrors('split');
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['who' => 'chosen', 'split' => 'weight', 'units' => [(string) $c->id]]))->assertSessionHasErrors('split');
    }

    /** The doctor's bill comes after the bull was sold (batch 51). */
    public function test_a_bill_for_an_animal_that_is_sold_is_its_cost(): void
    {
        $bull = $this->bull('রাজা', null, 200);
        $this->trade('sale', $bull, ['heads' => 1, 'amount_paisa' => 9000000], ['done_on' => '2026-12-22']);
        $this->assertSame('sold', $bull->asset()->first()->status);
        $this->get(route('panel.fat_cattle.show', $bull))->assertOk()->assertSee('পরে আসা বিল লিখুন');
        $this->get(route('panel.expenses.create', ['asset' => $bull->asset_id]))->assertOk()->assertSee('value="'.$bull->asset_id.'"', false);
        $id = fn (string $code) => (string) Account::query()->where('code', $code)->value('id');
        $form = ['voucher_date' => '2026-12-22', 'asset_id' => (string) $bull->asset_id, 'lines' => [['account_id' => $id('5290'), 'amount' => '500']], 'payments' => [['account_id' => $id('1010'), 'amount' => '500']]];
        $this->post(route('panel.expenses.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(50000, (int) DB::table('ledger_lines')->where('asset_id', $bull->asset_id)->where('account_id', $id('5290'))->sum('debit'));
        $this->post(route('panel.incomes.store'), $form)->assertSessionHasErrors();
    }

    public function test_the_same_as_yesterday_follows_the_lot_and_all_of_it_goes_back(): void
    {
        $lot = $this->lot();
        $a = $this->bull('রাজা', $lot, 200);
        $this->bull('বাদশা', $lot, 300);
        $item = $this->feed('ভুসি', '100', '50');
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['done_on' => '2026-12-21', 'who' => 'lot:'.$lot, 'split' => 'weight', 'source' => 'stock', 'item_id' => (string) $item->id, 'stock_location_id' => $this->store()]))->assertSessionHasNoErrors();
        $this->bull('নতুন', $lot, 500, ['got_on' => '2026-12-22']);
        $this->record($a, 'weight', ['done_on' => '2026-12-22', 'qty' => 210]);
        $again = ['form_key' => (string) Str::uuid(), 'day' => '2026-12-22', 'feedings' => DairyFeeding::query()->pluck('id')->all()];
        $this->get(route('panel.fat_costs.feed.index'))->assertOk()->assertSee(__('dairy_costs.feed.again'));
        $this->post(route('panel.fat_costs.feed.repeat'), $again)->assertSessionHasNoErrors()->assertRedirect(route('panel.fat_costs.feed.index', ['day' => '2026-12-22']));
        $this->post(route('panel.fat_costs.feed.repeat'), $again)->assertSessionHasNoErrors();
        $today = DairyFeeding::query()->where('done_on', '2026-12-22')->sole();
        $this->assertSame([80.0, 100000, 3, true, 'lot'], [$this->stock($item), $this->balance('5981'), $today->records()->count(), $today->by_weight, $today->who]);
        $this->assertEqualsWithDelta(10 * 210 / 1010, (float) $today->records()->where('livestock_unit_id', $a->id)->value('qty'), 0.001);
        $this->get(route('panel.fat_costs.feed.show', $today))->assertOk()->assertSee(__('fat_costs.feed.by_weight'));
        $this->post(route('panel.fat_costs.feed.undo', $today), ['reason' => 'আজ ভুসি দেওয়া হয়নি'])->assertSessionHasNoErrors()->assertRedirect(route('panel.fat_costs.feed.index', ['day' => '2026-12-22']));
        $this->assertSame([90.0, 50000], [$this->stock($item), $this->balance('5981')]);
    }

    public function test_treatment_keeps_the_days_of_the_packet_for_meat(): void
    {
        $a = $this->bull('রাজা');
        $form = ['form_key' => (string) Str::uuid(), 'cow' => (string) $a->id, 'done_on' => '2026-12-22', 'seen' => 'জ্বর', 'name' => 'ওষুধ ক', 'wait' => ['meat' => '১৪'], 'source' => 'bought', 'cost' => '৬৫০.৫০', 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
        $this->get(route('panel.fat_costs.health.create', ['cow' => $a->id]))->assertOk();
        $this->post(route('panel.fat_costs.health.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.fat_costs.health.index', ['cow' => $a->id]));
        $this->assertSame([65050, '2027-01-05'], [$this->balance('5982', (string) $a->asset_id), Records::waiting($a)['meat']['until']]);
        $this->get(route('panel.fat_costs.health.index'))->assertOk()->assertSee(__('fat_costs.health.no_sale'))->assertSee('ওষুধ ক');
        $this->post(route('panel.fat_costs.health.store'), ['wait' => ['meat' => 'অনেক']] + $form)->assertSessionHasErrors('wait.meat');
    }

    public function test_labour_goes_by_the_days_each_was_there_and_the_gone_pay_for_themselves(): void
    {
        $a = $this->bull('রাজা', null, null, ['got_on' => '2026-11-01']);
        $b = $this->bull('বাদশা', null, null, ['got_on' => '2026-11-21']);
        $c = $this->bull('কালু', null, null, ['got_on' => '2026-11-01']);
        $this->trade('sale', $c, ['heads' => 1, 'amount_paisa' => 100], ['done_on' => '2026-11-10']);
        $q = ['account_id' => $this->account('5140'), 'amount' => '১০০০', 'from' => '২০২৬-১১-০১', 'to' => '2026-11-30'];
        $this->get(route('panel.fat_costs.labour', $q))->assertOk()->assertSee(__('fat_costs.labour.gone', ['list' => $c->label()]))->assertSee('৬০০.০০');
        $form = $q + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-05', 'payment_account_id' => $this->account('1010'), 'note' => 'রহিম'];
        $this->post(route('panel.fat_costs.labour.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.fat_costs.index'));
        $this->post(route('panel.fat_costs.labour.store'), $form)->assertSessionHasNoErrors();
        // 30, 10 and 10 days of 50.
        $this->assertSame([60000, 20000, 100000, 0], [$this->balance('5140', (string) $a->asset_id), $this->balance('5140', (string) $b->asset_id), $this->balance('5140'), $this->balance('5140', (string) $c->asset_id)]);
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'expense')->count());

        $rows = LabourShares::of($this->business, '2026-11-01', '2026-11-30', 100001);
        $this->assertSame(100001, array_sum(array_column($rows, 'paisa')));
        $this->assertSame([], LabourShares::of($this->business, '2026-10-01', '2026-10-31', 100));
        $this->post(route('panel.fat_costs.labour.store'), ['from' => '2026-10-01', 'to' => '2026-10-31', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('from');
        $this->post(route('panel.fat_costs.labour.store'), ['from' => '2025-01-01', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('to');
        $this->post(route('panel.fat_costs.labour.store'), ['amount' => 'কত', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('amount');
    }

    public function test_the_page_is_every_cost_in_the_books_also_after_one_was_taken_back(): void
    {
        $lot = $this->lot();
        $a = $this->bull('রাজা', $lot);
        $this->bull('বাদশা');
        $cash = $this->account('1010');
        $this->trade('buy', $a, ['heads' => 1, 'amount_paisa' => 8000000], ['counted' => true, 'done_on' => '2026-12-02', 'transport_paisa' => 50000, 'toll_paisa' => 40001, 'broker_paisa' => 30000]);
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['source' => 'bought', 'cost' => '1000.01', 'pay' => 'now', 'payment_account_id' => $cash]))->assertSessionHasNoErrors();
        $this->record($a, 'treatment', ['name' => 'ওষুধ', 'source' => 'bought', 'cost_paisa' => 20000, 'pay' => 'now', 'payment_account_id' => $cash]);
        $wage = LabourShares::write($this->business, ['form_key' => (string) Str::uuid(), 'account_id' => $this->account('5140'), 'amount_paisa' => 70001, 'from' => '2026-12-01', 'to' => '2026-12-20', 'done_on' => '2026-12-20', 'payment_account_id' => $cash], (string) $this->user->id);
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-20', 'lines' => [['account_id' => $this->account('5190'), 'amount_paisa' => 33333]], 'payments' => [['account_id' => $cash, 'amount_paisa' => 33333]]], (string) $this->user->id);

        $check = function () {
            $book = FatBook::of($this->business, '2026-12-01', '2026-12-31');
            $all = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.account_type', 'expense')->selectRaw('sum(l.debit) - sum(l.credit) as n')->value('n');
            $this->assertSame($all, $book['running'] + $book['trade']);
            $this->assertSame($book['sum']['keep'], (int) $book['rows']->sum(fn ($r) => $r->money['keep']));
            $this->assertSame($book['sum']['keep'], array_sum(array_map(fn ($l) => $l['money']['keep'], $book['lots'])));

            return $book;
        };
        $book = $check();
        $this->assertSame([100001, 20000, 70001, 0, 190002, 33333, 8120001], [$book['sum']['feed'], $book['sum']['care'], $book['sum']['labour'], $book['sum']['other'], $book['sum']['keep'], $book['loose_sum'], $book['trade']]);
        $this->get(route('panel.fat_costs.index'))->assertOk()->assertSee('২,২৩৩.৩৫')->assertSee('৮১,২০০.০১')->assertSee('কোনো ব্যাচে নয়');
        $this->get(route('panel.fat_costs.index', ['lot' => $lot]))->assertOk()->assertDontSee('বাদশা');
        foreach (['pdf', 'xlsx', 'csv'] as $f) {
            $this->get(route('panel.fat_costs.index', ['export' => $f]))->assertOk();
        }
        Vouchers::reverse($wage, 'ভুল মাসের বেতন', (string) $this->user->id);
        $this->assertSame([0, 120001], [($book = $check())['sum']['labour'], $book['sum']['keep']]);
    }

    public function test_a_helper_sees_no_money_and_another_farm_nothing(): void
    {
        $a = $this->bull('রাজা');
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['source' => 'bought', 'cost' => '777', 'pay' => 'now', 'payment_account_id' => $this->account('1010')]))->assertSessionHasNoErrors();
        $feeding = DairyFeeding::query()->sole();
        $this->only(['agri.livestock.unit.view', 'agri.livestock.record.create']);
        foreach ([route('panel.fat_costs.index'), route('panel.fat_costs.feed.index'), route('panel.fat_costs.feed.show', $feeding)] as $url) {
            $this->get($url)->assertOk()->assertDontSee('৭৭৭')->assertDontSee(__('fat_costs.whole_farm'));
        }
        $this->get(route('panel.fat_costs.index', ['export' => 'csv']))->assertForbidden();
        $this->get(route('panel.fat_costs.labour'))->assertForbidden();
        $this->post(route('panel.fat_costs.feed.undo', $feeding), ['reason' => 'ভুল করে লেখা'])->assertForbidden();
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['name' => 'ঘাস']))->assertSessionHasNoErrors();
        $this->only(['agri.livestock.unit.view']);
        $this->post(route('panel.fat_costs.feed.store'), $this->form())->assertForbidden();
        $this->get(route('panel.fat_costs.health.create'))->assertForbidden();

        [, $other] = $this->owner('cattle');
        $this->livestockOn($other);
        \App\Modules\Ledger\Support\BusinessBooks::setUp($other);
        $this->get(route('panel.fat_costs.index'))->assertOk()->assertDontSee('রাজা');
        $this->get(route('panel.fat_costs.feed.index'))->assertOk()->assertSee(__('fat_costs.no_animals'));
        $this->get(route('panel.fat_costs.feed.show', $feeding))->assertNotFound();
        $this->get(route('panel.fat_costs.health.index', ['cow' => $a->id]))->assertNotFound();
        [, $dairy] = $this->owner('dairy');
        $this->livestockOn($dairy);
        $this->get(route('panel.fat_costs.index'))->assertStatus(302);
    }

    public function test_every_page_in_both_languages(): void
    {
        $lot = $this->lot();
        $a = $this->bull('রাজা', $lot, 200);
        $this->bull('বাদশা', $lot, 250);
        \App\Modules\FatCosts\Database\Seeders\FatCostsDemo::fill($this->business, (string) $this->user->id);
        $n = DairyFeeding::query()->count();
        \App\Modules\FatCosts\Database\Seeders\FatCostsDemo::fill($this->business, (string) $this->user->id);
        $this->assertSame([$n, true], [DairyFeeding::query()->count(), $n > 3]);
        $q = ['account_id' => $this->account('5140'), 'amount' => '1000', 'from' => '2026-12-01', 'to' => '2026-12-20'];
        $pages = [route('panel.fat_costs.index'), route('panel.fat_costs.index', ['lot' => $lot]), route('panel.fat_costs.feed.index'), route('panel.fat_costs.feed.show', DairyFeeding::query()->first()), route('panel.fat_costs.health.index'), route('panel.fat_costs.health.index', ['cow' => $a->id]), route('panel.fat_costs.health.create'), route('panel.fat_costs.labour'), route('panel.fat_costs.labour', $q), route('panel.fat_profit.index'), route('panel.fat_profit.show', $a->id), route('panel.fat_profit.show', [$a->id, 'per_kg' => '500'])];
        foreach (['bn', 'en'] as $locale) {
            $this->language($locale);
            foreach ($pages as $url) {
                $html = (string) $this->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/])(fat_costs|fat_profit|fat_cattle|dairy_costs|care_plans|livestock|livestock_books|reports)\.[a-z_]+\.?[a-z_]*(?=[\s<"])/', preg_replace('/(href|action|name|id|src|value)="[^"]*"/', '', $html), $url);
            }
        }
    }

    public function test_the_page_of_an_animal_shows_cost_and_profit_only_to_who_may_see_it(): void
    {
        $a = $this->bull('রাজা', $this->lot(), 200);
        $this->trade('buy', $a, ['heads' => 1, 'amount_paisa' => 8000000], ['counted' => true, 'done_on' => '2026-12-02', 'toll_paisa' => 40000]);
        $this->record($a, 'treatment', ['name' => 'ওষুধ ক', 'source' => 'bought', 'cost_paisa' => 20000, 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $this->get(route('panel.fat_cattle.show', $a->id))->assertOk()->assertSee(__('fat_costs.so_far'))->assertSee('৮০,৬০০.০০')->assertSee(__('fat_profit.if.least'))->assertSee('ওষুধ ক');
        $this->only(['agri.livestock.unit.view', 'agri.livestock.record.create']);
        $this->get(route('panel.fat_cattle.show', $a->id))->assertOk()->assertSee('ওষুধ ক')->assertDontSee(__('fat_costs.so_far'))->assertDontSee(__('fat_profit.if.least'))->assertDontSee('৮০,৬০০');
    }

    public function test_the_table_goes_back_with_feedings_of_a_lot_in_it(): void
    {
        $lot = $this->lot();
        $this->bull('রাজা', $lot);
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['who' => 'lot:'.$lot]))->assertSessionHasNoErrors();
        $migration = require base_path('app/Modules/FatCosts/Database/Migrations/2027_01_10_103000_let_a_feeding_be_of_a_lot_or_by_weight.php');
        $migration->down();
        $this->assertSame(['chosen', false], [DB::table('dairy_feedings')->value('who'), \Illuminate\Support\Facades\Schema::hasColumn('dairy_feedings', 'fat_lot_id')]);
        $migration->up();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('dairy_feedings', 'by_weight'));
    }

    public function test_an_animal_bought_by_mistake_bears_no_labour(): void
    {
        $a = $this->bull('রাজা', $this->lot());
        $row = ['kind' => 'cow', 'sort' => 'bull', 'price_paisa' => 5000000];
        $buy = FatBuys::write($this->business, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-02', 'place' => 'haat', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'rows' => [$row, $row]], (string) $this->user->id);
        $this->assertCount(3, LabourShares::of($this->business, '2026-12-01', '2026-12-20', 100000));
        FatBuys::undo($buy, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        // They were never here: the whole wage is of the one that was.
        $rows = LabourShares::of($this->business, '2026-12-01', '2026-12-20', 100000);
        $this->assertSame([[(string) $a->id, 100000]], array_map(fn (array $r) => [(string) $r['unit']?->id, $r['paisa']], $rows));
    }

    /** Batch 51: feed of a past day is shared by the weights known on that day. */
    public function test_feed_of_a_past_day_goes_by_the_weights_of_that_day(): void
    {
        $lot = $this->lot();
        $a = $this->bull('রাজা', $lot, 200);
        $this->bull('বাদশা', $lot, 300);
        // Weighed for the first time after that day: that weight, not the average of the others.
        $c = $this->bull('কালু', $lot);
        $this->record($a, 'weight', ['done_on' => '2026-12-18', 'qty' => 240]);
        $this->record($a, 'weight', ['done_on' => '2026-12-22', 'qty' => 400]);
        $this->record($c, 'weight', ['done_on' => '2026-12-22', 'qty' => 460]);
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['done_on' => '2026-12-20', 'who' => 'lot:'.$lot, 'split' => 'weight']))->assertSessionHasNoErrors();
        $this->assertSame(['কালু' => 4.6, 'বাদশা' => 3.0, 'রাজা' => 2.4], $this->got('ভুসি'));
        $this->post(route('panel.fat_costs.feed.store'), $this->form(['name' => 'আজকের', 'qty' => '11.6', 'who' => 'lot:'.$lot, 'split' => 'weight']))->assertSessionHasNoErrors();
        $this->assertSame(['কালু' => 4.6, 'বাদশা' => 3.0, 'রাজা' => 4.0], $this->got('আজকের'));
    }
}
