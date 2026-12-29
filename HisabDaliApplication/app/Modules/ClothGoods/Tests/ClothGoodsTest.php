<?php

namespace App\Modules\ClothGoods\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\ClothGoods\Models\ClothVariant;
use App\Modules\ClothGoods\Support\ClothBook;
use App\Modules\ClothGoods\Support\ClothException;
use App\Modules\ClothGoods\Support\ClothGrid;
use App\Modules\ClothGoods\Support\ClothSold;
use App\Modules\Home\Tests\Ids;
use App\Modules\Items\Models\Item;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Stores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M62.01 Clothes with sizes and colours: each an ordinary item, the grid, prices, stock, and what was sold. Added by hand (batch 37). */
class ClothGoodsTest extends TestCase
{
    use ClothSetup;
    use RefreshDatabase;

    /** @param list<array{0: ClothVariant, 1: string, 2: string}> $lines */
    private function sell(array $lines, string $day = '2026-12-20', ?string $off = null): Voucher
    {
        $total = array_sum(array_map(fn ($l) => (float) $l[1] * (float) $l[2], $lines)) - (float) $off;

        return SalesService::createSale($this->business, ['voucher_date' => $day, 'items' => array_map(fn ($l) => ['item_id' => (string) $l[0]->item_id, 'qty' => $l[1], 'unit_id' => $this->unit(), 'stock_location_id' => (string) Stores::ensureDefault($this->business)->id, 'rate' => $l[2]], $lines), 'bill_discount_type' => 'amount', 'bill_discount_value' => $off,
            'payments' => [['account_id' => (string) Suppliers::accountId($this->business, '1010'), 'amount' => (string) $total]]], (string) $this->user->id)[0];
    }

    public function test_the_words_become_a_grid(): void
    {
        $grid = ClothGrid::of(['sizes' => ['XL', '৪২', 's', '42'], 'sizes_more' => '40, ফ্রি সাইজ,,', 'colours' => 'লাল, নীল , লাল', 'designs' => '']);
        $this->assertSame(['S', 'XL', '40', '42', 'ফ্রি সাইজ'], $grid->sizes);
        $this->assertSame(['লাল', 'নীল'], $grid->colours);
        $this->assertSame([''], $grid->designs);
        $this->assertSame(10, $grid->count());
        $this->assertSame([['']], [ClothGrid::of([])->sizes]);
        $this->assertSame([''], ClothGrid::of(['sizes' => [['x']], 'colours' => ['a']])->sizes);
    }

