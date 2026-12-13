<?php

namespace App\Modules\Lots\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Models\LotAllocation;
use App\Modules\Lots\Models\StockAlert;
use App\Modules\Lots\Support\LotException;
use App\Modules\Lots\Support\LotService;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Lots\Support\StockAlerts;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M09.03 lots and expiry, M09.04 low stock. Hand-written; not run in the
 * build sandbox. Harvest lots (M08.02) are in LotHarvestTest.
 *
 * The page tests need the new permission keys (core.inventory.lot.*) in
 * Permissions::rows() (see the batch 7 report).
 */
class LotTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        LotTracker::forget();
    }

    private function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    private function day(int $offset): string
    {
        return now('Asia/Dhaka')->addDays($offset)->toDateString();
    }

    private function kg(): string
    {
        return Unit::where('key', 'kg')->value('id');
    }

    /** A kg item; $lots null leaves it to the kind (goods: no lots). */
    private function item(string $name = 'ধানের বীজ', ?bool $lots = true, bool $expiry = false, ?string $low = null): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id,
            'item_type' => 'input',
            'name' => $name,
            'category_id' => ProductCategory::query()->value('id'),
            'base_unit_id' => $this->kg(),
            'buy_price' => 80,
            'sell_price' => 90,
            'track_stock' => true,
            'low_stock_qty' => $low,
            'track_lots' => $lots,
            'track_expiry' => $expiry,
        ])->save();

        return $item->refresh();
    }

    private function home(): StockLocation
    {
        return Stores::ensureDefault($this->business);
    }

    private function store(string $name = 'হাটের গুদাম'): StockLocation
    {
        $store = new StockLocation;
        $store->forceFill(['business_id' => $this->business->id, 'name' => $name, 'kind' => 'rented_store', 'status' => StockLocation::ACTIVE])->save();

        return $store;
    }

    private function in(Item $item, string $qty, ?StockLocation $store = null, ?string $date = null): Lot
    {
        $entry = Adjustments::create($this->business, 'adjust_in', [
            'item_id' => $item->id, 'store_id' => ($store ?? $this->home())->id, 'qty' => $qty, 'unit_id' => $this->kg(),
            'rate' => '80', 'date' => $date ?? $this->today(), 'reason' => 'পরীক্ষার মাল এলো',
        ], Posting::ONLINE, $this->owner['user']->id);

        return Lot::withoutGlobalScope('business')->where('source_ref_id', (string) $entry->getKey())->firstOrFail();
    }

    private function out(Item $item, string $qty, ?StockLocation $store = null, ?string $date = null): void
    {
        Adjustments::create($this->business, 'adjust_out', [
            'item_id' => $item->id, 'store_id' => ($store ?? $this->home())->id, 'qty' => $qty, 'unit_id' => $this->kg(),
            'date' => $date ?? $this->today(), 'reason' => 'পরীক্ষার মাল গেল',
        ], Posting::ONLINE, $this->owner['user']->id);
    }

    private function expire(Lot $lot, string $date): Lot
    {
        LotService::update($lot, ['expires_on' => $date, 'made_on' => null, 'notes' => null], (int) $lot->fresh()->version, $this->owner['user']->id);

        return $lot->fresh();
    }

    private function line(Item $item, string $type, int $qtyBase, array $lot = []): array
    {
        return ['item' => $item, 'store' => $this->home(), 'type' => $type, 'qty_base' => $qtyBase] + $lot;
    }

    private function source(): array
    {
        return ['type' => 'test', 'id' => (string) Str::uuid()];
    }

    public function test_items_without_lots_move_exactly_as_before(): void
    {
        $item = $this->item('মসুর ডাল', lots: null);
        $item->forceFill(['item_type' => 'goods'])->save();

        Adjustments::create($this->business, 'adjust_in', [
            'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '10', 'unit_id' => $this->kg(),
            'rate' => '100', 'date' => $this->today(), 'reason' => 'পরীক্ষার মাল এলো',
        ], Posting::ONLINE, $this->owner['user']->id);
        $this->out($item, '4');

        $this->assertFalse(LotTracker::tracks($item->fresh()));
        $this->assertSame(0, Lot::withoutGlobalScope('business')->count());
        $this->assertSame(0, LotAllocation::withoutGlobalScope('business')->count());
        $this->assertSame(0, StockMovement::withoutGlobalScope('business')->whereNotNull('lot_id')->count());
        $this->assertSame(6000, StockService::onHand($item->id));
    }

    public function test_stock_in_of_a_lot_item_makes_a_numbered_lot(): void
    {
        $item = $this->item();
        $lot = $this->in($item, '10');

        $this->assertStringStartsWith('LT-', $lot->lot_no);
        $this->assertSame('adjust', $lot->source_type);
        $this->assertSame('10.000', (string) $lot->qty_balance);
        $this->assertSame(Lot::OPEN, $lot->status);
        $this->assertSame($lot->id, StockMovement::withoutGlobalScope('business')->where('item_id', $item->id)->value('lot_id'));
        $this->assertSame(10000, LotTracker::balance($lot->id, $this->home()->id));
    }

    public function test_stock_out_takes_no_lot_stock_first_then_the_lot_that_expires_first(): void
    {
        $item = $this->item('ছত্রাকনাশক', lots: false);
        Adjustments::create($this->business, 'adjust_in', [
            'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '5', 'unit_id' => $this->kg(),
            'rate' => '80', 'date' => $this->today(), 'reason' => 'আগের মজুদ এলো',
        ], Posting::ONLINE, $this->owner['user']->id);

        // MSG-M09.03-16: switching lots on keeps the 5 kg as "লট ছাড়া".
        $this->assertSame('tracking_started', LotService::setTracking($this->business, $item->fresh(), true, true, $this->owner['user']->id));
        $item = $item->fresh();

        $later = $this->expire($this->in($item, '10'), $this->day(60));
        $sooner = $this->expire($this->in($item, '10'), $this->day(10));

        $this->out($item, '12');

        $this->assertSame('10.000', (string) $later->fresh()->qty_balance);
        $this->assertSame('3.000', (string) $sooner->fresh()->qty_balance);
        $this->assertSame(0, LotTracker::noLotBalance($item, $this->home()));
        $this->assertTrue($sooner->fresh()->ever_out);
    }

    public function test_an_expired_lot_is_used_last_and_marked(): void
    {
        $item = $this->item('কীটনাশক', lots: true, expiry: true);
        $old = $this->expire($this->in($item, '4', date: $this->day(-30)), $this->day(-5));
        $fresh = $this->expire($this->in($item, '3'), $this->day(90));

        $this->out($item, '5');

        $this->assertSame('0.000', (string) $fresh->fresh()->qty_balance);
        $this->assertSame('2.000', (string) $old->fresh()->qty_balance);
        $this->assertTrue((bool) LotAllocation::withoutGlobalScope('business')->where('lot_id', $old->id)->where('qty_base', '<', 0)->value('expired'));
    }

    public function test_naming_a_lot_with_too_little_is_refused_online_and_picked_again_through_sync(): void
    {
        $item = $this->item();
        $a = $this->in($item, '3');
        $b = $this->in($item, '10');

        try {
            StockService::move($this->business, [$this->line($item, 'adjust_out', 5000, ['lot_id' => $a->id])], $this->source(), $this->today());
            $this->fail('A named lot with too little must be refused online.');
        } catch (LotException $e) {
            $this->assertSame(LotException::LOT_SHORT, $e->reason);
            $this->assertSame($a->lot_no, $e->values['lot']);
        }

        StockService::move($this->business, [$this->line($item, 'adjust_out', 5000, ['lot_id' => $a->id])], $this->source(), $this->today(), channel: Posting::SYNC);

        $this->assertSame('0.000', (string) $a->fresh()->qty_balance);
        $this->assertSame('8.000', (string) $b->fresh()->qty_balance);
        $this->assertTrue((bool) LotAllocation::withoutGlobalScope('business')->where('lot_id', $b->id)->where('qty_base', '<', 0)->value('repicked'));
        $this->assertSame(Lot::DEPLETED, $a->fresh()->status);
    }

    public function test_an_expired_named_lot_needs_a_tick_online(): void
    {
        $item = $this->item('কীটনাশক', lots: true, expiry: true);
        $lot = $this->expire($this->in($item, '4', date: $this->day(-30)), $this->day(-2));

        try {
            StockService::move($this->business, [$this->line($item, 'sale_out', 1000, ['lot_id' => $lot->id])], $this->source(), $this->today());
            $this->fail('An expired lot must ask first.');
        } catch (LotException $e) {
            $this->assertSame(LotException::EXPIRED_NOT_CONFIRMED, $e->reason);
        }

        StockService::move($this->business, [$this->line($item, 'sale_out', 1000, ['lot_id' => $lot->id, 'confirm_expired' => true])], $this->source(), $this->today());
        $this->assertSame('3.000', (string) $lot->fresh()->qty_balance);
    }

    public function test_a_supplier_batch_joins_its_lot_and_a_clash_gets_a_suffix(): void
    {
        $item = $this->item('ইউরিয়া সার', lots: true, expiry: true);
        $batch = ['lot_no' => 'CB-2508', 'expires_on' => $this->day(300), 'source_type' => 'purchase'];

        StockService::move($this->business, [$this->line($item, 'purchase_in', 50000, ['new_lot' => $batch, 'total_paisa' => 135000])], $this->source(), $this->today());
        StockService::move($this->business, [$this->line($item, 'purchase_in', 50000, ['new_lot' => $batch, 'total_paisa' => 135000])], $this->source(), $this->today());

        $lots = Lot::withoutGlobalScope('business')->where('item_id', $item->id)->get();
        $this->assertCount(1, $lots);
        $this->assertSame('100.000', (string) $lots->first()->qty_balance);

        // Same number, other expiry: a new lot with "-2" (MSG-M09.03-08).
        StockService::move($this->business, [$this->line($item, 'purchase_in', 10000, ['new_lot' => ['expires_on' => $this->day(200)] + $batch, 'total_paisa' => 27000])], $this->source(), $this->today());
        $this->assertTrue(Lot::withoutGlobalScope('business')->where('lot_no', 'CB-2508-2')->exists());
    }

    public function test_an_expiry_is_needed_when_the_line_says_so_and_never_ten_years_out(): void
    {
        $item = $this->item('ওষুধ', lots: true, expiry: true);

        try {
            StockService::move($this->business, [$this->line($item, 'purchase_in', 1000, ['new_lot' => ['lot_no' => 'M-1', 'require_expiry' => true], 'total_paisa' => 1000])], $this->source(), $this->today());
            $this->fail('The expiry date is required here.');
        } catch (LotException $e) {
            $this->assertSame(LotException::EXPIRY_REQUIRED, $e->reason);
        }

        try {
            StockService::move($this->business, [$this->line($item, 'purchase_in', 1000, ['new_lot' => ['lot_no' => 'M-2', 'expires_on' => now()->addYears(11)->toDateString()], 'total_paisa' => 1000])], $this->source(), $this->today());
            $this->fail('An expiry more than ten years out is refused.');
        } catch (LotException $e) {
            $this->assertSame(LotException::EXPIRY_TOO_FAR, $e->reason);
        }
    }

    public function test_a_transfer_keeps_the_lot(): void
    {
        $item = $this->item();
        $lot = $this->in($item, '10');
        $market = $this->store();

        StockService::transfer($this->business, $item, $this->home(), $market, 4000, $this->source(), $this->today(), lotId: $lot->id);

        $this->assertEquals([$this->home()->id => 6000, $market->id => 4000], LotTracker::storeBalances($lot->id));
        $this->assertSame('10.000', (string) $lot->fresh()->qty_balance);
    }

    public function test_reversing_the_stock_in_makes_an_untouched_lot_void(): void
    {
        $item = $this->item();
        $source = $this->source();
        StockService::move($this->business, [$this->line($item, 'adjust_in', 5000, ['total_paisa' => 40000])], $source, $this->today());
        $lot = Lot::withoutGlobalScope('business')->where('source_ref_id', $source['id'])->firstOrFail();

        StockService::reverse($this->business, $source, $this->today(), 'ভুল করে লেখা হয়েছিল');

        $this->assertSame(Lot::VOID, $lot->fresh()->status);
        $this->assertSame('0.000', (string) $lot->fresh()->qty_balance);
    }

    public function test_lot_edit_checks_the_version_and_the_dates(): void
    {
        $item = $this->item();
        $lot = $this->in($item, '10');

        try {
            LotService::update($lot, ['expires_on' => $this->day(30)], 99);
            $this->fail('An old version must be refused.');
        } catch (LotException $e) {
            $this->assertSame(LotException::VERSION_CONFLICT, $e->reason);
        }

        try {
            LotService::update($lot, ['expires_on' => $this->day(-1)], 1);
            $this->fail('An expiry before the lot date must be refused.');
        } catch (LotException $e) {
            $this->assertSame(LotException::EXPIRY_BEFORE_LOT, $e->reason);
        }

        $changes = LotService::update($lot, ['expires_on' => $this->day(30), 'notes' => 'উত্তরের তাকে'], 1);

        $this->assertArrayHasKey('expires_on', $changes);
        $this->assertSame(2, $lot->fresh()->version);
        $this->assertSame($this->day(30), $lot->fresh()->expires_on->format('Y-m-d'));
    }

    public function test_lots_cannot_be_switched_off_while_a_lot_holds_stock(): void
    {
        $item = $this->item();
        $this->in($item, '2');

        try {
            LotService::setTracking($this->business, $item, false, false);
            $this->fail('Switching off must be refused (MSG-M09.03-07).');
        } catch (LotException $e) {
            $this->assertSame(LotException::TRACK_OFF_BLOCKED, $e->reason);
        }

        $this->out($item, '2');
        $this->assertNull(LotService::setTracking($this->business, $item, false, false));
        $this->assertFalse(LotTracker::tracks($item->fresh()));
    }

    public function test_low_stock_is_marked_once_and_cleared_again(): void
    {
        $item = $this->item('চিনি', lots: false, low: '5');
        Adjustments::create($this->business, 'adjust_in', [
            'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '10', 'unit_id' => $this->kg(),
            'rate' => '120', 'date' => $this->today(), 'reason' => 'পরীক্ষার মাল এলো',
        ], Posting::ONLINE, $this->owner['user']->id);

        $this->out($item, '6');   // 4 left, level 5
        $this->out($item, '1');   // still low: no second notice

        $this->assertNotNull(DB::table('item_costs')->where('item_id', $item->id)->value('low_since'));
        $this->assertSame(1, StockAlert::withoutGlobalScope('business')->where('item_id', $item->id)->where('kind', 'low_stock')->count());

        Adjustments::create($this->business, 'adjust_in', [
            'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '10', 'unit_id' => $this->kg(),
            'date' => $this->today(), 'reason' => 'আবার মাল এলো',
        ], Posting::ONLINE, $this->owner['user']->id);

        $this->assertNull(DB::table('item_costs')->where('item_id', $item->id)->value('low_since'));
    }

    public function test_expired_lot_stock_does_not_count_against_the_low_stock_level(): void
    {
        $item = $this->item('কীটনাশক', lots: true, expiry: true, low: '5');
        $this->expire($this->in($item, '8', date: $this->day(-30)), $this->day(-1));
        $this->expire($this->in($item, '3'), $this->day(100));

        $usable = \App\Modules\Lots\Support\LowStock::usable($item->fresh());

        $this->assertSame(3000, $usable['usable']);
        $this->assertSame(8000, $usable['expired']);
        $this->assertTrue(\App\Modules\Lots\Support\LowStock::isLow($item->fresh()));
    }

    public function test_the_daily_check_raises_each_expiry_alert_once(): void
    {
        $item = $this->item('ওষুধ', lots: true, expiry: true);
        $this->expire($this->in($item, '2'), $this->day(7));

        $first = StockAlerts::runFor($this->business->fresh());
        $second = StockAlerts::runFor($this->business->fresh());

        $this->assertSame(1, $first['expiring']);
        $this->assertSame(0, $second['expiring']);
        $this->assertSame(1, StockAlert::withoutGlobalScope('business')->where('kind', 'lot_expiring')->count());
    }

    public function test_lot_pages_and_the_picker(): void
    {
        $item = $this->item('ধানের বীজ', lots: true, expiry: true);
        $lot = $this->expire($this->in($item, '10'), $this->day(15));

        $this->get(route('panel.lots.index'))->assertOk()->assertSee($lot->lot_no);
        $this->get(route('panel.lots.index', ['expiry' => 'soon', 'days' => '৩০']))->assertOk()->assertSee($lot->lot_no);
        $this->get(route('panel.lots.index', ['expiry' => 'expired']))->assertOk()->assertDontSee($lot->lot_no);
        $this->get(route('panel.lots.show', $lot))->assertOk()->assertSee($item->name);
        $this->get(route('panel.lots.edit', $lot))->assertOk();
        $this->get(route('panel.lots.alerts'))->assertOk()->assertSee($lot->lot_no);
        $this->get(route('panel.lots.items'))->assertOk()->assertSee($item->name);
        $this->get(route('panel.lots.export'))->assertOk();

        $this->put(route('panel.lots.update', $lot), ['expires_on' => $this->day(20), 'made_on' => '', 'notes' => 'তাকের ওপরে', 'version' => '২'])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.lots.show', $lot));
        $this->assertSame('তাকের ওপরে', $lot->fresh()->notes);

        $this->getJson(route('panel.lots.pick', ['item' => $item->id, 'store' => $this->home()->id, 'qty' => '৪']))
            ->assertOk()->assertJsonPath('tracks', true)->assertJsonPath('suggest.0.id', $lot->id);

        $this->post(route('panel.lots.alerts_settings'), ['expiry_alert_days' => '৪৫'])->assertRedirect(route('panel.lots.alerts'));
        $this->assertSame(45, $this->business->fresh()->settings['expiry_alert_days']);
    }

    public function test_the_stock_change_form_takes_a_picked_lot(): void
    {
        $item = $this->item();
        $first = $this->in($item, '5');
        $second = $this->in($item, '5');

        $this->post(route('panel.stock.move_store'), [
            'kind' => 'adjust_out', 'item_id' => $item->id, 'store_id' => $this->home()->id, 'qty' => '২', 'unit_id' => $this->kg(),
            'entry_date' => $this->today(), 'reason' => 'ইঁদুরে খেয়েছে', 'lot_id' => $second->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('5.000', (string) $first->fresh()->qty_balance);
        $this->assertSame('3.000', (string) $second->fresh()->qty_balance);
    }
}
