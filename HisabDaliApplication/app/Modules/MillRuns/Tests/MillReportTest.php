<?php

namespace App\Modules\MillRuns\Tests;

use App\Modules\CoreReports\Support\StockReport;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Support\LotService;
use App\Modules\MillRuns\Support\MillFigures;
use App\Modules\MillRuns\Support\MillKinds;
use App\Modules\MillRuns\Support\Runs;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncGate;
use App\Support\Panel\PanelMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M61.01 "ধান থেকে চাল": the sums of the report are those of the stock and the books; the settings of a mill. Added by hand (batch 37). */
class MillReportTest extends TestCase
{
    use MillSetup;
    use RefreshDatabase;

    public function test_the_report_agrees_with_the_stock_and_the_books(): void
    {
        $this->buy('wet_paddy', 1000, 900, '2026-12-02', ['carriage_paisa' => 50000]);
        $paddy = $this->buy('paddy', 2000, 1200, '2026-12-03', ['off' => 500, 'off_how' => 'maund']);
        $gone = $this->buy('paddy', 500, 1200, '2026-12-03');
        PurchaseBook::reverse($gone->voucher, 'ওজন ভুল লেখা ছিল', (string) $this->user->id);
        // 100 kg given back.
        $line = $paddy->voucher->lines()->whereNotNull('item_id')->firstOrFail();
        PurchaseBook::purchaseReturn($this->business, $paddy->voucher, ['voucher_date' => '2026-12-04', 'reason' => 'ভেজা ধান ফেরত দিলাম', 'lines' => [$line->id => ['qty' => $line->qty_base === $line->qty ? '100' : '2.5']]], (string) $this->user->id);
        $this->dry(1000, 930, '2026-12-05');
        $this->mill(1500, 975, ['bran' => [110, 16], 'broken' => [45, 25], 'husk' => [300, 2]], '2026-12-06');
        $back = $this->mill(100, 60, [], '2026-12-07');
        Runs::undo($back, 'ভুল ওজন লেখা হয়েছিল', (string) $this->user->id);
        $this->mill(700, 450, ['bran' => [50, 16]], '2026-12-20');

        $r = MillFigures::report($this->business, '2026-12-01', '2026-12-31');
        $this->assertSame([2975000, 100000], [$r['bought']['kg'], $r['back']['kg']]);
        $this->assertSame(2250000 + 1975 * 3000, $r['bought']['price']);
        $this->assertSame(['in' => 1000000, 'out' => 930000], $r['dry']);
        $this->assertSame([2200000, 1930000], [$r['mill']['in'], $r['mill']['out']]);
        $this->assertSame([1425000, 160000, 45000, 300000, 0], array_map(fn (string $k) => $r['out'][$k]['kg'], ['rice', 'bran', 'broken', 'husk', 'other']));
        // What came out is worth what went in.
        $this->assertSame($r['mill']['cost'], array_sum(array_column($r['out'], 'value')));

        // Kilos: bought - back - lost in drying = what was milled and what is left.
        $left = array_combine(array_column($r['stock'], 'kind'), $r['stock']);
        $this->assertSame($r['bought']['kg'] - $r['back']['kg'] - ($r['dry']['in'] - $r['dry']['out']) - $r['mill']['in'], $left['paddy']['kg'] + $left['wet_paddy']['kg']);
        // Every line of the store is that of the common report and of the balances, and all of it stands in the books.
        $common = StockReport::items($this->business, '2026-12-31');

        foreach ($this->goods as $kind => $id) {
            $this->assertSame($this->held($kind), [$left[$kind]['kg'], $left[$kind]['value']], $kind);
            $this->assertSame([$common[$id]['qty'], $common[$id]['value']], [$left[$kind]['kg'], $left[$kind]['value']], $kind);
        }

        $this->assertSame(array_sum(array_column($r['stock'], 'value')), $this->net('1200'));
        $this->assertBooksHoldTheStock();
        // The common paper of movements knows both words, and adds up.
        $moves = StockReport::movement($this->business, '2026-12-01', '2026-12-31', ['store_id' => null, 'item_id' => null, 'item_type' => null]);
        $this->assertContains('process_out', array_column($moves['rows'], 'kind'));
        $this->assertContains('process_in', array_column($moves['rows'], 'kind'));
        $this->get(route('panel.reports.stock'))->assertOk();
        // A part of the time: only the first milling and what stood then.
        $part = MillFigures::report($this->business, '2026-12-01', '2026-12-10');
        $this->assertSame([1500000, 975000], [$part['mill']['in'], $part['out']['rice']['kg']]);
        $this->assertSame(['paddy' => 700000, 'rice' => 450000], MillFigures::milled($this->business, '2026-12-11', '2026-12-31'));

        $this->clean($this->get(route('panel.mill_runs.report')))->assertSee('৬৪.৮%')->assertSee('৫৫ মণ');
        $this->clean($this->get(route('panel.mill_runs.print', 'report')))->assertSee('১৪২৫');
        $this->get(route('panel.mill_runs.export', 'report'))->assertOk();
    }

