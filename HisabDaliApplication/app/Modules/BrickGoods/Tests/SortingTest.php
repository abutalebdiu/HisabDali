<?php

namespace App\Modules\BrickGoods\Tests;

use App\Models\Voucher;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\BrickGoods\Models\BrickSorting;
use App\Modules\BrickGoods\Support\Classes;
use App\Modules\BrickGoods\Support\GoodsSettings;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickSeasons\Support\KilnWork;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.04 Classes of bricks, sorting into the stock and what it is worth: books, report of the season, refusals, taking back. Added by hand (batch 43). */
class SortingTest extends TestCase
{
    use BrickYard, RefreshDatabase;

    /** @return array{int, int} credit on 5901, stock account */
    private function books(): array
    {
        return [-$this->net('5901'), $this->net('1210') + $this->net('1200') + $this->net('1220')];
    }

    public function test_the_usual_classes_without_a_price_and_the_rate_of_a_thousand(): void
    {
        $this->yard();
        $this->assertSame(['one', 'two', 'picket', 'broken'], Classes::all($this->business)->pluck('grade')->values()->all());
        $one = $this->class['one'];
        $this->assertNull($one->rate());
        $this->assertNull($one->item->sell_price);
        $this->assertSame(['piece', 'thousand'], [$one->item->baseUnit->key, $one->item->packUnit->key]);
        $this->assertSame(1000 * 1000000, ItemUnits::factor($one->item, $this->business, (string) $one->item->pack_unit_id));
        $this->assertSame(0, Classes::usual($this->business, (string) $this->user->id), 'pressed twice');

        $one = Classes::change($this->business, $one, ['grade' => 'one', 'rate' => '12505']);
        $this->assertSame([1250500, '12.51'], [$one->fresh()->rate(), (string) $one->item->fresh()->sell_price], 'the rate stays as typed, a piece is rounded');
        $one->item->forceFill(['sell_price' => '13'])->save();
        $this->assertSame(1300000, $one->fresh()->rate(), 'changed on the common page of goods');

        $own = Classes::add($this->business, ['grade' => 'other', 'word' => 'Auto', 'rate' => '15000'], (string) $this->user->id);
        $this->assertSame('ইট Auto', $own->item->name);
        Classes::change($this->business, $own, ['grade' => 'other', 'word' => 'Machine', 'rate' => '15000']);
        $this->assertSame('ইট Machine', $own->item->fresh()->name);
        $this->assertSame('word', $this->refusal(fn () => Classes::add($this->business, ['grade' => 'other'], (string) $this->user->id)));
        $this->assertSame('name_taken', $this->refusal(fn () => Classes::add($this->business, ['grade' => 'one'], (string) $this->user->id)));
        $this->sorted(['one' => 10]);
        $this->assertSame('class_used', $this->refusal(fn () => Classes::remove($this->business, $one)));
        $this->assertSame('grade_used', $this->refusal(fn () => Classes::change($this->business, $one, ['grade' => 'broken'])));
        Classes::remove($this->business, $own);
        $this->assertSame(Item::ARCHIVED, $own->item->fresh()->status);
        $this->assertSame(4, BrickGood::query()->count());
    }

