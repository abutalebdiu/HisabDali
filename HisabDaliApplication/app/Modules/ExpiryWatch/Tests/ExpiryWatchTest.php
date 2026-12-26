<?php

namespace App\Modules\ExpiryWatch\Tests;

use App\Models\Voucher;
use App\Modules\ExpiryWatch\Support\ExpiredSaleException;
use App\Modules\ExpiryWatch\Support\Watch;
use App\Modules\ExpiryWatch\Support\WatchSettings;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Support\FeedGoodException;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\FeedGoods\Tests\ShopSetup;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\StockAlerts;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Support\Stores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M60.04 Goods out of date: seen in time, never sold, given back or thrown away. The clock stands at 22 December 2026. Added by hand (batch 37). */
class ExpiryWatchTest extends TestCase
{
    use RefreshDatabase;
    use ShopSetup;

    private function drug(string $name = 'Worm drug', string $kind = 'medicine', array $good = []): FeedGood
    {
        return $this->goods($name, ['kind' => $kind] + $good, ['base_unit_id' => $this->unit('piece'), 'pack_unit_id' => null, 'pack_factor' => null, 'sell_price' => '45']);
    }

    /** Pieces of one good come in, with the day on the packet. */
    private function came(FeedGood $good, string $lot, string $expiry, string $qty = '10', string $day = '2026-11-01'): Voucher
    {
        $this->party ??= (string) $this->company('Sobuj Vet')->party_id;

        return $this->buy($this->party, $good, $day, $qty, '35', ['unit_id' => $this->unit($good->kind === 'feed' ? 'kg' : 'piece'), 'batch_no' => $lot, 'expiry_date' => $expiry]);
    }

    private ?string $party = null;

    /** @param array<string, mixed> $more @param array<string, mixed> $line */
    private function sell(FeedGood $good, string $qty, array $more = [], array $line = [], ?string $channel = null): Voucher
    {
        $taka = (string) (45 * (int) $qty);

        return SalesService::createSale($this->business, $more + ['voucher_date' => '2026-12-22', 'party_id' => null, 'items' => [$line + ['item_id' => (string) $good->item_id, 'qty' => $qty, 'unit_id' => $this->unit($good->kind === 'feed' ? 'kg' : 'piece'), 'rate' => '45', 'stock_location_id' => (string) Stores::ensureDefault($this->business)->id]],
            'payments' => [['account_id' => $this->account('1010'), 'amount' => $taka]]], (string) $this->user->id, 'web', $channel)[0];
    }

    private function left(string $lot): float
    {
        return (float) Lot::query()->where('lot_no', $lot)->value('qty_balance');
    }

    private function refused(callable $sale, string $reason): void
    {
        $before = Voucher::query()->count();

        try {
            $sale();
            $this->fail('This sale has to be refused.');
        } catch (ExpiredSaleException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringContainsString($e->values['item'], $e->userMessage());
        }

        $this->assertSame($before, Voucher::query()->count());
    }

    public function test_medicine_that_is_out_of_date_is_never_sold(): void
    {
        foreach (['medicine', 'vaccine', 'supplement'] as $kind) {
            $good = $this->drug('Good '.$kind, $kind);
            $this->came($good, strtoupper($kind), '2026-12-10');
            $old = (string) Lot::query()->where('lot_no', strtoupper($kind))->value('id');
            $this->refused(fn () => $this->sell($good, '1'), 'never');
            // Named, ticked and with a word: no help.
            $this->refused(fn () => $this->sell($good, '1', ['expired_note' => 'he knows'], ['lot_id' => $old, 'confirm_expired' => true]), 'never');
        }

        // Some that is good: it goes first, and no piece comes from the old lot.
        $this->came($good, 'FRESH', '2027-05-01', '4');
        $this->sell($good, '3');
        $this->assertSame([1.0, 10.0], [$this->left('FRESH'), $this->left('SUPPLEMENT')]);
        $this->refused(fn () => $this->sell($good, '2'), 'never_left');
        // The last day itself is still good.
        $today = $this->drug('Last day');
        $this->came($today, 'TODAY', '2026-12-22');
        $this->sell($today, '1');
        $this->assertSame(9.0, $this->left('TODAY'));
        // A sale of a day when it was good may be written late.
        $this->sell($good, '2', ['voucher_date' => '2026-12-05']);
    }

