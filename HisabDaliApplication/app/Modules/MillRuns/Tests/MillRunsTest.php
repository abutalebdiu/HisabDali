<?php

namespace App\Modules\MillRuns\Tests;

use App\Models\Operation;
use App\Modules\Ledger\Support\Money;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\MillRuns\Support\Kilos;
use App\Modules\MillRuns\Support\MillFigures;
use App\Modules\MillRuns\Support\RunView;
use App\Modules\MillRuns\Support\Runs;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M61.01 Drying and milling: stock, value, undo, the pages and who may. Added by hand (batch 37). */
class MillRunsTest extends TestCase
{
    use MillSetup;
    use RefreshDatabase;

    public function test_rice_takes_what_the_paddy_cost_less_the_price_of_the_rest_to_the_paisa(): void
    {
        // 1000 kg at ৳1,233 a maund: ৳30,825.
        $this->buy('paddy', 1000, 1233);
        $this->assertSame([1000000, 3082500], $this->held('paddy'));
        $run = $this->mill(700, 455, ['bran' => [50, 15.5], 'broken' => [20.5, 27], 'husk' => [140, 0]]);

        // 700/1000 of it: ৳21,577.50.
        $this->assertSame([300000, 924750], $this->held('paddy'));
        $this->assertSame([50000, 77500], $this->held('bran'));
        $this->assertSame([20500, 55350], $this->held('broken'));
        $this->assertSame([140000, 0], $this->held('husk'));
        $this->assertSame([455000, 2157750 - 77500 - 55350], $this->held('rice'));
        $this->assertBooksHoldTheStock();
        // The voucher says the worth once.
        $this->assertSame(2157750, (int) $run->voucher->total_paisa);
        $this->assertStringStartsWith('MN', (string) $run->voucher->number);
        $this->assertSame('completed', $run->operation->refresh()->status);
        $this->assertSame(Operation::MILL_RUN, $run->operation->operation_type);
        // No profit and no loss is made by milling.
        $this->assertSame(0, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->whereIn('a.account_type', ['income', 'expense'])->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n'));

        $f = RunView::of($this->business, $run);
        $this->assertSame([700000, 665500, 34500, 455000], [$f['in'], $f['out'], $f['lost'], $f['rice']]);
        $this->assertSame([65.0, 7.1, 2.9, 20.0], array_column($f['lines'], 'pct'));
        $this->assertSame(['paddy' => 700000, 'rice' => 455000], MillFigures::milled($this->business, '2026-12-01', '2026-12-31'));
        $this->assertSame(['paddy' => 0, 'rice' => 0], MillFigures::milled($this->business, '2026-11-01', '2026-11-30'));
        // The last prices stand in the next form.
        $this->assertSame('15.50', Runs::lastPrices($this->business)[$this->goods['bran']]);
    }

    public function test_all_paddy_milled_leaves_no_paisa_behind(): void
    {
        $this->buy('paddy', 333, 1111);
        [, $cost] = $this->held('paddy');
        $this->mill(333, 211, ['bran' => [33, 13.37]]);
        $this->assertSame([0, 0], $this->held('paddy'));
        $this->assertSame($cost, $this->held('rice')[1] + $this->held('bran')[1]);
        $this->assertBooksHoldTheStock();
    }

    public function test_drying_keeps_the_worth_and_reckons_the_moisture(): void
    {
        $this->buy('wet_paddy', 1000, 1000);
        $run = $this->dry(1000, 920, more: ['days' => 3, 'moisture_from' => '20', 'moisture_to' => '14', 'way' => 'sun']);
        $this->assertSame([0, 0], $this->held('wet_paddy'));
        $this->assertSame([920000, 2500000], $this->held('paddy'));
        // 1000 x 80 / 86 = 930.233 kg.
        $this->assertSame(['want' => 930233, 'more' => -10233], RunView::of($this->business, $run)['dry']);
        $page = $this->clean($this->get(route('panel.mill_runs.show', $run)));
        $page->assertSee('১০.২৩৩ কেজি কম')->assertSee('চাতালে রোদে')->assertSee('৩ দিন');

        // A mill that keeps only one kind of paddy: the same item goes out and comes in.
        $this->dry(400, 390, more: ['item_id' => $this->goods['paddy']]);
        $this->assertSame([910000, 2500000], $this->held('paddy'));
        $this->assertBooksHoldTheStock();
    }

    public function test_what_is_refused(): void
    {
        $this->buy('paddy', 100, 1000);
        $this->assertSame('more_out', $this->refusal(fn () => $this->mill(100, 90, ['bran' => [10.001, 1]])));
        $this->assertSame('beside', $this->refusal(fn () => $this->mill(100, 60, ['bran' => [20, 200]])));
        $this->assertSame('good', $this->refusal(fn () => $this->mill(100, 60, more: ['out_item_id' => $this->goods['bran']])));
        $this->assertSame('good', $this->refusal(fn () => $this->mill(100, 60, more: ['item_id' => $this->goods['rice']])));
        $this->assertSame('day_ahead', $this->refusal(fn () => $this->mill(100, 60, day: '2026-12-23')));
        $twice = ['beside' => [['item_id' => $this->goods['bran'], 'qty' => 1000, 'price_paisa' => 0], ['item_id' => $this->goods['bran'], 'qty' => 1000, 'price_paisa' => 0]]];
        $this->assertSame('twice', $this->refusal(fn () => $this->mill(100, 60, more: $twice)));
        // Nothing is left of a refused one.
        $this->assertSame(0, MillRun::query()->count() + Operation::query()->where('operation_type', Operation::MILL_RUN)->count());
        // All by-products exactly worth what the paddy cost: the rice costs nothing, not less.
        $run = $this->mill(100, 60, ['bran' => [25, 100]]);
        $this->assertSame([60000, 0], $this->held('rice'));
        $this->assertSame(0, RunView::of($this->business, $run)['rice_value']);
    }

    public function test_the_same_form_twice_is_one_run(): void
    {
        $this->buy('paddy', 200, 1000);
        $key = (string) Str::uuid();
        $a = $this->mill(100, 60, more: ['form_key' => $key]);
        $b = $this->mill(100, 60, more: ['form_key' => $key]);
        $this->assertTrue($a->is($b));
        $this->assertSame([60000, 125000 * 2], $this->held('rice'));
    }

    public function test_taking_back_puts_all_where_it_was_and_is_refused_when_the_rice_is_gone(): void
    {
        $this->buy('paddy', 400, 1000);
        $before = $this->held('paddy');
        $run = $this->mill(400, 250, ['bran' => [30, 10]]);
        $this->post(route('panel.mill_runs.undo', $run), ['reason' => 'ভুল ওজন লেখা হয়েছিল'])->assertRedirect(route('panel.mill_runs.show', $run))->assertSessionHasNoErrors();
        $this->assertSame([$before, [0, 0], [0, 0]], [$this->held('paddy'), $this->held('rice'), $this->held('bran')]);
        $this->assertSame([MillRun::UNDONE, 'cancelled'], [$run->refresh()->state, $run->operation->status]);
        $this->clean($this->get(route('panel.mill_runs.show', $run)))->assertSee('ভুল ওজন লেখা হয়েছিল');
        $this->assertSame('undone', $this->refusal(fn () => Runs::undo($run, 'আবার বাতিল করতে চাই', null)));
        $this->assertBooksHoldTheStock();
        $this->assertSame(['paddy' => 0, 'rice' => 0], MillFigures::milled($this->business, '2026-12-01', '2026-12-31'));

        // The rice has left the store: not allowed below zero.
        $run = $this->mill(400, 250);
        $this->business->forceFill(['settings' => array_replace((array) $this->business->settings, ['allow_negative_stock' => false])])->save();
        \App\Modules\Stock\Support\StockService::move($this->business->refresh(), [['item' => $this->goods['rice'], 'store' => (string) \App\Modules\Stock\Support\Stores::ensureDefault($this->business)->id, 'type' => 'damage_out', 'qty_base' => 240000]], $run, '2026-12-16', reason: 'নষ্ট', userId: (string) $this->user->id);

        try {
            Runs::undo($run, 'ভুল ওজন লেখা হয়েছিল', (string) $this->user->id);
            $this->fail('The rice is gone.');
        } catch (StockException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        $this->assertSame(MillRun::DONE, $run->refresh()->state);
        $this->post(route('panel.mill_runs.undo', $run), ['reason' => 'ভুল ওজন লেখা হয়েছিল'])->assertRedirect()->assertSessionHas('error');
    }

    public function test_taking_back_after_the_average_moved_leaves_the_books_and_the_store_agreed(): void
    {
        $this->buy('paddy', 400, 1000);
        $first = $this->mill(313, 199, ['bran' => [31.007, 10.33]]);
        $this->buy('paddy', 700, 1333, '2026-12-15');
        $second = $this->mill(500, 333, ['bran' => [47.7, 17.77]], '2026-12-16');
        Runs::undo($first, 'ভুল ওজন লেখা হয়েছিল', (string) $this->user->id);
        $this->assertBooksHoldTheStock();
        $this->assertSame([[600000, 333000, 47700], $this->net('1200')], [array_map(fn (string $k) => $this->held($k)[0], ['paddy', 'rice', 'bran']), array_sum(array_map(fn (string $k) => $this->held($k)[1], ['paddy', 'rice', 'bran']))]);
        Runs::undo($second, 'ভুল ওজন লেখা হয়েছিল', (string) $this->user->id);
        $this->assertBooksHoldTheStock();
        $this->assertSame([[0, 0], [0, 0], [1100000, 1000000 + 2332750]], [$this->held('rice'), $this->held('bran'), $this->held('paddy')]);
    }

    public function test_a_voucher_reversed_on_the_general_page_takes_its_run_along(): void
    {
        $this->buy('paddy', 400, 1000);
        $run = $this->mill(400, 250);
        Vouchers::reverse($run->voucher, 'সাধারণ পাতা থেকে বাতিল', (string) $this->user->id);
        $this->assertSame([MillRun::UNDONE, 'সাধারণ পাতা থেকে বাতিল', 'cancelled'], [$run->refresh()->state, $run->undo_reason, $run->operation->status]);
        $this->assertSame([400000, 1000000], $this->held('paddy'));
    }

    public function test_the_form_takes_bangla_digits_maunds_and_kilos(): void
    {
        $this->buy('paddy', 1000, 1000);
        $this->clean($this->get(route('panel.mill_runs.create', ['kind' => 'mill'])))->assertSee('কেজির দাম');
        $this->clean($this->get(route('panel.mill_runs.create', ['kind' => 'dry'])))->assertSee('আগে আর্দ্রতা');
        $this->post(route('panel.mill_runs.store'), ['form_key' => (string) Str::uuid(), 'kind' => 'mill', 'day' => '২০২৬-১২-২০', 'item_id' => $this->goods['paddy'], 'in_maunds' => '১০', 'in_kilos' => '২০.৫', 'out_item_id' => $this->goods['rice'], 'out_kilos' => '২৭০',
            'beside' => [['item_id' => $this->goods['bran'], 'qty' => '৩৫', 'price' => '১৬.৫০'], ['item_id' => $this->goods['husk'], 'qty' => '', 'price' => '']], 'way' => 'parboiled', 'note' => 'প্রথম'])->assertSessionHasNoErrors()->assertRedirect();
        $run = MillRun::query()->firstOrFail();
        $this->assertSame(['420.500', '2026-12-20', 'parboiled'], [$run->qty, $run->day->toDateString(), $run->way]);
        $this->assertSame([270000, 35000, 57750, 0], [$this->held('rice')[0], ...$this->held('bran'), $this->held('husk')[0]]);

        $bad = ['form_key' => (string) Str::uuid(), 'kind' => 'dry', 'day' => '2026-12-20', 'item_id' => $this->goods['paddy'], 'out_item_id' => $this->goods['paddy'], 'moisture_from' => '14', 'moisture_to' => '20', 'out_kilos' => '5'];
        $this->post(route('panel.mill_runs.store'), $bad)->assertSessionHasErrors(['in_kilos', 'moisture_to']);
        $this->from(route('panel.mill_runs.create'))->post(route('panel.mill_runs.store'), ['moisture_from' => null, 'moisture_to' => null, 'in_kilos' => '4'] + $bad)->assertRedirect(route('panel.mill_runs.create'))->assertSessionHasErrors('out_qty');
        // A list where a form has one value.
        $this->post(route('panel.mill_runs.store'), ['in_kilos' => ['4'], 'item_id' => ['x'], 'note' => ['x']] + $bad)->assertSessionHasErrors(['in_kilos', 'item_id', 'note']);
        $this->clean($this->get(route('panel.mill_runs.create', ['kind' => 'dry'])));
    }

    public function test_a_planned_run_is_a_note_until_it_is_done(): void
    {
        $this->buy('paddy', 1000, 1000);
        $this->post(route('panel.mill_runs.plan'), ['form_key' => (string) Str::uuid(), 'kind' => 'mill', 'day' => '2026-12-24', 'item_id' => $this->goods['paddy'], 'maunds' => '১২'])->assertSessionHasNoErrors()->assertRedirect(route('panel.mill_runs.index'));
        $plan = MillRun::query()->firstOrFail();
        $this->assertSame([MillRun::PLANNED, '480.000', null], [$plan->state, $plan->qty, $plan->voucher_id]);
        $this->assertSame(1000000, $this->held('paddy')[0]);
        $this->clean($this->get(route('panel.mill_runs.index')))->assertSee('সামনের কাজ')->assertSee('১২ মণ');
        $this->clean($this->get(route('panel.mill_runs.create', ['run' => $plan->id])))->assertSee('value="৪৮০"', false);

        $run = $this->mill(480, 300, more: ['run_id' => (string) $plan->id, 'day' => '2026-12-22']);
        $this->assertTrue($plan->is($run));
        $this->assertSame([MillRun::DONE, 'completed'], [$run->refresh()->state, $run->operation->status]);
        $this->get(route('panel.mill_runs.create', ['run' => $plan->id]))->assertNotFound();
        $this->assertSame('planned', $this->refusal(fn () => $this->mill(100, 60, more: ['run_id' => (string) $plan->id])));

        $this->post(route('panel.mill_runs.plan'), ['form_key' => (string) Str::uuid(), 'kind' => 'dry', 'day' => '2026-12-21', 'item_id' => $this->goods['paddy'], 'kilos' => '10'])->assertSessionHasErrorsIn('plan', ['day']);
        $this->post(route('panel.mill_runs.plan'), ['form_key' => (string) Str::uuid(), 'kind' => 'dry', 'day' => '2026-12-22', 'item_id' => $this->goods['paddy'], 'kilos' => '10'])->assertSessionHasNoErrors();
        $drop = MillRun::query()->where('state', MillRun::PLANNED)->firstOrFail();
        $this->post(route('panel.mill_runs.drop', $drop))->assertRedirect(route('panel.mill_runs.index'));
        $this->assertSame([MillRun::DROPPED, 'cancelled'], [$drop->refresh()->state, $drop->operation->status]);
        $this->get(route('panel.mill_runs.show', $drop))->assertNotFound();
    }

    public function test_the_page_compares_only_with_his_own_earlier_runs(): void
    {
        $this->buy('paddy', 3000, 1000);
        $first = $this->mill(1000, 650, day: '2026-12-11');
        $second = $this->mill(500, 315, day: '2026-12-12');
        $third = $this->mill(500, 330, day: '2026-12-13');
        $this->clean($this->get(route('panel.mill_runs.show', $first)))->assertSee('আগের কোনো হিসাব নেই');
        // (650 + 315) / 1500 = 64.3 %; now 66 %.
        $this->assertSame(['n' => 2, 'pct' => 64.3], MillFigures::ownAverage($this->business, $third));
        $this->clean($this->get(route('panel.mill_runs.show', $third)))->assertSee('৬৬%')->assertSee('৬৪.৩%')->assertSee('১.৭ বেশি')->assertSee('২৬.৪ কেজি');
        $this->clean($this->get(route('panel.mill_runs.show', $second)))->assertSee('২ কম');
    }

    public function test_the_costs_of_the_month_come_as_a_second_figure(): void
    {
        $this->buy('paddy', 2000, 1000);
        $run = $this->mill(500, 325, day: '2026-12-11');
        $this->mill(1000, 640, day: '2026-12-12');
        $this->assertNull(RunView::of($this->business, $run)['costs']);
        $this->clean($this->get(route('panel.mill_runs.show', $run)))->assertDontSee('বিদ্যুৎ, শ্রমিকসহ');
        $cost = fn (string $part, int $taka, string $day) => \App\Modules\MillCosts\Support\Costs::write($this->business, ['kind' => 'power', 'part' => $part, 'paisa' => $taka * 100, 'day' => $day, 'pay' => 'now', 'account_id' => $this->account('1010'), 'form_key' => (string) Str::uuid()], (string) $this->user->id);
        $cost('mill', 3000, '2026-12-20');
        $cost('storage', 9000, '2026-12-20');
        $cost('mill', 700, '2026-11-20');
        // 500 of the 1500 kilos of the month: ৳1,000 of ৳3,000.
        $this->assertSame(100000, RunView::of($this->business, $run)['costs']);
        // ৳12,500 / 325 = ৳38.46; with it ৳13,500 / 325 = ৳41.54.
        $this->clean($this->get(route('panel.mill_runs.show', $run)))->assertSee('৳৩৮.৪৬')->assertSee('৳৪১.৫৪');

        // What electricity and labour cost is for who may see costs.
        $this->only(['agri.rice_mill.mill.view', 'core.purchase.purchase.view']);
        $this->clean($this->get(route('panel.mill_runs.show', $run)))->assertSee('৳৩৮.৪৬')->assertDontSee('৳৪১.৫৪')->assertDontSee('৳১,০০০');
    }

    public function test_who_may_and_what_a_helper_does_not_see(): void
    {
        $this->buy('paddy', 1000, 1000);
        $run = $this->mill(400, 250, ['bran' => [30, 10]]);
        $cost = Money::show(1000000);
        $this->get(route('panel.mill_runs.show', $run))->assertSee($cost);

        $this->only(['agri.rice_mill.mill.view']);
        $this->clean($this->get(route('panel.mill_runs.show', $run)))->assertDontSee($cost)->assertDontSee('৳');
        $this->clean($this->get(route('panel.mill_runs.index')))->assertDontSee('ভাঙালাম');
        $this->clean($this->get(route('panel.mill_runs.report')))->assertDontSee('৳');
        $this->get(route('panel.mill_runs.create'))->assertForbidden();
        $this->post(route('panel.mill_runs.store'), [])->assertForbidden();
        $this->post(route('panel.mill_runs.undo', $run), ['reason' => 'ভুল ওজন লেখা হয়েছিল'])->assertForbidden();
        $this->get(route('panel.mill_settings.edit'))->assertForbidden();
        $this->get(route('panel.mill_runs.export', 'report'))->assertForbidden();

        $this->only(['agri.rice_mill.mill.view', 'agri.rice_mill.mill.record']);
        $this->clean($this->get(route('panel.mill_runs.create')));
        $this->only(['core.sales.sale.view']);
        $this->get(route('panel.mill_runs.index'))->assertForbidden();

        // Another mill sees nothing of it.
        [$other, $theirs] = $this->owner('ricemill');
        $this->millOn($theirs);
        $this->asMember($other, $theirs);
        $this->get(route('panel.mill_runs.show', $run))->assertNotFound();
        $this->post(route('panel.mill_runs.undo', $run), ['reason' => 'ভুল ওজন লেখা হয়েছিল'])->assertNotFound();
    }

    public function test_a_maund_of_his_own_and_every_page_in_english(): void
    {
        $this->englishNames();
        $unit = fn (string $key) => DB::table('units')->where('key', $key)->value('id');
        \App\Models\UnitConversion::query()->create(['from_unit_id' => $unit('maund'), 'to_unit_id' => $unit('kg'), 'factor' => '42', 'scope' => 'business', 'business_id' => $this->business->id, 'valid_from' => '2026-12-01']);
        $this->assertSame(42000, Kilos::maund($this->business));
        $this->buy('paddy', 840, 1000);
        $this->buy('wet_paddy', 420, 900);
        $this->assertSame([840000, 2000000], $this->held('paddy'));
        $mill = $this->mill(420, 270, ['bran' => [20, 10]], more: ['way' => 'raw']);
        $dry = $this->dry(420, 400, more: ['moisture_from' => '18', 'moisture_to' => '14', 'days' => 2]);
        $this->mill(420, 275, day: '2026-12-16');
        Runs::plan($this->business, ['form_key' => (string) Str::uuid(), 'kind' => 'dry', 'day' => '2026-12-23', 'item_id' => $this->goods['wet_paddy'], 'qty' => 84000], (string) $this->user->id);

        foreach ([route('panel.mill_runs.index'), route('panel.mill_runs.index', ['kind' => 'dry']), route('panel.mill_runs.create', ['kind' => 'mill']), route('panel.mill_runs.create', ['kind' => 'dry']), route('panel.mill_runs.show', $mill), route('panel.mill_runs.show', $dry), route('panel.mill_runs.report'), route('panel.mill_settings.edit')] as $url) {
            $this->english($url);
        }

        foreach (['runs', 'report'] as $what) {
            $this->clean($this->get(route('panel.mill_runs.print', $what)))->assertDontSee('০১৭');
            $this->get(route('panel.mill_runs.export', $what))->assertOk();
        }
    }
}
