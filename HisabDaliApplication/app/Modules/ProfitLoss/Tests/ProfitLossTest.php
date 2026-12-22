<?php

namespace App\Modules\ProfitLoss\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Operation;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\ProfitLoss\Support\ProfitPeriod;
use App\Modules\ProfitLoss\Support\ProfitService;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M13.06 profit and loss and M33.02 profit by asset, on the what-if lines of
 * BR-M13.06-04 (dates moved into the current fiscal year). Hand-written; not
 * run in the build sandbox. Needs the permission rows core.ledger.profit.view
 * and .export (SHARED CHANGES).
 */
class ProfitLossTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class]);
        $this->owner = $this->signInOwner('farm');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
    }

    private function asset(string $type, string $code, ?string $areaDec = null): Asset
    {
        $asset = new Asset;
        $asset->forceFill(['business_id' => $this->business->id, 'asset_type' => $type, 'code' => $code, 'name' => $code, 'area_dec' => $areaDec])->save();

        return $asset;
    }

    private function cycle(Asset $plot, string $code): Operation
    {
        $op = new Operation;
        $op->forceFill([
            'business_id' => $this->business->id, 'operation_type' => 'crop_cycle', 'code' => $code, 'title' => $code,
            'status' => 'active', 'starts_on' => $this->day(60), 'asset_id' => $plot->id,
        ])->save();

        return $op;
    }

    private function day(int $daysAgo): string
    {
        return now('Asia/Dhaka')->subDays($daysAgo)->toDateString();
    }

    private function postEntry(string $date, string $dr, string $cr, int $paisa, array $dims = []): void
    {
        Posting::post($this->business, $date, [$dr => ['debit' => $paisa], $cr => ['credit' => $paisa]],
            ['type' => 'test', 'id' => (string) Str::uuid()], dimensions: $dims);
    }

    /** Lines of BR-M13.06-04 in short: cycle A on PL-001 earns 30,000 and costs 15,240; cycle B on PL-002 costs 6,500 (300 on MC-001); MC-001 earns 1,500 alone. */
    private function storyline(): array
    {
        $pl1 = $this->asset('land', 'PL-001', '33.0000');
        $pl2 = $this->asset('land', 'PL-002', '40.0000');
        $mc = $this->asset('machine', 'MC-001');
        $a = $this->cycle($pl1, 'CC-A');
        $b = $this->cycle($pl2, 'CC-B');

        $this->postEntry($this->day(20), '1010', '4010', 3000000, ['operation_id' => $a->id, 'asset_id' => $pl1->id]);
        $this->postEntry($this->day(20), '5010', '1210', 1504800, ['operation_id' => $a->id, 'asset_id' => $pl1->id]);
        $this->postEntry($this->day(40), '5110', '1010', 3810000, ['operation_id' => $a->id, 'asset_id' => $pl1->id]);
        $this->postEntry($this->day(25), '1210', '5900', 3790800, ['operation_id' => $a->id, 'asset_id' => $pl1->id]);
        $this->postEntry($this->day(15), '5160', '1010', 320000, ['operation_id' => $b->id, 'asset_id' => $pl2->id]);
        $this->postEntry($this->day(14), '5140', '1010', 300000, ['operation_id' => $b->id, 'asset_id' => $pl2->id]);
        $this->postEntry($this->day(13), '5180', '1010', 30000, ['operation_id' => $b->id, 'asset_id' => $mc->id]);
        $this->postEntry($this->day(5), '1010', '4030', 150000, ['asset_id' => $mc->id]);

        return compact('pl1', 'pl2', 'mc', 'a', 'b');
    }

    public function test_business_totals_follow_the_formula(): void
    {
        $this->storyline();
        $t = ProfitService::totals($this->business->id, $this->day(90), $this->day(0));

        $this->assertSame(3150000, $t['income']);
        $this->assertSame(2174000, $t['expense']);
        $this->assertSame(976000, $t['profit']);
    }

    public function test_every_split_adds_up_to_the_totals(): void
    {
        $s = $this->storyline();
        $from = $this->day(90);
        $to = $this->day(0);

        foreach (['operation', 'plot', 'machine'] as $groupBy) {
            $rows = ProfitService::split($this->business->id, $from, $to, $groupBy);
            $this->assertSame(976000, array_sum(array_column($rows, 'profit')), $groupBy);
            $this->assertNull(end($rows)['key'], $groupBy.': the no-key row is last');
        }

        $byPlot = collect(ProfitService::split($this->business->id, $from, $to, 'plot'))->keyBy('key');
        $this->assertSame(1476000, $byPlot[$s['pl1']->id]['profit']);
        $this->assertSame(-650000, $byPlot[$s['pl2']->id]['profit']);

        $byMachine = collect(ProfitService::split($this->business->id, $from, $to, 'machine'))->keyBy('key');
        $this->assertSame(120000, $byMachine[$s['mc']->id]['profit']);
    }

    public function test_one_cycle_and_one_plot(): void
    {
        $s = $this->storyline();

        $cycle = ProfitService::totals($this->business->id, $this->day(90), $this->day(0), ['operation_id' => $s['a']->id]);
        $this->assertSame(['income' => 3000000, 'expense' => 1524000, 'profit' => 1476000], $cycle);

        $plot = ProfitService::totals($this->business->id, $this->day(90), $this->day(0), ['asset' => $s['pl2']]);
        $this->assertSame(-650000, $plot['profit']);

        $sections = ProfitService::sections($this->business->id, $this->day(90), $this->day(0), ['operation_id' => $s['a']->id]);
        $this->assertSame(-3790800, $sections['moved_to_stock']['total']);
        $this->assertSame(1504800, $sections['cogs']['total']);
    }

    public function test_loan_lines_are_never_a_crop_cycle(): void
    {
        $loanOp = new Operation;
        $loanOp->forceFill(['business_id' => $this->business->id, 'operation_type' => 'borrowing', 'code' => 'LN-1', 'title' => 'ঋণ', 'status' => 'active', 'starts_on' => $this->day(10)])->save();
        $this->postEntry($this->day(3), '5210', '1010', 50000, ['operation_id' => $loanOp->id]);

        $rows = ProfitService::split($this->business->id, $this->day(30), $this->day(0), 'operation');
        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]['key']);
    }

    public function test_presets(): void
    {
        $this->assertSame('2026-12-05', ProfitPeriod::resolve('this_week', today: '2026-12-09')['from']);
        $this->assertSame('2026-10-16', ProfitPeriod::resolve('this_season', today: '2026-12-09')['from']);
        $this->assertSame('2026-07-01', ProfitPeriod::resolve('this_fy', today: '2026-12-09')['from']);
        $this->assertSame('to_before_from', ProfitPeriod::resolve('custom', '2026-12-09', '2026-12-01', today: '2026-12-09')['error']);
        $this->assertSame('span_too_long', ProfitPeriod::resolve('custom', '2019-01-01', '2026-12-01', today: '2026-12-09')['error']);
        $this->assertSame('2026-07-01', ProfitPeriod::resolve('custom', '০১/০৭/২০২৬', '09/12/২০২৬', today: '2026-12-09')['from']);
    }

    public function test_pages(): void
    {
        $s = $this->storyline();

        $this->get(route('panel.profit_loss.index'))->assertOk();
        $this->get(route('panel.profit_loss.index', ['group_by' => 'operation', 'view' => 'simple']))->assertOk()->assertSee('CC-A');
        $this->get(route('panel.profit_loss.index', ['operation_id' => $s['a']->id]))->assertOk();
        $this->get(route('panel.profit_loss.index', ['period' => 'custom', 'from' => '2026-12-09', 'to' => '2026-12-01']))->assertOk();
        $this->get(route('panel.profit_loss.asset', $s['pl1']))->assertOk();
        $this->get(route('panel.profit_loss.combined'))->assertOk()->assertSee($this->business->name);
        $this->get(route('panel.profit_loss.export', ['group_by' => 'plot']))->assertOk();
    }
}
