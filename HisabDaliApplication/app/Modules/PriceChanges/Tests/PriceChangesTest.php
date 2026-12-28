<?php

namespace App\Modules\PriceChanges\Tests;

use App\Models\AuditLog;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Support\GoodsChoices;
use App\Modules\BuildGoods\Tests\HardwareSetup;
use App\Modules\PriceChanges\Models\PriceChange;
use App\Modules\PriceChanges\Models\PriceChangeLine;
use App\Modules\PriceChanges\Support\ChangeBook;
use App\Modules\PriceChanges\Support\ChangeException;
use App\Modules\PriceChanges\Support\ChangeNews;
use App\Modules\PriceChanges\Support\PriceChanges;
use App\Modules\PriceLists\Models\PriceList;
use App\Modules\PriceLists\Support\PriceBook;
use App\Modules\PriceLists\Support\PriceLists;
use App\Modules\Purchases\Support\PurchaseForm;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M64.04 New prices of a company. Added by hand (batch 39). */
class PriceChangesTest extends TestCase
{
    use HardwareSetup;
    use RefreshDatabase;

    private BuildGood $rod;

    private BuildGood $cement;

    private function goods(): void
    {
        $this->rod = $this->good('rod', ['size' => '12', 'brand' => 'Demo Steel'], ['name' => 'Rod 12', 'sell_price' => '92000', 'buy_price' => '88000']);
        $this->cement = $this->good('cement', ['brand' => 'Demo Cement'], ['name' => 'Cement', 'sell_price' => '530', 'buy_price' => '500']);
    }