    public function test_sorted_bricks_take_their_share_of_the_costs_and_the_report_stays_as_it_was(): void
    {
        $this->yard();
        $before = KilnCosts::season($this->business, $this->now);
        $this->assertSame([4000000, 500000, 0], [$before['total'], $before['ready'], $before['moved']]);
        $this->assertSame(['good' => 8000, 'broken' => 1000], Sortings::waiting($this->now));

        $key = (string) Str::uuid();
        $row = $this->sorted(['one' => 3000, 'two' => 1500, 'picket' => 500, 'broken' => 400], ['form_key' => $key]);
        $this->assertTrue($row->is($this->sorted(['one' => 1], ['form_key' => $key])), 'the form sent twice');
        $this->assertSame([3000, 1500, 500, 400], array_map($this->stock(...), ['one', 'two', 'picket', 'broken']));
        $this->assertSame([15000.0, 7500.0, 2500.0, 0.0], array_map($this->worth(...), ['one', 'two', 'picket', 'broken']));
        $this->assertSame(['good' => 3000, 'broken' => 600], Sortings::waiting($this->now));
        $this->assertSame([2500000, 2500000], $this->books());
        $this->assertSame((string) $this->now->operation_id, (string) $row->voucher->operation_id);

        // The cost of a thousand is the same as before; what went into the stock stands apart.
        $after = KilnCosts::season($this->business, $this->now);
        $this->assertSame(2500000, $after['moved']);
        $this->assertEquals(array_diff_key($before, ['moved' => 1]), array_diff_key($after, ['moved' => 1]));
        $this->get(route('panel.brick_costs.report'))->assertOk()->assertSee('মজুদে গেছে')->assertSee('৳২৫,০০০');
        $this->get(route('panel.brick_costs.print'))->assertOk()->assertSee('মজুদে গেছে');
        $this->get(route('panel.brick_costs.export'))->assertOk();

        // The rest, a class of the last paisa: all that was spent is in the stock then, and never more.
        $this->sorted(['one' => 3000]);
        $this->assertSame([4000000, 4000000], $this->books());
        $this->takeOut(1000, 0, ['day' => '2027-01-15']);
        $this->sorted(['two' => 1000], ['day' => '2027-01-15']);
        $this->assertSame(4000000, -$this->net('5901'), 'nothing is left of the costs: the rest counts 0');
        $this->cost(9000);
        $this->assertSame(4900000, KilnCosts::season($this->business, $this->now)['total']);
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->business->id)->selectRaw('sum(debit) - sum(credit) as n')->value('n'));
    }

    public function test_an_own_figure_and_a_season_without_costs(): void
    {
        $this->yard(0);
        $this->sorted(['one' => 1000]);
        $this->assertSame([0, 0.0], [-$this->net('5901'), $this->worth('one')]);
        $this->cost(10000);
        GoodsSettings::setWorth($this->business, 700000);
        $this->sorted(['two' => 1000]);
        $this->assertSame(7000.0, $this->worth('two'));
        $this->sorted(['picket' => 1000]);
        $this->assertSame(3000.0, $this->worth('picket'), 'no more than the season has cost');
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'commerce.brick.stock.worth_set')->count());
        $this->assertStringNotContainsString('7000', (string) DB::table('audit_logs')->where('event', 'commerce.brick.stock.worth_set')->value('summary'));
    }

    public function test_never_more_than_is_ready_and_refusals(): void
    {
        $this->yard();
        $this->assertSame('too_many', $this->refusal(fn () => $this->sorted(['one' => 5000, 'two' => 3001])));
        $this->assertSame('too_many_broken', $this->refusal(fn () => $this->sorted(['broken' => 1001])));
        $this->assertSame('nothing', $this->refusal(fn () => $this->sorted(['one' => 0])));
        $this->assertSame('class', $this->refusal(fn () => $this->sorted([], ['classes' => [(string) Str::uuid() => 5]])));
        $this->assertSame('day_before', $this->refusal(fn () => $this->sorted(['one' => 1], ['day' => '2027-01-12'])));
        $this->assertSame('day_ahead', $this->refusal(fn () => $this->sorted(['one' => 1], ['day' => '2027-01-17'])));
        $this->assertSame('store', $this->refusal(fn () => $this->sorted(['one' => 1], ['store' => (string) Str::uuid()])));
        $this->assertSame(0, BrickSorting::query()->count());
        $this->assertSame(0, Voucher::query()->ofType('brick_stock')->count());

        // After the season is over the rest can still be sorted.
        Seasons::close($this->now, 'rain has come');
        $this->now->refresh();
        $this->sorted(['one' => 8000], ['store' => (string) Stores::ensureDefault($this->business)->id]);
        $this->assertSame(0, Sortings::waiting($this->now)['good']);
    }

    public function test_taking_back_here_and_on_the_common_page_and_what_came_out_stays(): void
    {
        $this->yard();
        $first = $this->sorted(['one' => 6000]);
        $second = $this->sorted(['two' => 1000, 'broken' => 500]);
        $out = DB::table('brick_outs')->value('id');
        $this->assertSame('sorted_already', $this->refusal(fn () => KilnWork::undo(\App\Modules\BrickSeasons\Models\BrickOut::query()->findOrFail($out), 'wrong', (string) $this->user->id)));
        $more = $this->takeOut(500, 0);
        KilnWork::undo($more, 'wrong', (string) $this->user->id);
        $this->assertSame(1000, Sortings::waiting($this->now)['good'], 'one that nobody sorted may go');

        $this->assertSame('why', $this->refusal(fn () => Sortings::undo($first, 'x', (string) $this->user->id)));
        Sortings::undo($first, 'wrong class', (string) $this->user->id);
        $this->assertFalse($first->fresh()->stands());
        $this->assertSame('gone', $this->refusal(fn () => Sortings::undo($first, 'wrong class', (string) $this->user->id)));
        $this->assertSame([0, 7000], [$this->stock('one'), Sortings::waiting($this->now)['good']]);
        Vouchers::reverse($second->voucher, 'written on the wrong day', (string) $this->user->id);
        $this->assertFalse($second->fresh()->stands());
        $this->assertSame(['good' => 8000, 'broken' => 1000], Sortings::waiting($this->now));
        $this->assertSame([0, 0], $this->books());
        $this->assertSame(0, KilnCosts::season($this->business, $this->now)['moved']);
    }

    public function test_the_classes_in_the_same_press_as_taking_out(): void
    {
        $this->yard();
        $out = $this->takeOut(2000, 100, ['classes' => $this->ids(['one' => 1500, 'broken' => 100])]);
        $this->assertSame([1500, 100], [$this->stock('one'), $this->stock('broken')]);
        $this->assertSame(['good' => 8500, 'broken' => 1000], Sortings::waiting($this->now), 'the rest of it waits with the others');
        $this->assertSame('sorted_with', $this->refusal(fn () => KilnWork::undo($out, 'wrong', (string) $this->user->id)));
        // Not more than came out now, though others wait; nothing of it stays.
        $this->assertSame('too_many_out', $this->refusal(fn () => $this->takeOut(100, 0, ['classes' => $this->ids(['one' => 101])])));
        $this->assertSame(2, DB::table('brick_outs')->count());
        Sortings::undo(BrickSorting::query()->sole(), 'wrong class', (string) $this->user->id);
        KilnWork::undo($out, 'wrong', (string) $this->user->id);
        $this->assertSame(['good' => 8000, 'broken' => 1000], Sortings::waiting($this->now));
    }
}