    public function test_the_form_shows_the_grid_and_makes_the_items_left_ticked(): void
    {
        $form = ['name' => 'পাঞ্জাবি', 'kind' => 'ঈদ', 'unit_id' => $this->unit(), 'sell_price' => '৯৫০', 'buy_price' => '৬০০', 'sizes' => ['40', '42'], 'sizes_more' => '৪৪', 'colours' => 'লাল, নীল', 'designs' => '', 'low_stock_qty' => '২', 'codes' => '1'];
        $this->clean($this->get(route('panel.cloth_goods.create')));
        // First press: only the grid comes back.
        $this->from(route('panel.cloth_goods.create'))->post(route('panel.cloth_goods.store'), $form + ['step' => 'grid'])->assertRedirect(route('panel.cloth_goods.create'));
        $this->assertSame(0, ClothGood::query()->count());
        $page = $this->clean($this->get(route('panel.cloth_goods.create')))->assertSee('name="take[]"', false);
        $this->assertSame(6, substr_count((string) $page->getContent(), 'name="take[]"'));
        // Nobody asked for the grid but the words changed: it is shown again, nothing is made.
        $grid = ClothGrid::of($form);
        $this->post(route('panel.cloth_goods.store'), $form + ['step' => 'save', 'shown' => 'old', 'take' => [$grid->cells()[0]['key']]])->assertRedirect();
        $this->assertSame(0, ClothGood::query()->count());
        // One box is unticked, and 44 costs more.
        $take = array_column(array_filter($grid->cells(), fn ($c) => ! ($c['size'] === '44' && $c['colour'] === 'নীল')), 'key');
        $this->post(route('panel.cloth_goods.store'), $form + ['step' => 'save', 'shown' => $grid->mark(), 'take' => $take, 'size_sell' => ['', '', '১০০০']])->assertSessionHasNoErrors()->assertRedirect();
        $good = ClothGood::query()->firstOrFail();
        $this->assertSame(5, $good->variants()->count());
        $item = $this->cell($good, '44', 'লাল')->item;
        $this->assertSame('পাঞ্জাবি · লাল · 44', $item->name);
        $this->assertEquals(1000, $item->sell_price);
        $this->assertEquals(950, $this->cell($good, '40', 'নীল')->item->sell_price);
        $this->assertEquals(2, $item->low_stock_qty);
        $this->assertSame(['C00001', 'C00002', 'C00003', 'C00004', 'C00005'], Item::query()->orderBy('code')->pluck('code')->all());
        $this->clean($this->get(route('panel.cloth_goods.show', $good)))->assertSee('লাল')->assertSee('৪৪');
        $this->clean($this->get(route('panel.cloth_goods.index')))->assertSee('৪০, ৪২, ৪৪');
        $this->assertStringContainsString('5', AuditLog::query()->where('event', 'commerce.tailoring.good.created')->value('summary'));
        // Nothing ticked, a second one of the same name, words that are too long.
        $this->post(route('panel.cloth_goods.store'), ['name' => 'শার্ট'] + $form + ['step' => 'save', 'shown' => $grid->mark()])->assertSessionHasErrors('take');
        $this->post(route('panel.cloth_goods.store'), $form + ['step' => 'save', 'shown' => $grid->mark(), 'take' => $take])->assertSessionHasErrors('name');
        $this->post(route('panel.cloth_goods.store'), ['name' => 'শার্ট', 'colours' => str_repeat('ক', 25)] + $form + ['step' => 'grid'])->assertSessionHasErrors('colours');
        $this->post(route('panel.cloth_goods.store'), ['name' => ['x'], 'colours' => ['x'], 'sizes' => 'x', 'take' => 'x'])->assertSessionHasErrors(['name', 'colours', 'sizes']);
        $this->get(route('panel.cloth_goods.create'))->assertOk();
    }

    public function test_no_more_than_the_limit_at_once(): void
    {
        config(['hisabdali.cloth_goods.most_at_once' => 3]);
        $this->expectExceptionObject(new ClothException('many', ['n' => '3']));
        $this->good();
    }

    public function test_an_item_of_the_same_name_is_not_overwritten(): void
    {
        $this->good();
        $other = $this->good(['sizes' => [], 'colours' => ''], [], 'শার্ট');
        $this->assertSame('শার্ট', $other->variants()->first()->item->name);

        try {
            ClothBook::change($this->business, $other, ['name' => 'পাঞ্জাবি · লাল · 42']);
            $this->fail('A name that is taken was given.');
        } catch (ClothException $e) {
            $this->assertSame('name_taken', $e->reason);
        }
        $this->assertSame('শার্ট', $other->fresh()->name);
    }

