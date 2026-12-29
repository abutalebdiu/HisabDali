<?php

namespace App\Modules\FurnitureMakes\Tests;

use App\Models\BusinessModule;
use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\FurnitureGoods\Support\Tallies;
use App\Modules\FurnitureGoods\Tests\FurnitureSetup;
use App\Modules\FurnitureMakes\Models\FurnitureMake;
use App\Modules\FurnitureMakes\Support\MakeFigures;
use App\Modules\FurnitureMakes\Support\Makes;
use App\Modules\FurnitureMakes\Support\Uses;
use App\Modules\FurnitureOrders\Support\FurnitureOrders;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Rates;
use App\Modules\WorkWages\Support\Reckon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M71.02, M71.04 Sawing, furniture for the showroom, goods used on orders: stock, books, refusals, taking back, pages and the report. Added by hand (batch 42). */
class FurnitureMakesTest extends TestCase
{
    use FurnitureSetup, RefreshDatabase;

    private int $buyers = 0;

    public function test_planks_are_worth_exactly_what_the_logs_were(): void
    {
        $this->stock('log', 30, 10000);
        // 10 of 30 cubic feet are ৳3,333.33; ৳100 of sawdust is kept; the rest is shared 5 : 2 by cubic feet.
        $make = $this->make(FurnitureMake::SAW, ['out' => $this->rows(['log' => 10]), 'in' => $this->rows(['plank' => 5, 'thin' => 2]), 'left' => [['item_id' => $this->goods['dust'], 'qty' => '20', 'taka' => '100']]]);
        $this->assertSame([[20000, 666667], [5000, 230952], [2000, 92381], [20000, 10000]], [$this->held('log'), $this->held('plank'), $this->held('thin'), $this->held('dust')]);
        $this->assertBooksHoldTheStock();
        $this->assertSame(0, $this->net('5010') + $this->net('5230') + $this->net('4090'));
        $f = MakeFigures::of([$make])[(string) $make->id];
        $this->assertSame(['70.0', 10000, 7000, 333333], [$f['percent'], $f['wood_out'], $f['wood_in'], $f['paisa']]);
        $this->assertSame(['furniture_run', 'FU'], [$make->voucher->voucher_type, substr($make->voucher->number, 0, 2)]);

        Makes::undo($make, 'Wrong measure', (string) $this->user->id);
        $this->assertSame([[30000, 1000000], [0, 0], [0, 0], [0, 0]], [$this->held('log'), $this->held('plank'), $this->held('thin'), $this->held('dust')]);
        $this->assertBooksHoldTheStock();
        $this->assertSame('undone', $this->refusal(fn () => Makes::undo($make->fresh(), 'Again', null)));
    }

    public function test_words_of_a_shop_that_is_not_closed_stay_when_the_owner_forgets(): void
    {
        $this->stock('log', 10, 9000);
        $make = $this->make(FurnitureMake::SAW, ['out' => $this->rows(['log' => 4]), 'in' => $this->rows(['plank' => 1]), 'note' => 'Kept words', 'more_ok' => true]);
        $tally = Tallies::save($this->business, ['form_key' => (string) Str::uuid(), 'kind' => 'log', 'item_id' => $this->goods['log'], 'day' => '2027-01-14', 'from_words' => 'Seller at the mill', 'note' => null, 'rows' => [['length' => '8', 'girth' => '40', 'pieces' => '1']]], (string) $this->user->id);
        $read = fn () => [DB::table('furniture_makes')->where('id', $make->id)->value('words'), DB::table('furniture_tallies')->where('id', $tally->id)->value('from_words')];
        $forget = function (): void {
            Makes::forget((string) $this->user->id);
            Tallies::forget((string) $this->user->id);
        };
        $kept = $read();
        $this->assertNotContains(null, $kept);
        $forget();
        $this->assertSame($kept, $read());
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        $forget();
        $this->assertSame([null, null], $read());
    }

    public function test_sums_are_shared_to_the_last_paisa(): void
    {
        $this->assertSame([34, 33, 33], Makes::share(100, [1, 1, 1]));
        $this->assertSame([0, 0], Makes::share(0, [5, 7]));

        foreach ([[100001, [333, 333, 334]], [99999999999, [99999999, 12345678, 1]], [7, [1000, 1, 1, 1]]] as [$total, $w]) {
            $this->assertSame($total, array_sum(Makes::share($total, $w)));
        }
    }