    public function test_the_voucher_opens_on_the_general_page(): void
    {
        $this->buy('paddy', 400, 1000);
        $run = $this->mill(400, 250, ['bran' => [30, 10]]);
        $this->clean($this->get(route('panel.vouchers.show', $run->voucher_id)))->assertSee('ধান শুকানো ও ভাঙানো');
    }

    public function test_a_phone_is_handed_the_run_and_its_movements(): void
    {
        $this->buy('paddy', 400, 1000);
        $run = $this->mill(400, 250, ['bran' => [30, 10]]);
        $this->travel(5)->seconds();
        SyncEntities::flush();
        SyncGate::flush();
        $changes = $this->getJson(route('panel.api_sync_pull', ['format' => 'srs']))->assertOk()->json('changes');
        $ids = array_map(fn (array $c) => (string) ($c['record']['id'] ?? ''), $changes);
        $this->assertContains((string) $run->voucher_id, $ids);
        $this->assertGreaterThanOrEqual(3, collect($changes)->filter(fn (array $c) => in_array($c['record']['movement_type'] ?? '', ['process_out', 'process_in'], true))->count());
    }

    public function test_goods_kept_by_lot_are_milled_and_taken_back_too(): void
    {
        foreach (['paddy', 'rice'] as $kind) {
            LotService::setTracking($this->business, Item::query()->findOrFail($this->goods[$kind]), true, false, (string) $this->user->id);
        }

        $this->buy('paddy', 200, 1000, '2026-12-03');
        $this->buy('paddy', 300, 1100, '2026-12-04');
        $lots = fn (string $kind) => (float) DB::table('lots')->where('item_id', $this->goods[$kind])->where('status', '!=', 'void')->sum('qty_balance');
        $run = $this->mill(400, 250);
        $this->assertSame([100.0, 250.0], [$lots('paddy'), $lots('rice')]);
        Runs::undo($run, 'ভুল ওজন লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame([500.0, 0.0], [$lots('paddy'), $lots('rice')]);
        $this->assertBooksHoldTheStock();
    }

    public function test_settings_choose_what_is_shown(): void
    {
        $menu = fn () => json_encode(PanelMenu::groups($this->business->refresh()));
        $this->assertStringContainsString('paddy_buys', $menu());
        $this->clean($this->get(route('panel.mill_settings.edit')))->assertSee('৪০ কেজি');
        $this->put(route('panel.mill_settings.update'), ['does' => 'neither'])->assertSessionHasErrors('does');
        $this->put(route('panel.mill_settings.update'), ['does' => 'storage', 'off_per_maund' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['storage'], MillKinds::of($this->business->refresh()));
        $this->assertStringNotContainsString('paddy_buys', $menu());
        $this->clean($this->get(route('panel.mill_settings.edit')))->assertDontSee(route('panel.paddy_buys.index'));
        // What was written stays open.
        $this->clean($this->get(route('panel.mill_runs.index')));
        $this->put(route('panel.mill_settings.update'), ['does' => 'both', 'off_per_maund' => '2'])->assertSessionHasNoErrors();
        $this->assertSame([['mill', 'storage'], '2'], [MillKinds::of($this->business->refresh()), (string) data_get($this->business->settings, 'rice_mill.off_per_maund')]);
    }
}