    public function test_the_pages_of_sale_refuse_it_in_plain_words(): void
    {
        $good = $this->drug();
        $this->came($good, 'OLD', '2026-12-10');
        $form = fn (array $more = []) => $more + ['voucher_date' => '2026-12-22', 'items' => [['item_id' => (string) $good->item_id, 'qty' => '১', 'unit_id' => $this->unit('piece'), 'rate' => '45', 'stock_location_id' => (string) Stores::ensureDefault($this->business)->id]], 'payments' => [['account_id' => $this->account('1010'), 'amount' => '45']], 'confirm_below_cost' => '1'];
        $this->from(route('panel.sales.create'))->post(route('panel.sales.store'), $form(['expired_ok' => '1', 'expired_note' => 'জানে']))->assertRedirect(route('panel.sales.create'))->assertSessionHas('error', fn (string $m) => str_contains($m, 'Worm drug') && str_contains($m, 'বিক্রি করা যায় না'))->assertSessionDoesntHaveErrors('expired_note');
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
    }

    public function test_feed_is_sold_knowingly_only_by_who_may_and_with_a_word(): void
    {
        $feed = $this->goods('Layer feed');
        $this->came($feed, 'OLDFEED', '2026-12-10', '100');
        $this->refused(fn () => $this->sell($feed, '5'), 'ask');
        $form = fn (array $more = []) => $more + ['voucher_date' => '2026-12-22', 'items' => [['item_id' => (string) $feed->item_id, 'qty' => '5', 'unit_id' => $this->unit('kg'), 'rate' => '45', 'stock_location_id' => (string) Stores::ensureDefault($this->business)->id]], 'payments' => [['account_id' => $this->account('1010'), 'amount' => '225']], 'confirm_below_cost' => '1'];
        $this->get(route('panel.sales.create'))->assertOk()->assertDontSee('জেনে বিক্রি করছি');
        $this->followingRedirects()->from(route('panel.sales.create'))->post(route('panel.sales.store'), $form())->assertOk()->assertSee('name="expired_ok"', false)->assertSee('জেনে বিক্রি করছি');
        $this->from(route('panel.sales.create'))->post(route('panel.sales.store'), $form(['expired_ok' => '1']))->assertSessionHasErrors('expired_note');
        $this->post(route('panel.sales.store'), $form(['expired_ok' => '1', 'expired_note' => 'ক্রেতা জেনে নিচ্ছেন']))->assertSessionHasNoErrors();
        $sale = Voucher::query()->where('voucher_type', 'sale')->sole();
        $this->assertSame('ক্রেতা জেনে নিচ্ছেন', $sale->lines()->where('line_kind', 'item')->sole()->meta['expired_note']);
        $this->assertSame(95.0, $this->left('OLDFEED'));
        $this->get(route('panel.sales.show', $sale))->assertOk()->assertSee('মেয়াদ শেষ জেনে বিক্রি: ক্রেতা জেনে নিচ্ছেন');

        // Somebody who may sell but not put the stock right.
        $this->only(['core.sales.sale.view', 'core.sales.sale.create']);
        $this->refused(fn () => $this->sell($feed, '1', ['expired_note' => 'why not']), 'not_yours');
        $this->followingRedirects()->from(route('panel.sales.create'))->post(route('panel.sales.store'), $form())->assertOk()->assertDontSee('name="expired_ok"', false);
        // Good feed needs nothing.
        $this->came($feed, 'NEWFEED', '2027-04-01', '10');
        $this->sell($feed, '10', ['expired_note' => 'not needed']);
        $this->assertSame([95.0, 0.0], [$this->left('OLDFEED'), $this->left('NEWFEED')]);
    }