    public function test_more_sizes_and_new_names_and_prices(): void
    {
        $good = $this->good();
        $this->clean($this->get(route('panel.cloth_goods.sizes', $good)))->assertSee('value="লাল, নীল"', false);
        $form = ['sizes' => ['40', '42', 'XL'], 'colours' => 'লাল, নীল', 'sell_price' => '1100'];
        $grid = ClothGrid::of($form);
        $this->from(route('panel.cloth_goods.sizes', $good))->post(route('panel.cloth_goods.sizes.store', $good), $form + ['step' => 'grid']);
        $this->clean($this->get(route('panel.cloth_goods.sizes', $good)))->assertSee(__('cloth_goods.grid.have'));
        // All are ticked by hand, also those it has: only the two new ones are made.
        $this->post(route('panel.cloth_goods.sizes.store', $good), $form + ['step' => 'save', 'shown' => $grid->mark(), 'take' => array_column($grid->cells(), 'key')])->assertRedirect(route('panel.cloth_goods.show', $good));
        $this->assertSame(6, $good->variants()->count());
        $this->assertEquals(1100, $this->cell($good, 'XL', 'লাল')->item->sell_price);

        $this->clean($this->get(route('panel.cloth_goods.edit', $good)));
        $this->put(route('panel.cloth_goods.update', $good), ['name' => 'সুতি পাঞ্জাবি', 'brand' => 'নমুনা'])->assertRedirect(route('panel.cloth_goods.show', $good));
        $this->assertSame('সুতি পাঞ্জাবি · লাল · XL', $this->cell($good, 'XL', 'লাল')->item->name);
        $this->assertSame('নমুনা', $this->cell($good, 'XL', 'লাল')->item->brand());

        $this->put(route('panel.cloth_goods.price', $good), ['new_sell' => '৯৯০', 'new_buy' => '', 'sizes' => ['XL', '40'], 'size_sell' => ['১২০০', '']])->assertSessionHas('success');
        $this->assertEquals(1200, $this->cell($good, 'XL', 'নীল')->item->sell_price);
        $this->assertEquals(990, $this->cell($good, '40', 'নীল')->item->sell_price);
        $this->assertEquals(600, $this->cell($good, '40', 'নীল')->item->buy_price);
        $this->assertStringNotContainsString('990', Ids::without((string) json_encode(AuditLog::query()->where('event', 'commerce.tailoring.good.priced')->first()?->toArray())));
    }