    public function test_more_wood_out_than_in_wants_a_yes(): void
    {
        $this->stock('log', 10, 9000);
        $data = ['out' => $this->rows(['log' => 4]), 'in' => $this->rows(['plank' => 5])];
        $this->assertSame('more_out', $this->refusal(fn () => $this->make(FurnitureMake::SAW, $data)));
        $this->asMember($this->user, $this->business);
        $form = ['form_key' => (string) Str::uuid(), 'kind' => 'saw', 'day' => '2027-01-14'] + $data;
        $this->from(route('panel.furniture_makes.create', ['kind' => 'saw']))->followingRedirects()->post(route('panel.furniture_makes.store'), $form)->assertSee('name="more_ok"', false);
        $this->post(route('panel.furniture_makes.store'), $form + ['more_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([5000, 360000], $this->held('plank'));
    }

    public function test_furniture_for_the_showroom_and_once_more(): void
    {
        $this->stock('plank', 20, 24000);
        $this->stock('screw', 2, 500);
        $this->asMember($this->user, $this->business);
        $form = ['form_key' => (string) Str::uuid(), 'kind' => 'show', 'day' => '২০২৭-০১-১৪', 'item_id' => $this->goods['chair'], 'qty' => '৪', 'out' => [['item_id' => $this->goods['plank'], 'qty' => '৩.৫'], ['item_id' => $this->goods['screw'], 'qty' => '০.২৫'], ['item_id' => '', 'qty' => '']]];
        $this->post(route('panel.furniture_makes.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.furniture_makes.store'), $form)->assertSessionHasNoErrors(); // the same form twice
        $make = FurnitureMake::query()->withoutGlobalScope('business')->sole();
        // 3.5 × ৳1,200 + 0.25 × ৳250.
        $this->assertSame([[4000, 426250], [16500, 1980000]], [$this->held('chair'), $this->held('plank')]);
        $this->clean($this->get(route('panel.furniture_makes.show', $make)))->assertSee('৳৪,২৬২.৫০')->assertSee('৳১,০৬৫.৬৩');

        $key = (string) Str::uuid();
        $this->post(route('panel.furniture_makes.again', $make), ['form_key' => $key])->assertSessionHas('success');
        $this->post(route('panel.furniture_makes.again', $make), ['form_key' => $key]);
        $this->assertSame([8000, 852500], $this->held('chair'));
        $this->assertBooksHoldTheStock();
        // 20 − 7 = 13 of plank is left: enough for three more, then it is said what is short.
        foreach ([1, 2, 3] as $n) {
            $this->post(route('panel.furniture_makes.again', $make), ['form_key' => (string) Str::uuid()]);
        }
        $this->post(route('panel.furniture_makes.again', $make), ['form_key' => (string) Str::uuid()])->assertSessionHas('error');
        $this->assertSame(20000, $this->held('chair')[0]);
    }

    public function test_goods_used_are_a_cost_of_the_order(): void
    {
        $this->stock('plank', 20, 24000);
        $this->stock('board', 10, 15000);
        [$one, $two] = [$this->order(), $this->order()];
        $id = (string) $this->user->id;
        $form = fn () => ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14'];
        $use = Uses::write($this->business, (string) $one->id, [['item_id' => $this->goods['plank'], 'm' => ['length' => '৮ ফুট', 'width' => '9', 'thick' => '1.5', 'pieces' => '10']], ['item_id' => $this->goods['board'], 'qty' => '1.5']], $form(), $id);
        Uses::write($this->business, (string) $two->id, $this->rows(['board' => 1]), $form(), $id);
        // 7.5 cubic feet × ৳1,200 + 1.5 × ৳1,500; and ৳1,500.
        $this->assertSame([(string) $one->id => 1125000, (string) $two->id => 150000], Uses::of($this->business, [(string) $one->id, (string) $two->id]));
        $this->assertSame([1125000, 1275000], [$this->net('5010', (string) $one->id), $this->net('5010')]);
        $rows = Uses::rows((string) $one->id);
        $this->assertSame([1, 1125000, [7500, 1500]], [count($rows), $rows[0]['paisa'], array_column($rows[0]['lines'], 'qty')]);
        $this->assertBooksHoldTheStock();

        // Taken back on the general page of vouchers: the entry follows and the order costs nothing any more.
        Vouchers::reverse($use->voucher, 'Wrong order written', $id);
        $this->assertSame(['undone', 'Wrong order written'], [$use->fresh()->state, $use->fresh()->undo_reason]);
        $this->assertSame([(string) $one->id => 0], Uses::of($this->business, [(string) $one->id]));
        $this->assertSame([], Uses::rows((string) $one->id));
        $this->assertSame([20000, 2400000], $this->held('plank'));
    }

    public function test_what_an_order_cannot_take(): void
    {
        $this->stock('board', 10, 15000);
        $order = $this->order();
        $id = (string) $this->user->id;
        $write = fn (string $op, array $rows) => $this->refusal(fn () => Uses::write($this->business, $op, $rows, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14'], $id));
        $this->assertSame('no_order', $write((string) Str::uuid(), $this->rows(['board' => 1])));
        $this->assertSame('no_rows', $write((string) $order->id, []));
        $this->assertSame('not_measured', $write((string) $order->id, [['item_id' => $this->goods['board'], 'm' => ['length' => '8', 'width' => '9', 'thick' => '1']]]));
        $this->assertSame('short', $write((string) $order->id, $this->rows(['board' => 11, 'plank' => 1])));

        $this->assertTrue(Uses::open((string) $order->id));

        foreach (['quote', 'delivered', 'cancelled'] as $state) {
            DB::table('furniture_orders')->where('operation_id', $order->id)->update(['state' => $state]);
            $this->assertFalse(Uses::open((string) $order->id));
            $this->assertSame('order_closed', $write((string) $order->id, $this->rows(['board' => 1])));
        }

        // An order of another workshop.
        [, $shop] = $this->owner('furniture');
        $this->furnitureOn($shop);
        $this->assertSame('no_order', $this->refusal(fn () => Uses::write($shop, (string) $order->id, $this->rows(['board' => 1]), ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14'], $id)));
        $this->assertSame([10000, 1500000], $this->held('board'));
    }

    public function test_refusals_leave_nothing_behind(): void
    {
        $this->stock('log', 5, 5000);
        $this->stock('plank', 5, 5000);
        $saw = fn (array $data) => $this->refusal(fn () => $this->make(FurnitureMake::SAW, $data));
        $log = $this->rows(['log' => 2]);
        $this->assertSame('no_logs', $saw([]));
        $this->assertSame('no_planks', $saw(['out' => $log]));
        $this->assertSame('not_wood', $saw(['out' => $this->rows(['board' => 1]), 'in' => $this->rows(['plank' => 1])]));
        $this->assertSame('not_wood', $saw(['out' => $log, 'in' => $this->rows(['chair' => 1])]));
        $this->assertSame('same_both', $saw(['out' => $this->rows(['plank' => 2]), 'in' => $this->rows(['plank' => 1])]));
        $this->assertSame('same_item', $saw(['out' => [...$log, ...$log], 'in' => $this->rows(['plank' => 1])]));
        $this->assertSame('short', $saw(['out' => $this->rows(['log' => 6]), 'in' => $this->rows(['plank' => 1])]));
        $this->assertSame('left_taka', $saw(['out' => $log, 'in' => $this->rows(['plank' => 1]), 'left' => $this->rows(['dust' => 5])]));
        $this->assertSame('left_more', $saw(['out' => $log, 'in' => $this->rows(['plank' => 1]), 'left' => [['item_id' => $this->goods['dust'], 'qty' => '5', 'taka' => '2000.01']]]));
        $show = fn (array $data) => $this->refusal(fn () => $this->make(FurnitureMake::SHOW, $data + ['out' => $this->rows(['plank' => 1])]));
        $this->assertSame('not_made', $show(['item_id' => $this->goods['board'], 'qty' => '1']));
        $this->assertSame('whole', $show(['item_id' => $this->goods['chair'], 'qty' => '1.5']));
        $this->assertSame('qty', $show(['item_id' => $this->goods['chair'], 'qty' => '']));
        $this->assertSame('day_ahead', $this->refusal(fn () => $this->make(FurnitureMake::SHOW, ['item_id' => $this->goods['chair'], 'qty' => '1', 'out' => $this->rows(['plank' => 1])], '2027-01-15')));
        $this->assertSame([0, 0], [FurnitureMake::query()->withoutGlobalScope('business')->count(), Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'furniture_run')->count()]);
        $this->assertSame([[5000, 500000], [5000, 500000]], [$this->held('log'), $this->held('plank')]);
    }

    public function test_pages_words_and_who_may_do_what(): void
    {
        $this->stock('log', 30, 10000);
        $this->stock('board', 10, 15000);
        $order = $this->order();
        $saw = $this->make(FurnitureMake::SAW, ['out' => $this->rows(['log' => 10]), 'in' => $this->rows(['plank' => 6])]);
        $show = $this->make(FurnitureMake::SHOW, ['item_id' => $this->goods['chair'], 'qty' => '2', 'out' => $this->rows(['plank' => 2])]);
        $use = $this->make(FurnitureMake::USE, ['operation_id' => (string) $order->id, 'out' => $this->rows(['board' => 1])]);
        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.furniture_makes.index')))->assertSee('৬০%')->assertSee('৳৩,৩৩৩.৩৩');

        foreach ([route('panel.furniture_makes.index', ['kind' => 'saw']), route('panel.furniture_makes.show', $saw), route('panel.furniture_makes.show', $show), route('panel.furniture_makes.show', $use), route('panel.furniture_makes.report'), route('panel.furniture_makes.print'), route('panel.furniture_makes.print', ['what' => 'goods']), route('panel.furniture_makes.print', ['what' => 'made']),
            route('panel.furniture_makes.create', ['kind' => 'saw', 'from' => $saw->id]), route('panel.furniture_makes.create', ['kind' => 'show', 'from' => $show->id]), route('panel.furniture_makes.create', ['kind' => 'use', 'order' => $order->id])] as $url) {
            $this->english($url);
        }

        $this->get(route('panel.furniture_makes.export'))->assertOk();
        $html = view('furniture_makes::partials.of_order', ['operation' => $order])->render();
        $this->assertStringContainsString('Board', $html);
        $this->assertStringContainsString('৳১,৫০০.০০', str_replace('1,500.00', '১,৫০০.০০', $html));

        // The floor: writes, but sees no sum and takes nothing back.
        $this->only(['commerce.furniture.make.view', 'commerce.furniture.make.record']);
        app()->setLocale('bn');

        foreach ([route('panel.furniture_makes.index'), route('panel.furniture_makes.show', $saw), route('panel.furniture_makes.show', $use), route('panel.furniture_makes.report'), route('panel.furniture_makes.print')] as $url) {
            $this->clean($this->get($url))->assertDontSee('৩,৩৩৩.৩৩')->assertDontSee('3,333.33')->assertDontSee('১,৫০০.০০')->assertDontSee('1,500.00');
        }
        $this->assertStringNotContainsString('৫০০.০০', view('furniture_makes::partials.of_order', ['operation' => $order])->render());
        $this->post(route('panel.furniture_makes.undo', $saw), ['reason' => 'Not mine to do'])->assertForbidden();
        $this->only(['commerce.furniture.make.view']);
        $this->get(route('panel.furniture_makes.create'))->assertForbidden();
        $this->post(route('panel.furniture_makes.again', $show), ['form_key' => (string) Str::uuid()])->assertForbidden();
        $this->only(['core.inventory.item.view']);
        $this->get(route('panel.furniture_makes.index'))->assertForbidden();

        [$other, $shop] = $this->owner('furniture');
        $this->furnitureOn($shop);
        $this->asMember($other, $shop);
        $this->get(route('panel.furniture_makes.show', $saw))->assertNotFound();
        $this->post(route('panel.furniture_makes.undo', $saw), ['reason' => 'Of somebody else'])->assertNotFound();
        $this->post(route('panel.furniture_makes.again', $show), ['form_key' => (string) Str::uuid()])->assertNotFound();
    }

    public function test_taken_back_on_the_page_with_a_word(): void
    {
        $this->stock('log', 10, 10000);
        $saw = $this->make(FurnitureMake::SAW, ['out' => $this->rows(['log' => 5]), 'in' => $this->rows(['plank' => 4])]);
        $show = $this->make(FurnitureMake::SHOW, ['item_id' => $this->goods['chair'], 'qty' => '1', 'out' => $this->rows(['plank' => 3])]);
        $this->asMember($this->user, $this->business);
        $this->post(route('panel.furniture_makes.undo', $saw), ['reason' => ''])->assertSessionHasErrors('reason');
        // The planks went into a chair: they cannot go out of the store any more.
        $this->post(route('panel.furniture_makes.undo', $saw), ['reason' => 'Measured wrongly'])->assertSessionHas('error');
        $this->assertTrue($saw->fresh()->isDone());
        $this->post(route('panel.furniture_makes.undo', $show), ['reason' => 'It was not finished'])->assertSessionHas('success');
        $this->post(route('panel.furniture_makes.undo', $saw), ['reason' => 'Measured wrongly'])->assertSessionHas('success');
        $this->assertSame([[10000, 1000000], [0, 0], [0, 0]], [$this->held('log'), $this->held('plank'), $this->held('chair')]);
        $this->clean($this->get(route('panel.furniture_makes.show', $saw)))->assertSee('Measured wrongly')->assertDontSee('name="reason"', false);
    }

    public function test_the_report_agrees_with_the_stock(): void
    {
        $this->stock('log', 30, 30000, '2026-12-20');
        $this->stock('teak', 8, 24000, '2027-01-02');
        $this->stock('board', 10, 15000, '2027-01-02');
        $order = $this->order();
        $this->make(FurnitureMake::SAW, ['out' => $this->rows(['log' => 10]), 'in' => $this->rows(['plank' => 7])], '2026-12-28');
        $this->make(FurnitureMake::SAW, ['out' => $this->rows(['log' => 10]), 'in' => $this->rows(['plank' => 6])], '2027-01-05');
        $wrong = $this->make(FurnitureMake::SAW, ['out' => $this->rows(['log' => 5]), 'in' => $this->rows(['thin' => 3])], '2027-01-06');
        Makes::undo($wrong, 'Written twice', (string) $this->user->id);
        $this->make(FurnitureMake::SHOW, ['item_id' => $this->goods['chair'], 'qty' => '2', 'out' => $this->rows(['plank' => 2, 'board' => 1])], '2027-01-08');
        $this->make(FurnitureMake::USE, ['operation_id' => (string) $order->id, 'out' => $this->rows(['plank' => 3, 'teak' => 1])], '2027-01-09');

        $r = MakeFigures::report($this->business, ReportPeriod::fromRequest(Request::create('/', 'GET', ['period' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-14']), 'this_month'));
        $row = fn (string $s, string $k) => array_values(array_filter($r['wood'], fn ($x) => $x['species'] === $s && $x['kind'] === $k))[0];
        $this->assertEquals(['before' => 20000, 'sawn_out' => -10000, 'after' => 10000], array_intersect_key($row('Mahogany', 'log'), ['before' => 1, 'sawn_out' => 1, 'after' => 1]));
        $this->assertSame([7000, 6000, -2000, -3000, 8000], array_map(fn ($k) => $row('Mahogany', 'wood')[$k], ['before', 'sawn_in', 'show', 'order', 'after']));
        $this->assertSame([0, 8000, -1000, 7000], array_map(fn ($k) => $row('Teak', 'log')[$k], ['before', 'other_in', 'order', 'after']));
        $this->assertSame('60.0', $r['percent']);

        // What is at the end is what the stock has; before and all that came and went make it.
        foreach ($r['wood'] as $x) {
            $this->assertSame($x['after'], $x['before'] + array_sum(array_intersect_key($x, array_flip(MakeFigures::MOVES))));
        }
        $this->assertSame(Num::parse((string) DB::table('stock_balances')->where('business_id', $this->business->id)->whereIn('item_id', array_map(fn ($k) => $this->goods[$k], ['log', 'teak', 'plank', 'thin']))->sum('qty_base'), 3), array_sum(array_column($r['wood'], 'after')));
        $this->assertSame([1, $this->net('5010')], [count($r['orders']), $r['sums']['use']]);
        $this->assertSame([2000, $r['sums']['show']], [$r['made'][0]['qty'], $r['made'][0]['paisa']]);
        $this->assertSame($r['sums']['show'] + $r['sums']['use'], array_sum(array_column($r['goods'], 'paisa')));
    }

    public function test_who_made_it_for_the_showroom_has_a_wage(): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M79'], ['enabled' => true]);
        $id = (string) $this->user->id;
        [$karim, $rahim] = [People::add($this->business, ['name' => 'Karim'], $id), People::add($this->business, ['name' => 'Rahim'], $id)];
        DB::table('employees')->update(['joined_on' => '2027-01-01']);
        Rates::save($this->business, 'furniture', null, ['item_id' => $this->goods['chair'], 'step' => null, 'party_id' => null, 'basis' => 'piece', 'per_qty' => '1', 'rate_paisa' => 30000, 'starts_on' => '2027-01-01', 'note' => null], $id);
        $this->stock('plank', 20, 24000);
        $show = $this->make(FurnitureMake::SHOW, ['item_id' => $this->goods['chair'], 'qty' => '6', 'out' => $this->rows(['plank' => 6])]);
        $this->asMember($this->user, $this->business);
        $this->post(route('panel.furniture_makes.who', $show), ['people' => [['id' => $karim->id, 'share' => '২'], ['id' => $rahim->id, 'share' => '১'], ['id' => '']]])->assertSessionHasNoErrors();
        $entries = Entries::of('furniture_run', [(string) $show->id]);
        $this->assertSame([120000, 60000], [(int) $entries->firstWhere('party_id', $karim->id)->amount_paisa, (int) $entries->firstWhere('party_id', $rahim->id)->amount_paisa]);
        $this->clean($this->get(route('panel.furniture_makes.show', $show)))->assertSee('Karim')->assertSee('৳১,২০০.০০');
        $this->english(route('panel.furniture_makes.show', $show));

        // The floor sees who did it, never the sum.
        $this->only(['commerce.furniture.make.view', 'commerce.furniture.make.record']);
        app()->setLocale('bn');
        $this->clean($this->get(route('panel.furniture_makes.show', $show)))->assertSee('Karim')->assertDontSee('১,২০০.০০')->assertDontSee('people[0][sum]');

        // Reckoned: the entry cannot be taken back here, nor on the general page of vouchers.
        $plan = Reckon::plan($this->business, 'furniture', '2027-01-14')['people'];
        Reckon::save($this->business, 'furniture', '2027-01-14', [(string) $karim->id => ['seen' => $plan[(string) $karim->id]['sum']]], (string) Str::uuid(), $id);
        $this->asMember($this->user, $this->business);
        $this->post(route('panel.furniture_makes.undo', $show), ['reason' => 'It was not finished'])->assertSessionHas('error');
        $this->assertTrue($show->fresh()->isDone());

        try {
            Vouchers::reverse($show->voucher, 'It was not finished', $id);
            $this->fail('The wage is reckoned.');
        } catch (VoucherException $e) {
            $this->assertStringNotContainsString('.errors.', $e->getMessage());
        }

        // Made another time and nobody's wage reckoned: the work goes with it.
        $again = $this->make(FurnitureMake::SHOW, ['item_id' => $this->goods['chair'], 'qty' => '1', 'out' => $this->rows(['plank' => 1])]);
        $this->post(route('panel.furniture_makes.who', $again), ['people' => [['id' => $rahim->id]]])->assertSessionHasNoErrors();
        Makes::undo($again, 'Written twice', $id);
        $this->assertCount(0, Entries::of('furniture_run', [(string) $again->id]));
        $this->post(route('panel.furniture_makes.who', $again), ['people' => [['id' => $rahim->id]]])->assertSessionHasErrors('people');
    }

    /** An open order for a bed. */
    private function order(): Operation
    {
        return FurnitureOrders::create($this->business, ['form_key' => (string) Str::uuid(), 'name' => 'Rahima', 'mobile' => '0171100'.(1000 + ++$this->buyers), 'pieces' => [['what' => 'Bed', 'qty' => 1, 'price_paisa' => 3000000]]], (string) $this->user->id)->operation;
    }
}