    public function test_the_list_is_no_way_round_while_old_medicine_lies_in_the_shop(): void
    {
        $good = $this->drug();
        $this->came($good, 'OLD', '2026-12-10');
        $this->from(route('panel.feed_goods.index'))->delete(route('panel.feed_goods.destroy', $good->item_id))->assertSessionHas('error');
        $words = ['animals' => [], 'company_party_id' => null, 'company_name' => null];

        foreach (['feed', 'tool'] as $kind) {
            try {
                Goods::change($this->business, $good->refresh(), ['kind' => $kind] + $words, (string) $this->user->id);
                $this->fail('Old medicine became '.$kind);
            } catch (FeedGoodException $e) {
                $this->assertSame(['old_stock', 'kind'], [$e->reason, $e->field]);
                $this->assertStringContainsString('Worm drug', $e->userMessage());
            }
        }

        $this->refused(fn () => $this->sell($good->refresh(), '1'), 'never');
        // Another kind that is held as strictly, and off the list when the old ones are gone.
        Goods::change($this->business, $good->refresh(), ['kind' => 'vaccine'] + $words, (string) $this->user->id);
        Watch::throwAway($this->business, Lot::query()->with('item')->where('lot_no', 'OLD')->sole(), ['store_id' => (string) Stores::ensureDefault($this->business)->id, 'qty' => '10', 'reason' => 'Out of date', 'done_on' => '2026-12-22', 'form_key' => (string) Str::uuid()], (string) $this->user->id);
        $this->delete(route('panel.feed_goods.destroy', $good->item_id))->assertSessionHas('success');
    }

    public function test_a_bill_of_the_counter_that_was_offline_is_kept_and_the_owner_hears_of_it(): void
    {
        $good = $this->drug();
        $this->came($good, 'OLD', '2026-12-10');
        $this->sell($good, '2', channel: Posting::SYNC);
        $this->assertSame(8.0, $this->left('OLD'));
        $note = Notification::query()->withoutGlobalScopes()->where('type', 'feed_shop.expiry')->where('channel', 'in_app')->sole();
        $this->assertStringContainsString('Worm drug', (string) $note->body);
        $this->assertStringContainsString('expiry_watch', (string) $note->url);
        // One that is fine says nothing.
        $this->came($good, 'FINE', '2027-10-01');
        $this->sell($good, '2', channel: Posting::SYNC);
        $this->assertSame(1, Notification::query()->withoutGlobalScopes()->where('type', 'feed_shop.expiry')->where('channel', 'in_app')->count());
    }

    public function test_another_business_and_other_goods_are_as_before(): void
    {
        $tool = $this->goods('Feeder', ['kind' => 'tool'], ['base_unit_id' => $this->unit('piece'), 'pack_unit_id' => null, 'pack_factor' => null]);
        \App\Modules\Lots\Support\LotService::setTracking($this->business, $tool->item, true, true);
        $this->came($tool, 'TOOL', '2026-12-10');
        $this->sell($tool, '1');
        $this->assertSame(9.0, $this->left('TOOL'));

        $good = $this->drug();
        $this->came($good, 'OLD', '2026-12-10');
        \App\Models\BusinessModule::query()->where('module', 'M60')->update(['enabled' => false]);
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        $this->business->refresh()->unsetRelations();
        $this->sell($good, '1');
        $this->assertSame(9.0, $this->left('OLD'));
    }