    public function test_stock_from_before_counts_once_and_a_size_with_stock_stays(): void
    {
        $good = $this->good();
        $v = $this->cell($good, '42', 'লাল');
        $this->clean($this->get(route('panel.cloth_goods.opening', $good)));
        $form = ['qty' => [$v->id => '৫', $this->cell($good, '40', 'লাল')->id => ''], 'rate' => '৬০০', 'day' => '2026-12-26'];
        $this->post(route('panel.cloth_goods.opening.store', $good), $form)->assertRedirect(route('panel.cloth_goods.show', $good));
        $this->assertSame(5.0, $v->item->fresh()->stockQty());
        // The same form again.
        $this->from(route('panel.cloth_goods.opening', $good))->post(route('panel.cloth_goods.opening.store', $good), $form)->assertSessionHas('error');
        $this->assertSame(5.0, $v->item->fresh()->stockQty());
        $this->assertSame(300000, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', '3030')->sum('l.credit'));

        $this->post(route('panel.cloth_goods.archive', $v))->assertSessionHas('error');
        $empty = $this->cell($good, '40', 'লাল');
        $this->post(route('panel.cloth_goods.archive', $empty))->assertSessionHas('success');
        $this->assertSame('archived', $empty->item->fresh()->status);
        // Added again: the old one comes back, no second is made.
        $this->assertSame(1, ClothBook::add($this->business, $good, ClothGrid::of(['sizes' => ['40'], 'colours' => 'লাল'])->cells(), []));
        $this->assertSame(4, $good->variants()->count());
        $this->assertSame('active', $empty->item->fresh()->status);
        ClothBook::archive($this->business, $empty);
        $this->post(route('panel.cloth_goods.restore', $empty))->assertSessionHas('success');
        $this->assertSame('active', $empty->item->fresh()->status);
    }

    public function test_goods_that_came_open_the_purchase_form_with_the_sizes(): void
    {
        $good = $this->good();
        $v = $this->cell($good, '42', 'লাল');
        $this->clean($this->get(route('panel.cloth_goods.arrived', $good)));
        $this->post(route('panel.cloth_goods.arrived.store', $good), ['qty' => [$v->id => '১২', $this->cell($good, '40', 'নীল')->id => '3'], 'rate' => '580'])->assertRedirect(route('panel.purchases.create'));
        $this->get(route('panel.purchases.create'))->assertOk()->assertSee('value="580"', false)->assertSee('value="12"', false)->assertSee((string) $v->item_id);
        $this->assertSame(0, Voucher::query()->count());
        $this->from(route('panel.cloth_goods.arrived', $good))->post(route('panel.cloth_goods.arrived.store', $good), ['qty' => [$v->id => '0']])->assertSessionHas('error');
        // And bought on that page it is stock of that size.
        PurchaseBook::purchase($this->business, ['voucher_date' => '2026-12-26', 'pay_mode' => 'none', 'party_id' => (string) Suppliers::quickAdd($this->business, 'মহাজন')->id, 'lines' => [['item_id' => (string) $v->item_id, 'unit_id' => $this->unit(), 'qty' => '12', 'rate' => '580']]], (string) $this->user->id);
        $this->assertSame(12.0, $v->item->fresh()->stockQty());
    }

    public function test_an_old_item_is_tied_and_taken_off(): void
    {
        $this->post(route('panel.cloth_goods.store'), ['name' => 'শার্ট', 'unit_id' => $this->unit(), 'step' => 'tie'])->assertRedirect();
        $good = ClothGood::query()->firstOrFail();
        $old = $this->good(['sizes' => [], 'colours' => ''], [], 'পুরোনো লাল শার্ট ৪০');
        $item = $old->variants()->first()->item;
        ClothBook::untie($this->business, ClothBook::variants($old)->first());
        $this->clean($this->get(route('panel.cloth_goods.tie', $good)))->assertSee('পুরোনো লাল শার্ট ৪০');
        $this->post(route('panel.cloth_goods.tie.store', $good), ['item_id' => $item->id, 'size' => '৪০', 'colour' => 'লাল'])->assertSessionHas('success');
        $this->assertSame('শার্ট · লাল · 40', $item->fresh()->name);
        $this->post(route('panel.cloth_goods.tie.store', $good), ['item_id' => $item->id, 'size' => '42'])->assertSessionHasErrors('item_id');
        $this->delete(route('panel.cloth_goods.untie', $this->cell($good, '40', 'লাল')))->assertSessionHas('success');
        $this->assertSame('active', $item->fresh()->status);
    }

    public function test_what_was_sold_agrees_with_the_books(): void
    {
        $good = $this->good();
        $red = $this->cell($good, '42', 'লাল');
        $blue = $this->cell($good, '40', 'নীল');
        $slow = $this->cell($good, '42', 'নীল');
        $this->here($red, '5');
        $this->here($blue, '10');
        $this->here($slow, '2', '2026-09-01');
        $sale = $this->sell([[$red, '3', '950'], [$blue, '1', '900']], '2026-12-20', '50');
        $this->sell([[$red, '1', '950']], '2026-11-30');
        $line = $sale->lines()->where('item_id', $blue->item_id)->firstOrFail();
        SalesService::createReturn($this->business, $sale, ['voucher_date' => '2026-12-21', 'return_reason' => 'সাইজ বদল করলেন', 'lines' => [(string) $line->id => ['qty' => '1']], 'refunds' => [['account_id' => (string) Suppliers::accountId($this->business, '1010'), 'amount' => (string) (($line->amount_paisa - $line->discount_paisa) / 100)]]], (string) $this->user->id);

        $sold = ClothSold::of($this->business, ReportPeriod::make('this_month'));
        $income = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.account_type', 'income')->where('l.entry_date', '>=', '2026-12-01')->selectRaw('sum(l.credit) - sum(l.debit) as net')->value('net');
        $this->assertSame($income, $sold['paisa']);
        $this->assertSame([['word' => 'লাল', 'qty' => '৩ পিস', 'paisa' => $sold['paisa']]], ClothSold::by($sold['rows'], 'colour'));
        $this->assertSame([$red->id], ClothSold::again($sold['rows'])->map(fn ($r) => $r['variant']->id)->all());
        $this->assertSame([$slow->id], ClothSold::slow($this->business)->map(fn ($r) => $r['variant']->id)->all());
        $this->clean($this->get(route('panel.cloth_goods.sold')))->assertSee(__('cloth_goods.sold.again'));
        $this->clean($this->get(route('panel.cloth_goods.sold', ['good' => $good->id, 'period' => 'last_month'])))->assertSee('৯৫০');
        $this->get(route('panel.cloth_goods.sold', ['export' => 'csv']))->assertOk();
        $this->get(route('panel.cloth_goods.sold', ['export' => 'pdf']))->assertOk()->assertSee('পাঞ্জাবি');
        $this->get(route('panel.cloth_goods.index', ['export' => 'xlsx']))->assertOk();

        // Another size: the memo opens on the common return page.
        $this->get(route('panel.cloth_goods.exchange', ['memo' => $sale->number]))->assertRedirect(route('panel.sale_returns.create', ['sale' => $sale->id]));
        $this->get(route('panel.cloth_goods.exchange', ['memo' => '১']))->assertRedirect(route('panel.sale_returns.create', ['sale' => $sale->id]));
        $this->get(route('panel.cloth_goods.exchange', ['memo' => '99']))->assertSessionHas('error');
    }

    public function test_two_taps_on_the_sale_form_and_the_counter(): void
    {
        $good = $this->good();
        $this->get(route('panel.sales.create'))->assertOk()->assertSee('data-cloth-pick="sale"', false)->assertSee('data-cloth-item="'.$this->cell($good, '42', 'লাল')->item_id, false);
        $this->get(route('panel.pos.index'));
        $counter = \App\Modules\Pos\Models\Outlet::query()->first() ?? tap(new \App\Modules\Pos\Models\Outlet)->forceFill(['business_id' => $this->business->id, 'name' => 'দোকান', 'stock_location_id' => (string) Stores::ensureDefault($this->business)->id]);
        $counter->exists || $counter->save();
        $this->get(route('panel.pos.screen', $counter))->assertOk()->assertSee('data-cloth-pick="pos"', false)->assertSee("addEventListener('cloth:pick'", false);
        // Labels of the sizes that have a number.
        ClothBook::codes($this->business, $good);
        $this->get(route('panel.pos.labels', ['item' => [$this->cell($good, '42', 'লাল')->item_id]]))->assertOk()->assertSee('পাঞ্জাবি · লাল · 42 · C00003');
        $this->clean($this->get(route('panel.cloth_goods.show', $good)))->assertSee(__('cloth_goods.labels.print'));
        // A shop without the module sees nothing of it.
        DB::table('business_modules')->where('business_id', $this->business->id)->where('module', 'M62')->update(['enabled' => false]);
        $this->freshAccess();
        $this->get(route('panel.sales.create'))->assertOk()->assertDontSee('data-cloth-pick', false);
        $this->get(route('panel.cloth_goods.index'))->assertRedirect();
    }

    public function test_the_shop_of_somebody_else_and_who_may_only_look(): void
    {
        $good = $this->good();
        $v = $this->cell($good, '42', 'লাল');
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.cloth_goods.show', $good))->assertOk()->assertDontSee(route('panel.cloth_goods.archive', $v), false);
        $this->get(route('panel.cloth_goods.create'))->assertForbidden();
        $this->post(route('panel.cloth_goods.archive', $v))->assertForbidden();

        [, $theirs] = $this->owner('clothing');
        $this->clothOn($theirs);
        $this->freshAccess();
        $this->get(route('panel.cloth_goods.show', $good))->assertNotFound();
        $this->post(route('panel.cloth_goods.archive', $v))->assertNotFound();
        $this->post(route('panel.cloth_goods.tie.store', $good), ['item_id' => $v->item_id])->assertNotFound();
        $this->get(route('panel.cloth_goods.sold', ['good' => $good->id]))->assertOk()->assertDontSee('পাঞ্জাবি');
    }

    public function test_every_page_in_english(): void
    {
        $good = $this->good(['sizes' => ['40', '42'], 'colours' => 'red, blue', 'designs' => 'flowers, checks'], ['codes' => true], 'Panjabi');
        $this->here($this->cell($good, '42', 'red', 'checks'), '3');
        $this->sell([[$this->cell($good, '42', 'red', 'checks'), '2', '950']]);

        foreach (['index', 'create', 'sold'] as $page) {
            $this->english(route('panel.cloth_goods.'.$page));
        }
        foreach (['show', 'edit', 'sizes', 'tie', 'arrived', 'opening'] as $page) {
            $this->english(route('panel.cloth_goods.'.$page, $good));
        }
        $this->from(route('panel.cloth_goods.create'))->post(route('panel.cloth_goods.store'), ['name' => 'Shirt', 'unit_id' => $this->unit(), 'sizes' => ['S', 'M'], 'colours' => 'white', 'step' => 'grid']);
        $this->english(route('panel.cloth_goods.create'));
    }
}
