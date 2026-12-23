<?php

namespace App\Modules\PressStock\Tests;

use App\Modules\PressEstimates\Tests\EstimateHelp;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Tests\PressSetup;
use App\Modules\PressStock\Models\PressUse;
use App\Modules\PressStock\Support\PaperUse;
use App\Modules\PressStock\Support\PressGoods;
use App\Modules\Stock\Support\StockService;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M46.04 The pages of paper and ink: forms with Bangla digits, rights, what things are worth, another business, English, paper and Excel. Added by hand (batch 29). */
class PressStockPagesTest extends TestCase
{
    use EstimateHelp;
    use PaperHelp;
    use PressSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress();
    }

    /** Text of a page without addresses and names of fields. */
    private function words(string $url): string
    {
        return (string) preg_replace('/(href|action|formaction|src|for|id|name|list|value)="[^"]*"/', '', (string) $this->get($url)->assertOk()->getContent());
    }

    public function test_a_press_without_anything_starts_here(): void
    {
        $this->get(route('panel.press_stock.index'))->assertOk()->assertSee(__('press_stock.none'))->assertSee(__('press_stock.papers.make'));
        $this->post(route('panel.press_stock.paper'), ['paper_id' => (string) $this->offset->getKey(), 'ream' => '৫০০', 'low' => '২'])->assertSessionHasNoErrors()->assertRedirect(route('panel.press_stock.index'));
        $item = $this->offset->refresh()->item;
        $this->assertSame([500.0, 1000.0], [(float) $item->pack_factor, (float) $item->low_stock_qty]);
        $this->post(route('panel.press_stock.paper'), ['paper_id' => (string) $this->card->getKey(), 'ream' => ''])->assertSessionHasErrors('ream');
        $this->get(route('panel.press_stock.goods.create', ['kind' => 'ink']))->assertOk()->assertSee('সায়ান কালি');
        $this->post(route('panel.press_stock.goods.store'), ['kind' => 'ink', 'name' => 'সায়ান কালি', 'unit' => 'kg', 'low' => '১.৫'])->assertSessionHasNoErrors();
        $this->post(route('panel.press_stock.goods.store'), ['kind' => 'ink', 'name' => ''])->assertSessionHasErrors(['name', 'unit']);
        $this->get(route('panel.press_stock.index'))->assertOk()->assertSee('সায়ান কালি')->assertSee(__('press_stock.low'));
        // The form of the product still takes an item that is kept by the sheet.
        $this->put(route('panel.items.update', $item), ['item_type' => 'input', 'name' => $item->name, 'category_id' => $item->category_id, 'base_unit_id' => $item->base_unit_id, 'pack_unit_id' => $item->pack_unit_id, 'pack_factor' => '480', 'track_stock' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(480.0, (float) $item->refresh()->pack_factor);
    }

    public function test_staff_write_what_a_job_used_with_the_sheets_of_the_estimate_as_a_start(): void
    {
        $this->setUpPaper();
        $job = $this->leafletJob();
        $sheets = (int) $job->estimate->result['options'][0]['sheets']['main']['full'];
        $this->asPressStaff();
        $this->get(route('panel.press_stock.uses.create'))->assertOk()->assertSee($job->name);
        $this->get(route('panel.press_stock.uses.create', ['job' => $job->getKey()]))->assertOk()->assertSee(__('press_stock.form.from_estimate'))->assertSee('value="'.Display::number($sheets).'"', false)->assertSee('৪ রিম');
        $form = ['form_key' => $this->key(), 'job_id' => (string) $job->getKey(), 'day' => '2026-12-23', 'rows' => [['item_id' => (string) $this->sheets->getKey(), 'packs' => '১', 'qty' => '২০', 'spoilt' => '৫', 'spoilt_words' => 'ভাঁজ পড়েছে'], ['item_id' => (string) $this->ink->getKey(), 'packs' => '', 'qty' => '০.২৫']]];
        $this->post(route('panel.press_stock.uses.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.press_jobs.show', $job).'#paper');
        $use = PressUse::query()->sole();
        $this->assertSame([1480000, 4750], [StockService::onHand((string) $this->sheets->getKey()), StockService::onHand((string) $this->ink->getKey())]);
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('১ রিম ২০ শিট')->assertDontSee(__('press_stock.cost.title'));

        // Too much, half a sheet, nothing at all.
        $bad = fn (array $row) => $this->post(route('panel.press_stock.uses.store'), ['form_key' => $this->key(), 'rows' => [$row + ['item_id' => (string) $this->sheets->getKey()]]] + $form);
        $bad(['packs' => '৯'])->assertSessionHas('error');
        $bad(['qty' => '১.৫'])->assertSessionHasErrors('rows.0.qty');
        $bad(['qty' => ''])->assertSessionHasErrors('rows');
        $this->assertSame(1, PressUse::query()->count());

        // Another expense of the job: the form takes it, also after it was handed over.
        foreach (['active', 'ready', 'delivered'] as $to) {
            Jobs::move($job, $to);
        }

        $this->get(route('panel.expenses.create', ['operation' => $job->operation_id]))->assertOk()->assertSee('value="'.$job->operation_id.'" selected', false);

        // Taking back and rates are not for them.
        $this->post(route('panel.press_stock.uses.undo', $use), ['reason' => 'ভুল লেখা হয়েছে'])->assertForbidden();
        $this->get(route('panel.press_stock.uses.show', $use))->assertOk()->assertDontSee(__('press_stock.uses.undo_button'));
        $this->get(route('panel.press_stock.prices'))->assertForbidden();
        $this->get(route('panel.press_costs.index'))->assertForbidden();

        $this->asPressOwner();
        $this->post(route('panel.press_stock.uses.undo', $use), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.press_stock.uses.undo', $use), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->get(route('panel.press_stock.uses.show', $use))->assertOk()->assertSee(__('press_stock.uses.again'));
        $this->get(route('panel.press_stock.uses.create', ['job' => $job->getKey(), 'like' => $use->getKey()]))->assertOk()->assertSee('ভাঁজ পড়েছে')->assertSee('value="২০"', false);
    }

    public function test_what_goods_are_worth_is_not_for_everybody(): void
    {
        $this->setUpPaper();
        $use = PaperUse::write($this->plainJob(), $this->usage([$this->row($this->sheets, '1')]), $this->pressUserId);
        $pages = [route('panel.press_stock.index'), route('panel.press_stock.uses.index'), route('panel.press_stock.uses.show', $use), route('panel.press_stock.report'), route('panel.press_stock.report', ['by' => 'item']), route('panel.press_jobs.show', $use->job_id)];
        $this->get($pages[2])->assertOk()->assertSee('৳২,০০০');
        DB::table('role_permissions')->where('permission', 'core.ledger.ledger.view')->delete();
        $this->asPressStaff();

        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee('৳২,০০০')->assertDontSee('৳৬,০০০');
        }

        // Not through the voucher either.
        $this->assertNotSame(200, $this->get(route('panel.vouchers.show', $use->voucher_id))->getStatusCode());
    }

    public function test_rates_are_taken_over_on_the_page(): void
    {
        $this->setUpPaper();
        $this->buy($this->sheets, '2', 'pack', 440000);
        $this->get(route('panel.press_stock.prices'))->assertOk()->assertSee('৳২,০০০.০০')->assertSee('৳২,২০০.০০');
        $id = (string) $this->offset->getKey();
        $this->post(route('panel.press_stock.prices.take'), ['new' => [$id => '220000']])->assertSessionHasErrors('papers');
        $this->post(route('panel.press_stock.prices.take'), ['papers' => [$id], 'new' => [$id => '1']])->assertSessionHasErrors('papers');
        $this->post(route('panel.press_stock.prices.take'), ['papers' => [$id], 'new' => [$id => '220000']])->assertSessionHasNoErrors();
        $this->assertSame(220000, $this->offset->refresh()->price_paisa);
        $this->get(route('panel.press_stock.prices'))->assertOk()->assertSee(__('press_stock.prices.none'));
    }

    public function test_another_business_and_a_viewer(): void
    {
        $this->setUpPaper();
        $use = PaperUse::write($job = $this->plainJob(), $this->usage([$this->row($this->sheets, '1')]), $this->pressUserId);
        $this->asPressStaff('viewer');
        $this->get(route('panel.press_stock.index'))->assertOk()->assertDontSee(__('press_stock.use_button'));
        $this->get(route('panel.press_stock.uses.create'))->assertForbidden();
        $this->post(route('panel.press_stock.uses.store'), [])->assertForbidden();
        $this->freshAccess();
        $this->signInOwner('printing');
        $this->get(route('panel.press_stock.uses.show', $use))->assertNotFound();
        $this->get(route('panel.press_stock.index'))->assertOk()->assertDontSee('অফসেট');
        $this->post(route('panel.press_stock.uses.store'), ['form_key' => $this->key(), 'job_id' => (string) $job->getKey(), 'day' => '2026-12-23', 'own_words' => 'নেই'])->assertNotFound();
        $this->post(route('panel.press_stock.paper'), ['paper_id' => (string) $this->card->getKey(), 'ream' => '500'])->assertNotFound();
    }

    public function test_every_page_in_both_languages_and_the_reports(): void
    {
        $this->setUpPaper();
        PressGoods::ofPaper($this->press, $this->card, 100);
        $job = $this->leafletJob();
        PaperUse::write($job, $this->usage([$this->row($this->sheets, '1', '', '25', 'রং মেলেনি'), $this->row($this->ink, '', '1')]), $this->pressUserId);
        $gone = PaperUse::write($this->plainJob(), $this->usage([$this->row($this->sheets, '1')], ['own_words' => 'গ্রাহকের কার্ড', 'day' => '2026-11-30']), $this->pressUserId);
        PaperUse::undo($gone, 'ভুল লেখা হয়েছে', $this->pressUserId);
        $this->buy($this->sheets, '2', 'pack', 440000);
        $pages = [route('panel.press_stock.index'), route('panel.press_stock.goods.create'), route('panel.press_stock.goods.create', ['kind' => 'other']), route('panel.press_stock.prices'), route('panel.press_stock.uses.index'), route('panel.press_stock.uses.index', ['job' => $job->getKey()]), route('panel.press_stock.uses.create'),
            route('panel.press_stock.uses.create', ['job' => $job->getKey()]), route('panel.press_stock.uses.create', ['job' => $gone->job_id, 'like' => $gone->getKey()]), route('panel.press_stock.uses.show', $gone), route('panel.press_stock.report'), route('panel.press_stock.report', ['by' => 'item']), route('panel.press_costs.index'), route('panel.press_jobs.show', $job), route('panel.vouchers.show', $gone->voucher_id)];

        foreach (['bn', 'en'] as $locale) {
            $this->pressOwner->forceFill(['locale' => $locale])->save();

            foreach ($pages as $url) {
                $this->withSession(['locale' => $locale, CurrentBusiness::SESSION_KEY => $this->press->getKey()]);
                $this->assertDoesNotMatchRegularExpression('/\b(press_stock|press_rates|press_outside|reports|ui)\.[a-z_]+/', $this->words($url), $locale.' '.$url);
            }
        }

        $this->pressOwner->forceFill(['locale' => 'bn'])->save();
        $this->withSession(['locale' => 'bn']);
        // 25 of 500 sheets; ৳2,000 and ৳600.
        $this->get(route('panel.press_stock.report'))->assertOk()->assertSee('৫%')->assertSee('৳২,৬০০');
        $this->get(route('panel.press_costs.index'))->assertOk()->assertSee('৳২,৬০০')->assertSee($job->name);
        $this->get(route('panel.press_stock.report', ['by' => 'item']))->assertOk()->assertSee('ডিসেম্বর ২০২৬');

        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            $this->get(route('panel.press_stock.report', ['export' => $format]))->assertOk();
            $this->get(route('panel.press_costs.index', ['export' => $format]))->assertOk();
        }
    }
}