    public function test_the_list_by_tab_with_what_was_paid_and_two_ways_to_get_rid_of_it(): void
    {
        $good = $this->drug();
        $feed = $this->goods('Layer feed');
        $buy = $this->came($good, 'OVER', '2026-12-10');
        $this->came($good, 'JAN', '2027-01-10', '6');
        $this->came($feed, 'FEB', '2027-02-10', '100');
        $this->came($feed, 'LATE', '2028-01-01', '50');
        $this->assertSame(['over' => 1, '30' => 1, '60' => 2, '90' => 2], Watch::counts($this->business, [], '2026-12-22'));
        $this->sell($good, '1');

        $over = Lot::query()->where('lot_no', 'OVER')->sole();
        $this->clean($this->get(route('panel.expiry_watch.index')))->assertSee('OVER')->assertDontSee('JAN')->assertSee('Sobuj Vet')->assertSee($buy->number)->assertSee('৳৩৫০')->assertSee(route('panel.purchases.return_create', ['purchase' => $buy, 'lot' => $over]), false);
        $this->clean($this->get(route('panel.expiry_watch.index', ['tab' => '60'])))->assertSee('JAN')->assertSee('FEB')->assertDontSee('LATE');
        $this->clean($this->get(route('panel.expiry_watch.index', ['tab' => '60', 'kind' => 'feed'])))->assertSee('FEB')->assertDontSee('JAN');
        $this->get(route('panel.expiry_watch.index', ['tab' => ['x'], 'kind' => ['y'], 'company' => ['z']]))->assertOk();

        foreach (['index', 'days'] as $page) {
            $this->english(route('panel.expiry_watch.'.$page));
        }

        $this->english(route('panel.expiry_watch.away', $over));

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.expiry_watch.index', ['tab' => 'over', 'export' => $format]))->assertOk();
        }

        // Back to the company: from this very lot, although another one would go out first.
        $this->withSession(['locale' => 'bn'])->get(route('panel.purchases.return_create', ['purchase' => $buy, 'lot' => $over]))->assertOk()->assertSee('name="lines['.($line = $buy->lines()->where('line_kind', 'item')->sole()->id).'][lot_id]"', false);
        $this->post(route('panel.purchases.return_store', $buy), ['voucher_date' => '2026-12-22', 'reason' => 'মেয়াদ শেষ', 'lines' => [$line => ['qty' => '৪', 'lot_id' => $over->id]]])->assertSessionHasNoErrors();
        $this->assertSame([6.0, 5.0], [$this->left('OVER'), $this->left('JAN')]);

        // Thrown away: once, however often it is sent; taken back on the page of the paper.
        $data = ['form_key' => (string) Str::uuid(), 'store_id' => (string) Stores::ensureDefault($this->business)->id, 'qty' => '২', 'reason' => 'মেয়াদ শেষ', 'done_on' => '2026-12-22'];
        $spoilt = fn () => $this->net('5230');
        $this->post(route('panel.expiry_watch.away.store', $over), $data)->assertSessionHasNoErrors();
        $this->post(route('panel.expiry_watch.away.store', $over), $data)->assertSessionHasNoErrors();
        $this->assertSame([4.0, 1], [$this->left('OVER'), StockEntry::query()->where('kind', 'damage')->count()]);
        $this->assertSame(7000, $spoilt());
        $this->post(route('panel.expiry_watch.away.store', $over), ['form_key' => (string) Str::uuid(), 'qty' => '50'] + $data)->assertSessionHasErrors('qty');
        $this->post(route('panel.stock.paper_reverse', StockEntry::query()->where('kind', 'damage')->sole()), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(6.0, $this->left('OVER'));
    }

    public function test_who_may_see_and_do(): void
    {
        $good = $this->drug();
        $this->came($good, 'OVER', '2026-12-10');
        $lot = Lot::query()->sole();
        $this->only(['core.inventory.lot.view']);
        $this->get(route('panel.expiry_watch.index'))->assertOk()->assertSee('OVER')->assertDontSee('৳৩৫০')->assertDontSee(route('panel.expiry_watch.away', $lot))->assertDontSee('/return?lot=');
        $this->get(route('panel.expiry_watch.away', $lot))->assertForbidden();
        $this->get(route('panel.expiry_watch.days'))->assertForbidden();
        $this->only([]);
        $this->get(route('panel.expiry_watch.index'))->assertForbidden();
        // The lot of another shop is not there.
        [$other, $theirs] = $this->owner('feed');
        $this->shopOn($theirs);
        $this->asMember($other, $theirs);
        $this->get(route('panel.expiry_watch.away', $lot))->assertNotFound();
    }

