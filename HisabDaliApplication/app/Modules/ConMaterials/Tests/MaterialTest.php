<?php

namespace App\Modules\ConMaterials\Tests;

use App\Models\Voucher;
use App\Modules\ConMaterials\Models\ConMaterialPaper;
use App\Modules\ConMaterials\Support\MaterialException;
use App\Modules\ConMaterials\Support\Materials;
use App\Modules\ConMaterials\Support\SiteStock;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\ConProjects\Tests\ContractorSetup;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.04 Goods to the site, back, on to another site, used, counted, crossed out: stock and books. Added by hand (batch 28). */
class MaterialTest extends TestCase
{
    use ContractorSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpContractor();
    }

    /** @param array<string, mixed> $more */
    private function goods(array $rows, array $more = []): array
    {
        return $more + ['store_id' => (string) $this->mainStore->getKey(), 'day' => '2026-12-23', 'form_key' => (string) Str::uuid(), 'used' => false, 'rows' => array_map(fn (array $r) => ['item_id' => (string) $r[0]->getKey(), 'qty' => $r[1], 'part' => $r[2] ?? null, 'unit_id' => $r[3] ?? null], $rows)];
    }

    private function send(array $rows, array $more = [], ?ConProject $project = null): ConMaterialPaper
    {
        return Materials::send($project ?? $this->school, $this->goods($rows, $more), $this->conUserId);
    }

    private function held(Item $item, ?ConProject $project = null): int
    {
        return StockService::onHand((string) $item->getKey(), $project === null ? (string) $this->mainStore->getKey() : (string) $project->refresh()->store_id);
    }

    private function refused(string $reason, callable $do): MaterialException
    {
        try {
            $do();
        } catch (MaterialException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('con_materials.', $e->userMessage());
            $this->assertStringNotContainsString(':', str_replace(': ', '', $e->userMessage()), $e->userMessage());

            return $e;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_goods_go_to_the_site_are_used_and_come_back(): void
    {
        $paper = $this->send([[$this->cement, '80'], [$this->rod, '400']], ['carried_by' => 'রফিক', 'vehicle' => 'ট্রাক']);
        $this->assertSame([1, 'send', 'done'], [$paper->no, $paper->kind, $paper->state]);
        $this->assertSame([120000, 80000], [$this->held($this->cement), $this->held($this->cement, $this->school)]);
        // Nothing in the books yet: it is only somewhere else.
        $this->assertSame(0, $this->contractorBalance('5992'));
        $this->assertSame(['sent' => 7600000, 'used' => 0, 'on_site' => 7600000, 'lost' => 0], Materials::figures($this->school));

        $use = Materials::use($this->school, $this->goods([[$this->cement, '30'], [$this->rod, '100']]), $this->conUserId);
        $this->assertSame(2400000, $this->contractorBalance('5992', $this->school));
        $this->assertSame([1500000, 900000], $use->lines->pluck('cost_paisa')->all());
        $this->assertStringStartsWith('WM-', $use->voucher->number);

        $back = Materials::back($this->school, $this->goods([[$this->cement, '10']]), $this->conUserId);
        $this->assertSame(130000, $this->held($this->cement));
        $this->assertSame(['sent' => 7100000, 'used' => 2400000, 'on_site' => 4700000, 'lost' => 0], Materials::figures($this->school));
        $rows = SiteStock::of($this->contractor, [$this->school])[(string) $this->school->getKey()];
        $cement = collect($rows)->first(fn ($r) => $r['item']->is($this->cement));
        $this->assertSame([80000, 10000, 30000, 0, 40000, 2000000], [$cement['came'], $cement['back'], $cement['used'], $cement['missing'], $cement['now'], $cement['value']]);

        // Crossed out: the use first, then what came back is there again.
        Materials::reverse($back, 'ভুলে লেখা হয়েছে', $this->conUserId);
        Materials::reverse($use, 'ভুলে লেখা হয়েছে', $this->conUserId);
        $this->assertSame([0, 80000], [$this->contractorBalance('5992', $this->school), $this->held($this->cement, $this->school)]);
        $this->assertSame('reversed', $use->voucher()->first()->status);
        Materials::reverse($paper, 'ভুলে লেখা হয়েছে', $this->conUserId);
        $this->assertSame([200000, 1000000], [$this->held($this->cement), $this->held($this->rod)]);
        $this->assertSame([], SiteStock::of($this->contractor, [$this->school])[(string) $this->school->getKey()]);
        $this->refused('undone', fn () => Materials::reverse($paper, 'আবার বাতিল', $this->conUserId));
    }

    public function test_the_same_form_twice_does_it_once(): void
    {
        $form = $this->goods([[$this->cement, '10']]);
        $first = Materials::send($this->school, $form, $this->conUserId);
        $this->assertTrue($first->is(Materials::send($this->school, $form, $this->conUserId)));
        $use = $this->goods([[$this->cement, '4']]);
        $this->assertTrue(Materials::use($this->school, $use, $this->conUserId)->is(Materials::use($this->school, $use, $this->conUserId)));
        $this->assertSame(6000, $this->held($this->cement, $this->school));
        $this->assertSame([1, 2], ConMaterialPaper::query()->orderBy('no')->pluck('no')->all());
    }

    public function test_used_at_once_by_the_setting_or_the_box(): void
    {
        $paper = $this->send([[$this->cement, '20']], ['used' => true]);
        $use = $paper->usedAtOnce;
        $this->assertSame(['use', 0, 1000000], [$use->kind, $this->held($this->cement, $this->school), $this->contractorBalance('5992', $this->school)]);
        // The paper takes its use with it.
        Materials::reverse($paper, 'ভুল সাইটে গেছে', $this->conUserId);
        $this->assertSame(['undone', 0, 200000], [$use->refresh()->state, $this->contractorBalance('5992', $this->school), $this->held($this->cement)]);

        ProjectSettings::save($this->contractor, ['materials_used_at_once' => true]);
        $form = $this->goods([[$this->cement, '5']]);
        unset($form['used']);
        Materials::send($this->school, $form, $this->conUserId);
        $this->assertSame(250000, $this->contractorBalance('5992', $this->school));
    }

    public function test_from_site_to_site_and_what_went_on_cannot_be_taken_back(): void
    {
        $sent = $this->send([[$this->cement, '50']]);
        $moved = Materials::move($this->school, $this->house, $this->goods([[$this->cement, '20']]), $this->conUserId);
        $this->assertSame([30000, 20000], [$this->held($this->cement, $this->school), $this->held($this->cement, $this->house)]);
        $this->assertTrue($moved->toProject->is($this->house));
        $e = $this->refused('gone_on', fn () => Materials::reverse($sent, 'ভুলে লেখা হয়েছে', $this->conUserId));
        $this->assertStringContainsString('স্কুল ভবন', $e->userMessage());
        // Also where the stock may go below nothing.
        $this->contractor->forceFill(['settings' => ['allow_negative_stock' => true, 'stock' => ['allow_negative' => true]] + (array) $this->contractor->settings])->save();
        $this->refused('gone_on', fn () => Materials::reverse($sent->refresh(), 'ভুলে লেখা হয়েছে', $this->conUserId));
        Materials::reverse($moved, 'ভুলে লেখা হয়েছে', $this->conUserId);
        Materials::reverse($sent, 'ভুলে লেখা হয়েছে', $this->conUserId);
        $this->assertSame(200000, $this->held($this->cement));
        $this->refused('same_site', fn () => Materials::move($this->school, $this->school, $this->goods([[$this->cement, '1']]), $this->conUserId));
    }

    public function test_more_than_there_is_is_refused_and_nothing_is_half_written(): void
    {
        $this->send([[$this->cement, '10'], [$this->rod, '50']]);

        try {
            Materials::use($this->school, $this->goods([[$this->rod, '20'], [$this->cement, '11']]), $this->conUserId);
            $this->fail('More was used than there is.');
        } catch (StockException $e) {
            $this->assertSame(StockException::INSUFFICIENT_STOCK, $e->reason);
        }

        $this->assertSame([50000, 0, 1], [$this->held($this->rod, $this->school), $this->contractorBalance('5992'), ConMaterialPaper::query()->count()]);
        $this->refused('no_rows', fn () => Materials::use($this->school, $this->goods([]), $this->conUserId));
        $this->refused('day_ahead', fn () => Materials::use($this->school, $this->goods([[$this->rod, '1']], ['day' => '2026-12-24']), $this->conUserId));
        $this->refused('store', fn () => $this->send([[$this->rod, '1']], ['store_id' => (string) $this->school->refresh()->store_id]));
    }

    public function test_a_unit_other_than_the_own_one(): void
    {
        $ton = (string) DB::table('units')->where('key', 'ton')->value('id');
        $this->send([[$this->rod, '0.5', null, $ton]]);
        $this->assertSame(500000, $this->held($this->rod, $this->school));
        $piece = (string) DB::table('units')->where('key', 'piece')->value('id');
        $this->refused('unit', fn () => $this->send([[$this->rod, '2', null, $piece]]));
    }

    public function test_counting_makes_use_or_loss_of_what_is_missing(): void
    {
        // Before the day of the count (batch 29: a count of an earlier day than the goods is refused, see the next test).
        $sent = $this->send([[$this->cement, '40'], [$this->rod, '100']], ['day' => '2026-12-21']);
        $this->refused('loss_reason', fn () => Materials::count($this->school, $this->goods([[$this->cement, '37', 'loss']]), $this->conUserId));
        $this->refused('more_than_books', fn () => Materials::count($this->school, $this->goods([[$this->cement, '41']]), $this->conUserId));
        $this->refused('same_item', fn () => Materials::count($this->school, $this->goods([[$this->cement, '40'], [$this->cement, '39']]), $this->conUserId));

        $count = Materials::count($this->school, $this->goods([[$this->cement, '37', 'loss'], [$this->rod, '60', 'use']], ['loss_reason' => 'রাতে পাওয়া যায়নি', 'day' => '2026-12-22']), $this->conUserId);
        $this->assertSame([150000, 360000], [$this->contractorBalance('5230', $this->school), $this->contractorBalance('5992', $this->school)]);
        $this->assertSame(['loss', 'use'], $count->lines->pluck('part')->all());
        $this->assertSame(['sent' => 2900000, 'used' => 360000, 'on_site' => 2390000, 'lost' => 150000], Materials::figures($this->school));
        $row = collect(SiteStock::of($this->contractor, [$this->school])[(string) $this->school->getKey()])->first(fn ($r) => $r['item']->is($this->cement));
        $this->assertSame([0, 3000, 37000], [$row['used'], $row['missing'], $row['now']]);

        // What was used before the count is in it; what stood before it stays.
        $this->refused('before_count', fn () => Materials::use($this->school, $this->goods([[$this->cement, '1']], ['day' => '2026-12-21']), $this->conUserId));
        $this->refused('counted_since', fn () => Materials::reverse($sent, 'ভুলে লেখা হয়েছে', $this->conUserId));
        Materials::reverse($count, 'আবার গুনতে হবে', $this->conUserId);
        $this->assertSame([0, 0, 40000], [$this->contractorBalance('5230', $this->school), $this->contractorBalance('5992', $this->school), $this->held($this->cement, $this->school)]);

        // Everything agrees: a paper, but no voucher.
        $same = Materials::count($this->school, $this->goods([[$this->cement, '40']]), $this->conUserId);
        $this->assertNull($same->voucher_id);
        $this->assertSame('same', $same->lines[0]->part);
        // Nothing is left.
        Materials::count($this->school, $this->goods([[$this->cement, '0', 'use']]), $this->conUserId);
        $this->assertSame(0, $this->held($this->cement, $this->school));
    }

    /** Batch 29: goods that came after the day of the count were taken for used. */
    public function test_a_count_of_an_earlier_day_is_refused_when_goods_moved_since(): void
    {
        $this->send([[$this->cement, '40']], ['day' => '2026-12-20']);
        $late = $this->send([[$this->cement, '60']]);
        $this->refused('moved_since', fn () => Materials::count($this->school, $this->goods([[$this->cement, '40']], ['day' => '2026-12-22']), $this->conUserId));
        $this->assertSame([100000, 0], [$this->held($this->cement, $this->school), $this->contractorBalance('5992')]);
        // Taken back, nothing moved since after all.
        Materials::reverse($late, 'ভুলে লেখা হয়েছে', $this->conUserId);
        Materials::count($this->school, $this->goods([[$this->cement, '30']], ['day' => '2026-12-22']), $this->conUserId);
        $this->assertSame(500000, $this->contractorBalance('5992', $this->school));
    }

    public function test_a_voucher_reversed_on_the_general_page_takes_its_paper_along(): void
    {
        $this->send([[$this->cement, '40']]);
        $use = Materials::use($this->school, $this->goods([[$this->cement, '15']]), $this->conUserId);
        $this->post(route('panel.vouchers.reverse', $use->voucher), ['reason' => 'ভুল পরিমাণ লেখা'])->assertSessionHasNoErrors();
        $this->assertSame(['undone', 40000, 0], [$use->refresh()->state, $this->held($this->cement, $this->school), $this->contractorBalance('5992')]);

        $use = Materials::use($this->school, $this->goods([[$this->cement, '15']]), $this->conUserId);
        Materials::count($this->school, $this->goods([[$this->cement, '25']]), $this->conUserId);

        try {
            Vouchers::reverse($use->voucher, 'ভুল পরিমাণ লেখা', $this->conUserId);
            $this->fail('A use before a count was reversed.');
        } catch (VoucherException $e) {
            $this->assertSame('counted_since', $e->codeKey);
        }

        $this->assertSame('done', $use->refresh()->state);
    }

    public function test_a_project_that_is_over_gives_its_goods_back_but_takes_none(): void
    {
        $this->send([[$this->cement, '10']], [], $this->house);
        Projects::move($this->house, ConProject::CANCELLED, ['reason' => 'কাজ হবে না', 'sure' => true], $this->conUserId);
        $this->refused('over', fn () => $this->send([[$this->cement, '1']], [], $this->house));
        $this->refused('over', fn () => Materials::use($this->house, $this->goods([[$this->cement, '1']]), $this->conUserId));
        $back = Materials::back($this->house, $this->goods([[$this->cement, '10']]), $this->conUserId);
        $this->assertSame(200000, $this->held($this->cement));
        $this->refused('over', fn () => Materials::reverse($back, 'ভুলে লেখা হয়েছে', $this->conUserId));
    }

    public function test_a_closed_month_takes_no_slip(): void
    {
        $this->contractor->forceFill(['lock_date' => '2026-12-15'])->save();

        try {
            $this->send([[$this->cement, '10']], ['day' => '2026-12-10']);
            $this->fail('A slip went into a closed period.');
        } catch (PostingException) {
            $this->assertSame([200000, 0], [$this->held($this->cement), ConMaterialPaper::query()->count()]);
        }

        $this->send([[$this->cement, '10']], ['day' => '2026-12-16']);
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'transfer_in', 'occurred_on' => '2026-12-16']);
    }

    public function test_a_site_is_offered_for_buying_and_never_for_selling(): void
    {
        $store = Projects::store($this->school);
        $this->assertSame('site', $store->kind);
        $this->assertArrayHasKey((string) $store->getKey(), Stores::options($this->contractor));
        $this->assertArrayNotHasKey((string) $store->getKey(), Stores::options($this->contractor, withField: false));
        $this->get(route('panel.stores.edit', $store))->assertRedirect(route('panel.stores.show', $store));
        $this->post(route('panel.stores.archive', $store))->assertSessionHas('error', __('stores.site_locked'));
        $this->get(route('panel.stores.show', $store))->assertOk()->assertSee(__('stores.site_locked'))->assertSee(__('stores.options.kind.site'));
        $this->assertSame(0, Voucher::query()->count());
    }
}