    /** @param array<string, array{0: BuildGood, 1: string, 2: ?string, 3: ?string}>|list<array{0: BuildGood, 1: string, 2: ?string, 3: ?string}> $lines good, unit, new buying, new selling @param array<string, mixed> $more @return array<string, mixed> */
    private function data(array $lines, string $day = '2026-12-26', array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'brand' => 'Demo Steel', 'holds_from' => $day, 'lines' => collect($lines)->mapWithKeys(fn (array $l) => [(string) $l[0]->item_id => ['unit' => $this->unit($l[1]), 'old_buy' => null, 'new_buy' => $l[2], 'new_sell' => $l[3]]])->all()];
    }

    private function change(array $lines, string $day = '2026-12-26', array $more = []): PriceChange
    {
        return PriceChanges::save($this->business, null, $this->data($lines, $day, $more), true, $this->by());
    }

    /** Price of one base unit now. */
    private function price(BuildGood $good, string $of = 'sell'): string
    {
        return (string) DB::table('items')->where('id', $good->item_id)->value($of.'_price');
    }

    public function test_a_price_of_today_holds_at_once_and_stock_and_old_bills_stay(): void
    {
        $this->goods();
        $this->buy($this->rod, '3', 'ton', '88000');
        $sale = $this->sell([[$this->rod, '1', 'ton', '92000']]);
        $worth = DB::table('item_costs')->where('item_id', $this->rod->item_id)->value('value_paisa');
        $ledger = DB::table('ledger_lines')->count();

        $row = $this->change([[$this->rod, 'ton', '91000', '95500']]);
        $this->assertSame('applied', $row->state);
        $this->assertSame(['95.50', '91.00'], [$this->price($this->rod), $this->price($this->rod, 'buy')]);
        $this->assertSame([$worth, $ledger, 9200000], [DB::table('item_costs')->where('item_id', $this->rod->item_id)->value('value_paisa'), DB::table('ledger_lines')->count(), (int) $sale->refresh()->total_paisa]);
        // 2 tons are left, each worth 3,500 more.
        $this->assertSame(700000, ChangeBook::worthMoreAll($row->lines()->with('item.stockCost')->get()));
        // The next purchase starts from the new price, though he bought at 88,000 last.
        $form = PurchaseForm::items($this->business)[$this->rod->item_id];
        $this->assertSame(['91000', $this->unit('ton')], [$form['rate'], $form['unit']]);
        // Goods bought after that lead again.
        $this->buy($this->rod, '1', 'ton', '90500', '2026-12-26');
        DB::table('price_changes')->update(['holds_from' => '2026-12-25']);
        $this->assertSame('90500', PurchaseForm::items($this->business)[$this->rod->item_id]['rate']);
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'commerce.hardware.price.applied')->count());
    }

    public function test_the_typed_price_is_kept_to_the_paisa(): void
    {
        $this->goods();
        $row = $this->change([[$this->rod, 'ton', null, '92005']]);
        $this->assertSame('92.01', $this->price($this->rod)); // one kilo in whole paisa
        $ton = $this->rod->item_id.':'.$this->unit('ton');
        $this->assertSame('92005.00', GoodsChoices::all($this->business)[$ton]['sell']);
        $this->assertSame('92005.00', GoodsChoices::lines($this->business, [['what' => $ton, 'qty' => '1']])[0]['rate']);
        $this->assertSame(9200500, (int) $row->lines()->first()->new_sell_paisa);
        // Changed by hand on the page of the product since: that price counts.
        DB::table('items')->where('id', $this->rod->item_id)->update(['sell_price' => '93.00']);
        $this->assertSame('93000.00', GoodsChoices::all($this->business)[$ton]['sell']);
    }

    public function test_the_usual_price_list_moves_too_and_others_are_named(): void
    {
        $this->goods();
        $list = PriceLists::save($this->business, null, ['name' => 'Retail', 'kind' => 'retail', 'is_default' => true, 'active' => true], $this->by());
        PriceLists::saveLines($this->business, $list, [['item_id' => (string) $this->rod->item_id, 'unit_id' => $this->unit('ton'), 'rate' => '92000'], ['item_id' => (string) $this->rod->item_id, 'unit_id' => $this->unit('kg'), 'rate' => '93'], ['item_id' => (string) $this->cement->item_id, 'unit_id' => $this->unit('bag'), 'rate' => '530']], $this->by());
        $dealer = PriceLists::save($this->business, null, ['name' => 'Dealers', 'kind' => 'dealer', 'is_default' => true, 'active' => true], $this->by());
        PriceLists::saveLines($this->business, $dealer, [['item_id' => (string) $this->rod->item_id, 'unit_id' => $this->unit('ton'), 'rate' => '91000']], $this->by());
        $rate = fn (string $unit, ?string $kind = null) => PriceBook::rate($this->business, (string) $this->rod->item_id, $this->unit($unit), null, '2026-12-26', null, $kind)['rate_paisa'];

        $row = $this->change([[$this->rod, 'ton', null, '95005']]);
        $this->assertSame([9500500, 9501, 9100000], [$rate('ton'), $rate('kg'), $rate('ton', 'dealer')]);
        $this->assertSame(53000, PriceBook::rate($this->business, (string) $this->cement->item_id, $this->unit('bag'), null, '2026-12-26')['rate_paisa']);
        $this->clean($this->get(route('panel.price_changes.show', $row->id)))->assertSee('Dealers');
        $this->assertSame(9200000, (int) $row->lines()->value('old_sell_paisa'));
        PriceChanges::undo($this->business, $row);
        $this->assertSame([9200000, 9300], [$rate('ton'), $rate('kg')]);
        $this->assertSame('92.00', $this->price($this->rod));
    }

    public function test_a_planned_one_comes_true_once_on_its_day(): void
    {
        $this->goods();
        $row = $this->change([[$this->rod, 'ton', '91000', '95000'], [$this->cement, 'bag', null, '540']], '2026-12-28');
        $this->assertSame(['planned', '92.00'], [$row->state, $this->price($this->rod)]);
        CurrentBusiness::clear();
        $this->assertSame(['done' => 0, 'told' => 0], ChangeNews::run());

        $this->clockAt('2026-12-28 00:04');
        $this->assertSame(['done' => 1, 'told' => 0], ChangeNews::run());
        $this->assertSame(['95.00', '540.00', 'applied'], [$this->price($this->rod), $this->price($this->cement), $row->refresh()->state]);
        $this->clockAt('2026-12-28 07:04');
        $this->assertSame(['done' => 0, 'told' => 1], ChangeNews::run());
        $this->assertSame(['done' => 0, 'told' => 0], ChangeNews::run());
        $news = DB::table('notifications')->where('type', 'price_change.applied')->where('channel', 'in_app')->get();
        $this->assertCount(1, $news);
        $this->assertStringContainsString('২টা মালের', $news[0]->body);
        $this->assertStringNotContainsString('95', $news[0]->body.$news[0]->payload);
        $this->assertFalse(PriceChanges::comeTrue($this->business, $row));
    }

    public function test_a_planned_one_is_changed_or_dropped_and_an_applied_one_is_not(): void
    {
        $this->goods();
        $row = $this->change([[$this->rod, 'ton', '91000', '95000']], '2026-12-28');
        PriceChanges::save($this->business, $row, $this->data([[$this->cement, 'bag', '510', '545']], '2026-12-29'), true, $this->by());
        $this->assertSame([(string) $this->cement->item_id], $row->refresh()->lines()->pluck('item_id')->all());
        PriceChanges::drop($this->business, $row);
        $this->assertSame([0, 0], [PriceChange::query()->count(), PriceChangeLine::query()->count()]);

        $row = $this->change([[$this->rod, 'ton', null, '95000']]);
        foreach ([fn () => PriceChanges::drop($this->business, $row), fn () => PriceChanges::save($this->business, $row, $this->data([[$this->rod, 'ton', null, '1']]), true, $this->by())] as $do) {
            try {
                $do();
                $this->fail();
            } catch (ChangeException $e) {
                $this->assertSame('not_planned', $e->reason);
            }
        }
    }

    public function test_undo_gives_back_only_what_nobody_changed_since(): void
    {
        $this->goods();
        $first = $this->change([[$this->rod, 'ton', '91000', '95000'], [$this->cement, 'bag', '510', '545']], '2026-12-25');
        $second = $this->change([[$this->rod, 'ton', null, '96000']]);
        $this->assertSame(['Rod 12'], PriceChanges::undo($this->business, $first));
        $this->assertSame(['96.00', '88.00', '530.00', '500.00'], [$this->price($this->rod), $this->price($this->rod, 'buy'), $this->price($this->cement), $this->price($this->cement, 'buy')]);
        $this->assertSame([], PriceChanges::undo($this->business, $second));
        $this->assertSame('92.00', $this->price($this->rod), 'both are taken back: the price from before both');
        $this->expectException(ChangeException::class);
        PriceChanges::undo($this->business, $second);
    }

    public function test_a_letter_written_late_does_not_go_over_a_newer_price(): void
    {
        $this->goods();
        $this->change([[$this->rod, 'ton', '91000', '95000']], '2026-12-25');
        $old = $this->change([[$this->rod, 'ton', '89000', '93000'], [$this->cement, 'bag', null, '535']], '2026-12-10');
        $this->assertSame(['95.00', '91.00', '535.00'], [$this->price($this->rod), $this->price($this->rod, 'buy'), $this->price($this->cement)]);
        $this->assertTrue((bool) $old->lines()->where('item_id', $this->rod->item_id)->value('skipped'));
        PriceChanges::undo($this->business, $old);
        $this->assertSame(['95.00', '530.00'], [$this->price($this->rod), $this->price($this->cement)]);
    }

    public function test_one_form_is_kept_once_and_needs_goods_and_a_company(): void
    {
        $this->goods();
        $data = $this->data([[$this->rod, 'ton', null, '95000']]);
        $a = PriceChanges::save($this->business, null, $data, true, $this->by());
        $this->assertTrue($a->is(PriceChanges::save($this->business, null, $data, true, $this->by())));

        foreach (['nothing' => $this->data([[$this->rod, 'ton', '', '0']]), 'company' => ['brand' => ' '] + $this->data([[$this->rod, 'ton', null, '95000']]), 'unit' => $this->data([[$this->rod, 'litre', null, '95000']]), 'too_small' => $this->data([[$this->rod, 'ton', null, '2']])] as $why => $bad) {
            try {
                PriceChanges::save($this->business, null, $bad, true, $this->by());
                $this->fail($why);
            } catch (ChangeException $e) {
                $this->assertSame($why, $e->reason);
            }
        }
        [, $other] = $this->owner('hardware');
        try {
            PriceChanges::save($other, null, $this->data([[$this->rod, 'ton', null, '95000']]), true, null);
            $this->fail();
        } catch (ChangeException $e) {
            $this->assertSame('item', $e->reason);
        }
    }

    public function test_the_form_fills_points_out_and_saves_with_bangla_digits(): void
    {
        $this->goods();
        $this->buy($this->rod, '3', 'ton', '89000');
        $this->clean($this->get(route('panel.price_changes.create')))->assertSee('Demo Steel');
        $url = route('panel.price_changes.create', ['brand' => 'demo steel']);
        $this->clean($this->get($url))->assertSee('Rod 12')->assertDontSee('>Cement <', false)->assertSee('value="৮৯০০০"', false);
        $line = ['unit' => $this->unit('ton'), 'old_buy' => '৮৯,০০০', 'new_buy' => '', 'new_sell' => ''];
        $form = ['form_key' => (string) Str::uuid(), 'brand' => 'Demo Steel', 'holds_from' => '২০২৬-১২-২৬', 'lines' => [(string) $this->rod->item_id => $line]];

        $this->from($url)->post(route('panel.price_changes.store'), $form + ['act' => 'fill', 'fill_what' => 'both', 'fill_by' => '২.৫', 'fill_way' => 'percent', 'fill_dir' => 'up'])->assertRedirect($url);
        $this->get($url)->assertSee('value="৯১২২৫"', false)->assertSee('value="৯৪৩০০"', false);
        $this->assertSame(0, PriceChange::query()->count());

        $form['lines'][(string) $this->rod->item_id] = ['new_buy' => '৯৫,০০০', 'new_sell' => '৯৪,০০০'] + $line;
        $this->from($url)->post(route('panel.price_changes.store'), $form)->assertRedirect($url);
        $this->get($url)->assertSee('name="below_ok"', false);
        $this->assertSame(0, PriceChange::query()->count());
        $this->from($url)->post(route('panel.price_changes.store'), $form + ['below_ok' => '1'])->assertRedirect(route('panel.price_changes.show', PriceChange::query()->value('id')));
        $this->assertSame(['94.00', '95.00'], [$this->price($this->rod), $this->price($this->rod, 'buy')]);
        $this->assertSame(8900000, (int) PriceChangeLine::query()->value('old_buy_paisa'));
        $this->from($url)->post(route('panel.price_changes.store'), ['lines' => 'x', 'brand' => ['a']] + $form)->assertSessionHasErrors(['lines', 'brand']);
    }

    public function test_goods_of_a_supplier_are_those_bought_from_it(): void
    {
        $this->goods();
        $buy = $this->buy($this->rod, '1', 'ton', '89000', pay: 'none');
        $this->get(route('panel.price_changes.create'))->assertOk()->assertSee('নমুনা স্টিল')->assertDontSee('+88017')->assertDontSee('+৮৮০১৭');
        $this->clean($this->get(route('panel.price_changes.create', ['party' => $buy->party_id])))->assertSee('Rod 12')->assertDontSee('>Cement <', false);
        // Nothing is known of this one: all goods, and it says so.
        $this->get(route('panel.price_changes.create', ['brand' => 'New Name']))->assertOk()->assertSee('Rod 12')->assertSee(__('price_changes.form.unknown'));
    }

    public function test_pages_history_report_and_exports(): void
    {
        $this->goods();
        $this->buy($this->rod, '2', 'ton', '88000');
        $this->change([[$this->rod, 'ton', '85000', '90000']], '2025-06-01');
        DB::table('price_changes')->update(['holds_from' => '2025-06-01']);
        $row = $this->change([[$this->rod, 'ton', '91000', '99000']], more: ['words' => 'Letter 7']);
        $year = ChangeBook::year(ChangeBook::lines($this->business, ['item' => (string) $this->rod->item_id])->get());
        $this->assertSame([['was' => 8500000, 'now' => 9100000], ['was' => 9000000, 'now' => 9900000], '+১০%'], [$year['buy'], $year['sell'], ChangeBook::percent(9000000, 9900000)]);
        $this->clean($this->get(route('panel.build_goods.show', $this->rod->item_id)))->assertSee(route('panel.price_changes.good', $this->rod->item_id));

        foreach ([route('panel.price_changes.index'), route('panel.price_changes.create'), route('panel.price_changes.create', ['brand' => 'Demo Steel']), route('panel.price_changes.show', $row->id), route('panel.price_changes.good', $this->rod->item_id), route('panel.price_changes.report', ['brand' => 'Demo Steel'])] as $url) {
            $this->clean($this->withSession(['locale' => 'bn'])->get($url));
            $this->english($url);
        }
        $this->assertStringContainsString('Rod 12', $this->get(route('panel.price_changes.report', ['item' => $this->rod->item_id, 'export' => 'csv']))->assertOk()->getContent());
        $this->get(route('panel.price_changes.show', ['change' => $row->id, 'export' => 'xlsx']))->assertOk();
        $this->get(route('panel.price_changes.index', ['q' => 'letter 7']))->assertOk()->assertSee(route('panel.price_changes.show', $row->id));
    }

    public function test_who_may_see_and_change(): void
    {
        $this->goods();
        $this->buy($this->rod, '2', 'ton', '88000');
        $row = $this->change([[$this->rod, 'ton', '91000', '95000']], '2026-12-28');
        $this->only(['core.inventory.item.view']);
        $page = $this->clean($this->get(route('panel.price_changes.show', $row->id)));
        $page->assertSee('৯৫,০০০')->assertDontSee('৯১,০০০')->assertDontSee(__('price_changes.worth.help'));
        $this->get(route('panel.price_changes.good', $this->rod->item_id))->assertOk()->assertDontSee('৯১,০০০');
        $this->get(route('panel.price_changes.create'))->assertForbidden();
        $this->post(route('panel.price_changes.undo', $row->id))->assertForbidden();

        // Without the right to buying prices: they are not on the form and stay as they are.
        $this->only(['core.inventory.item.view', 'commerce.hardware.price.manage']);
        $this->get(route('panel.price_changes.edit', $row->id))->assertOk()->assertDontSee('[new_buy]', false)->assertDontSee('৮৮০০০');
        $this->put(route('panel.price_changes.update', $row->id), $this->data([[$this->rod, 'ton', '1', '96000']], '2026-12-28'))->assertRedirect(route('panel.price_changes.show', $row->id));
        $this->assertSame([9100000, 9600000], array_values(PriceChangeLine::query()->first()->only(['new_buy_paisa', 'new_sell_paisa'])));

        $this->only([]);
        $this->get(route('panel.price_changes.index'))->assertForbidden();
        $this->signInOwner('hardware');
        $this->get(route('panel.price_changes.show', $row->id))->assertNotFound();
    }

    public function test_both_undone_the_older_first_gives_the_price_from_before_both(): void
    {
        $this->goods();
        $list = PriceLists::save($this->business, null, ['name' => 'Retail', 'kind' => 'retail', 'is_default' => true, 'active' => true], $this->by());
        PriceLists::saveLines($this->business, $list, [['item_id' => (string) $this->rod->item_id, 'unit_id' => $this->unit('ton'), 'rate' => '92000']], $this->by());
        $first = $this->change([[$this->rod, 'ton', '91000', '95000']], '2026-12-25');
        $second = $this->change([[$this->rod, 'ton', '92500', '96000']]);
        PriceChanges::undo($this->business, $first);
        PriceChanges::undo($this->business, $second);
        $rate = PriceBook::rate($this->business, (string) $this->rod->item_id, $this->unit('ton'), null, '2026-12-26')['rate_paisa'];
        $this->assertSame(['92.00', '88.00', 9200000], [$this->price($this->rod), $this->price($this->rod, 'buy'), $rate]);
    }

    public function test_a_late_letter_still_counts_for_the_price_the_newer_one_said_nothing_of(): void
    {
        $this->goods();
        $this->change([[$this->rod, 'ton', '91000', null]], '2026-12-25');
        $late = $this->change([[$this->rod, 'ton', '89000', '94000']], '2026-12-20');
        $this->assertSame(['94.00', '91.00'], [$this->price($this->rod), $this->price($this->rod, 'buy')]);
        PriceChanges::undo($this->business, $late);
        $this->assertSame(['92.00', '91.00'], [$this->price($this->rod), $this->price($this->rod, 'buy')]);
    }
}