    public function test_a_word_in_time_by_kind_by_good_and_once_more_and_one_for_many(): void
    {
        $told = fn (string $type) => Notification::query()->withoutGlobalScopes()->where('type', $type)->where('channel', 'in_app')->count();
        $drug = $this->drug();
        $this->came($drug, 'D50', '2027-02-10');
        $feed = $this->goods('Layer feed');
        $this->came($feed, 'F20', '2027-01-11', '100');
        // Medicine 60 days before: told; feed 15 days before: not yet, though the shop has 30 days in general.
        $this->assertSame(['expiring' => 1, 'expired' => 0], array_slice(StockAlerts::runFor($this->business, '2026-12-22'), 0, 2));
        $this->assertSame([1, 0], [$told('stock.lot_expiring'), $told('feed_shop.expiry')]);
        $this->assertSame(0, StockAlerts::runFor($this->business, '2026-12-23')['expiring']);
        $this->assertSame(1, StockAlerts::runFor($this->business, '2026-12-27')['expiring']);

        // Its own days for this one good, and no word for tools.
        $own = $this->drug('Other drug', 'medicine', ['expiry_days' => '200']);
        $this->came($own, 'O150', '2027-05-20');
        $this->assertSame(1, StockAlerts::runFor($this->business, '2026-12-28')['expiring']);
        // Seven days before the end once more, and when it is over; two on one day are one notice.
        $this->assertSame(1, StockAlerts::runFor($this->business, '2027-01-04')['expiring']);
        $this->assertSame(0, StockAlerts::runFor($this->business, '2027-01-05')['expiring']);
        $before = $told('stock.lot_expiring');
        $this->assertSame(['expiring' => 1, 'expired' => 1], array_slice(StockAlerts::runFor($this->business, '2027-02-04'), 0, 2));
        $this->assertSame([$before, 1], [$told('stock.lot_expiring'), $told('feed_shop.expiry')]);
        $this->assertStringContainsString('১টি লটের মেয়াদ শেষের পথে। ১টি লটের মেয়াদ শেষ।', (string) Notification::query()->withoutGlobalScopes()->where('type', 'feed_shop.expiry')->where('channel', 'in_app')->value('body'));
        $this->assertSame([], DB::table('stock_alerts')->where('notified', false)->pluck('id')->all());
    }

    public function test_the_days_are_the_shops_own_in_bangla_digits(): void
    {
        $this->clean($this->get(route('panel.expiry_watch.days')));
        $this->put(route('panel.expiry_watch.days.save'), ['days' => ['feed' => '২০', 'medicine' => '৯০', 'vaccine' => '45', 'supplement' => '0'], 'again_days' => '৫'])->assertSessionHasNoErrors()->assertRedirect(route('panel.expiry_watch.index'));
        $this->assertSame(['days' => ['feed' => 20, 'medicine' => 90, 'vaccine' => 45, 'supplement' => 0], 'again_days' => 5], WatchSettings::of($this->business->refresh()));
        $this->put(route('panel.expiry_watch.days.save'), ['days' => ['feed' => '900'], 'again_days' => '-1'])->assertSessionHasErrors(['days.feed', 'days.medicine', 'again_days']);
        $good = $this->drug();
        $this->put(route('panel.feed_goods.update', $good->item_id), ['kind' => 'medicine', 'expiry_days' => '১২০'])->assertSessionHasNoErrors();
        $this->assertSame(120, $good->refresh()->expiry_days);
        $this->clean($this->get(route('panel.feed_goods.edit', $good->item_id)));
    }
}
