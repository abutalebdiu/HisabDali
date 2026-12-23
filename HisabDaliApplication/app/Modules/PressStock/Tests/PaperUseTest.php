<?php

namespace App\Modules\PressStock\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\PressEstimates\Tests\EstimateHelp;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Models\PressPaper;
use App\Modules\PressRates\Tests\PressSetup;
use App\Modules\PressStock\Models\PressUse;
use App\Modules\PressStock\Support\JobCost;
use App\Modules\PressStock\Support\PackQty;
use App\Modules\PressStock\Support\PaperStock;
use App\Modules\PressStock\Support\PaperUse;
use App\Modules\PressStock\Support\PressGoods;
use App\Modules\PressStock\Support\PressStockException;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M46.04 Making the items, what a job used, taking it back, what open jobs need, prices after the last purchase. Added by hand (batch 29). */
class PaperUseTest extends TestCase
{
    use EstimateHelp;
    use PaperHelp;
    use PressSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress();
        $this->setUpPaper();
    }

    private function refused(string $reason, callable $do, string $class = PressStockException::class): void
    {
        try {
            $do();
        } catch (PressStockException|StockException $e) {
            $this->assertInstanceOf($class, $e);
            $reason === '' || $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_the_item_of_a_paper_is_kept_by_the_sheet_with_its_own_ream(): void
    {
        $this->assertSame(['sheet', 'ream', 500.0, 500.0], [$this->sheets->baseUnit->key, $this->sheets->packUnit->key, (float) $this->sheets->pack_factor, (float) $this->sheets->low_stock_qty]);
        $this->assertSame((string) $this->sheets->getKey(), (string) $this->offset->refresh()->item_id);
        // A second press makes no second one; another ream for another paper.
        $this->assertTrue(PressGoods::ofPaper($this->press, $this->offset, 480)->is($this->sheets));
        $card = PressGoods::ofPaper($this->press, $this->card, 480);
        $this->assertSame('২ রিম ৪০ শিট', PackQty::text($card->load(['baseUnit', 'packUnit']), 1000000));
        $this->assertSame('৪ রিম', PackQty::text($this->sheets->refresh(), 2000000));
        $this->refused('ream', fn () => PressGoods::ofPaper($this->press, $this->card, 0));
        // Ink of the same name in another unit is another thing.
        $this->assertTrue(PressGoods::add($this->press, ['kind' => 'ink', 'name' => 'কালো  কালি', 'unit' => 'kg'])->is($this->ink));
        $this->refused('name_other', fn () => PressGoods::add($this->press, ['kind' => 'ink', 'name' => 'কালো কালি', 'unit' => 'piece']));
        $this->assertSame(3, Item::query()->where('item_type', 'input')->count());
    }

    public function test_what_a_job_used_goes_out_of_the_stock_and_onto_the_job(): void
    {
        $job = $this->leafletJob();
        $form = $this->usage([$this->row($this->sheets, '1', '20', '15', 'রং মেলেনি'), $this->row($this->ink, '', '0.25'), $this->row($this->sheets)]);
        $use = PaperUse::write($job, $form, $this->pressUserId);
        $this->assertTrue(PaperUse::write($job, $form, $this->pressUserId)->is($use));

        $this->assertSame([1480000, 4750], [StockService::onHand((string) $this->sheets->getKey()), StockService::onHand((string) $this->ink->getKey())]);
        // 520 x ৳4 + ৳150.
        $this->assertSame([223000, 223000, ['cost' => 223000]], [$this->books('5966'), $this->books('5966', (string) $job->operation_id), PaperUse::figures($job)]);
        $this->assertSame([[520000, 15000, 208000, 'রং মেলেনি'], [250, 0, 15000, null]], $use->lines->map(fn ($l) => [$l->milli(), $l->milli('spoilt_base'), $l->cost_paisa, $l->spoilt_words])->all());
        $this->assertSame(['press_use', 'WU', '2026-12-23'], [$use->voucher->voucher_type, substr($use->voucher->number, 0, 2), $use->voucher->voucher_date->toDateString()]);

        PaperUse::undo($use, 'ভুল কাগজ লেখা', $this->pressUserId);
        $this->assertSame([2000000, 0, 'undone', Voucher::REVERSED], [StockService::onHand((string) $this->sheets->getKey()), $this->books('5966', (string) $job->operation_id), $use->refresh()->state, $use->voucher->status]);
        $this->refused('undone', fn () => PaperUse::undo($use, 'আবার', $this->pressUserId));
        $this->assertSame(1, PressUse::query()->count());
    }

    public function test_the_general_voucher_page_takes_the_entry_with_it(): void
    {
        $use = PaperUse::write($this->plainJob(), $this->usage([$this->row($this->sheets, '', '100')]), $this->pressUserId);
        Vouchers::reverse($use->voucher, 'ভুল ভাউচার', $this->pressUserId);
        $this->assertSame(['undone', 'ভুল ভাউচার'], [$use->refresh()->state, $use->undo_reason]);
        $this->assertSame([], PaperStock::used([(string) $use->job_id]));
    }

    public function test_what_is_refused(): void
    {
        $job = $this->plainJob();
        $write = fn (array $rows, array $more = []) => fn () => PaperUse::write($job, $this->usage($rows, $more), $this->pressUserId);
        $this->refused('no_rows', $write([$this->row($this->sheets, '0', '')]));
        $this->refused('whole', $write([$this->row($this->sheets, '', '10.5')]));
        $this->refused('spoilt_more', $write([$this->row($this->sheets, '', '10', '11')]));
        $this->refused('spoilt_alone', $write([$this->row($this->sheets, '', '', '5')]));
        $this->refused('same_item', $write([$this->row($this->sheets, '1'), $this->row($this->sheets, '1')]));
        $this->refused('day_ahead', $write([$this->row($this->sheets, '1')], ['day' => '2026-12-24']));
        $this->refused('item', $write([['item_id' => $this->key(), 'qty' => '1']]));
        $this->refused('store', $write([$this->row($this->sheets, '1')], ['store_id' => $this->key()]));
        // More than there is: the stock says no and nothing stays behind.
        $this->refused('', $write([$this->row($this->sheets, '5')]), StockException::class);
        $this->assertSame([0, 0, 2000000], [PressUse::query()->count(), $this->books('5966'), StockService::onHand((string) $this->sheets->getKey())]);
    }

    public function test_paper_of_the_customer_is_words_only(): void
    {
        $use = PaperUse::write($this->plainJob(), $this->usage([], ['own_words' => 'গ্রাহক ২ রিম অফসেট দিয়েছেন']), $this->pressUserId);
        $this->assertSame([null, 'গ্রাহক ২ রিম অফসেট দিয়েছেন', 0], [$use->voucher_id, $use->own_words, $use->lines->count()]);
        PaperUse::undo($use, 'ভুল লেখা', $this->pressUserId);
        $this->assertFalse($use->refresh()->isDone());
    }

    public function test_what_open_jobs_still_need(): void
    {
        $job = $this->leafletJob();
        $plan = PaperStock::plans($this->press, [$job])[(string) $job->getKey()];
        $sheets = $plan[0]['sheets'];
        $this->assertGreaterThan(100, $sheets);
        $need = fn () => PaperStock::needs($this->press->refresh())['items'][(string) $this->sheets->getKey()] ?? 0;
        $this->assertSame($sheets * 1000, $need());
        PaperUse::write($job, $this->usage([$this->row($this->sheets, '', '100')]), $this->pressUserId);
        $this->assertSame(($sheets - 100) * 1000, $need());
        // Used more than reckoned: nothing is needed, never less than nothing.
        PaperUse::write($job, $this->usage([$this->row($this->sheets, '', (string) $sheets)]), $this->pressUserId);
        $this->assertSame(0, $need());

        // Paper of the customer and a job that is off need nothing; a paper without an item is counted by itself.
        $own = $this->leafletJob(['parts' => ['main' => ['own_paper' => true] + $this->leaflet()['parts']['main']]]);
        $this->assertSame(0, $need());
        $this->assertTrue(PaperStock::beside($this->press, $own)[0]['own']);
        $card = $this->leafletJob(['parts' => ['main' => ['paper_id' => (string) $this->card->getKey()] + $this->leaflet()['parts']['main']]]);
        $this->assertArrayHasKey((string) $this->card->getKey(), PaperStock::needs($this->press)['papers']);
        Jobs::move($card, PressJob::CANCELLED, 'গ্রাহক চান না');
        $this->assertSame([], PaperStock::needs($this->press)['papers']);

        // Two such jobs of 2,000 sheets: short.
        $big = $this->leafletJob(['quantities' => [40000]]);
        $row = collect(PaperStock::rows($this->press))->firstWhere('kind', 'paper');
        $this->assertSame($row['need'] - $row['now'], $row['short']);
        $this->assertGreaterThan(0, $row['short']);
        $this->assertSame('planned', $big->state);
    }

    public function test_the_rate_of_a_paper_follows_the_last_purchase_only_when_asked(): void
    {
        $this->assertSame([], PressGoods::prices($this->press));
        $this->buy($this->sheets, '2', 'pack', 440000);
        $prices = PressGoods::prices($this->press);
        $this->assertSame([[200000, 220000, '2026-12-22']], array_map(fn (array $r) => [$r['old'], $r['new'], $r['day']], $prices));
        $this->assertSame(200000, $this->offset->refresh()->price_paisa);
        $this->refused('price_moved', fn () => PressGoods::takePrices($this->press, [(string) $this->offset->getKey() => 210000]));
        $this->refused('none_picked', fn () => PressGoods::takePrices($this->press, []));
        $this->assertSame(1, PressGoods::takePrices($this->press, [(string) $this->offset->getKey() => 220000]));
        $this->assertSame(220000, PressPaper::query()->findOrFail($this->offset->getKey())->price_paisa);
        $this->assertSame([], PressGoods::prices($this->press));

        // A ream of 480 is reckoned to the 500 the estimate divides by.
        $card = PressGoods::ofPaper($this->press, $this->card, 480);
        $this->card->forceFill(['price_per' => 'ream', 'price_paisa' => 100])->save();
        $this->buy($card, '1', 'pack', 960000);
        $this->assertSame([1000000], array_column(PressGoods::prices($this->press), 'new'));
    }

    public function test_the_cost_of_a_job_beside_its_estimate(): void
    {
        $job = $this->leafletJob();
        PaperUse::write($job, $this->usage([$this->row($this->sheets, '', '200')]), $this->pressUserId);
        $row = JobCost::of($this->press, [$job])[(string) $job->getKey()];
        $this->assertSame([$job->price_paisa, 80000, 0, 0, 80000, $job->price_paisa - 80000, 1000], [$row['price'], $row['paper'], $row['outside'], $row['other'], $row['cost'], $row['left'], $row['plan_qty']]);
        $option = $job->estimate->result['options'][0];
        $this->assertSame($option['cost'], $row['plan']['cost']);
        $this->assertSame($option['cost'], $row['plan']['paper'] + $row['plan']['finish'] + $row['plan']['rest']);

        // An expense that is written on the job is in it too, also when the job is over.
        Vouchers::create($this->press, 'expense', ['voucher_date' => '2026-12-23', 'operation_id' => (string) $job->operation_id], [
            ['line_kind' => 'account', 'account_id' => (string) Account::query()->where('account_type', 'expense')->where('is_category', true)->orderBy('code')->value('id'), 'amount_paisa' => 12000], ['line_kind' => 'payment', 'account_id' => $this->pressCash, 'amount_paisa' => 12000],
        ], $this->pressUserId);
        $this->assertSame(12000, JobCost::of($this->press, [$job])[(string) $job->getKey()]['other']);
    }
}
