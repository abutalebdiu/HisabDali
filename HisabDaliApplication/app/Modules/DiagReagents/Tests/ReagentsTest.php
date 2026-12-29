<?php

namespace App\Modules\DiagReagents\Tests;

use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\DiagReady\Support\Ready;
use App\Modules\DiagReagents\Models\DiagReagent;
use App\Modules\DiagReagents\Models\ReagentUse;
use App\Modules\DiagReagents\Models\ReagentUseLine;
use App\Modules\DiagReagents\Models\TestSupply;
use App\Modules\DiagReagents\Support\Reagents;
use App\Modules\DiagReagents\Support\ReagentSettings;
use App\Modules\DiagReagents\Support\TestSupplies;
use App\Modules\DiagReagents\Support\Uses;
use App\Modules\DiagReferrers\Tests\CentreSetup;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\StockAlerts;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M77.04 Reagents and kits: made with their lot in one form, what a test takes, use when papers are ready (ask, by itself, off), never out of date by itself, by hand, back again, the sums and the walls. Added by hand (batch 45). */
class ReagentsTest extends TestCase
{
    use CentreSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->asOwner();
    }

    private function unit(string $key): string
    {
        return (string) Unit::query()->where('key', $key)->value('id');
    }

    /** 100 pieces at 10 taka, out of date on a day. */
    private function kit(string $name = 'নমুনা কিট', string $qty = '100', ?string $expires = '2027-06-30', array $about = []): DiagReagent
    {
        return Reagents::create($this->centre, ['item_type' => 'goods', 'track_stock' => true, 'name' => $name, 'category_id' => Reagents::categoryId(), 'base_unit_id' => $this->unit('piece'), 'buy_price' => '10'], $about + ['kind' => 'kit'],
            ['qty' => $qty, 'rate' => '10', 'unit_id' => $this->unit('piece'), 'date' => '2027-01-01', 'lot_no' => null, 'expires_on' => $expires], $this->by())->load('item');
    }

    private function takes(DiagTest $test, DiagReagent $kit, string $qty = '2'): void
    {
        TestSupplies::save($test, [['item_id' => (string) $kit->item_id, 'qty' => $qty, 'unit_id' => $this->unit('piece')]], $this->by());
    }

    /** A second lot of the same item. */
    private function more(DiagReagent $kit, string $qty, string $expires): Lot
    {
        OpeningStock::create($this->centre, [['item_id' => (string) $kit->item_id, 'store_id' => (string) Stores::ensureDefault($this->centre)->id, 'qty' => $qty, 'unit_id' => $this->unit('piece'), 'rate' => '10', 'new_lot' => ['expires_on' => $expires]]], '2027-01-02', userId: $this->by());

        return Lot::query()->where('item_id', $kit->item_id)->whereDate('expires_on', $expires)->sole();
    }

    private function held(DiagReagent $kit): float
    {
        return (float) DB::table('stock_balances')->where('item_id', $kit->item_id)->sum('qty_base');
    }

    public function test_a_reagent_is_made_with_its_item_and_lot_in_one_form(): void
    {
        $this->whole($this->get(route('panel.diag_reagents.index')))->assertSee('এখনো কিছু যোগ করা হয়নি');
        $this->whole($this->get(route('panel.diag_reagents.create')))->assertSee('মিলি');
        $form = ['name' => 'নমুনা রিএজেন্ট', 'kind' => 'reagent', 'keep_cool' => '1', 'tests_each' => '৫০', 'company_name' => 'নমুনা কোম্পানি', 'base_unit_id' => $this->unit('ml'), 'pack_unit_id' => $this->unit('box'), 'pack_factor' => '১০০', 'per' => 'pack', 'buy_price' => '৮০০', 'low_stock_qty' => '১',
            'opening_qty' => '৩', 'opening_date' => '2027-01-02', 'expires_on' => '২০২৭-০২-০১', 'lot_no' => 'R-7'];
        $this->post(route('panel.diag_reagents.store'), ['buy_price' => ''] + $form)->assertSessionHasErrors('buy_price');
        $this->post(route('panel.diag_reagents.store'), ['pack_factor' => ''] + $form)->assertSessionHasErrors('pack_factor');
        $this->post(route('panel.diag_reagents.store'), $form)->assertSessionHasNoErrors();

        $row = DiagReagent::query()->sole();
        $item = Item::query()->findOrFail($row->item_id);
        $this->assertSame(['reagent', true, 50, 'নমুনা কোম্পানি'], [$row->kind, $row->keep_cool, $row->tests_each, $row->company_name]);
        $this->assertSame([true, true, 300.0, 100.0], [(bool) $item->track_lots, (bool) $item->track_expiry, $this->held($row), (float) $item->low_stock_qty]);
        $lot = Lot::query()->where('item_id', $item->id)->sole();
        $this->assertSame(['R-7', '2027-02-01'], [$lot->lot_no, $lot->expires_on->toDateString()]);
        $this->assertSame(240000, $this->ledger('3030'));
        $this->post(route('panel.diag_reagents.store'), $form)->assertSessionHasErrors('name');

        // About 150 tests; soon out of date (30 days at the start).
        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            foreach (['index' => [], 'create' => [], 'adopt' => [], 'show' => [$item->id], 'edit' => [$item->id], 'uses' => [], 'uses.create' => [], 'tests' => [], 'report' => []] as $page => $with) {
                $this->whole($this->get(route('panel.diag_reagents.'.$page, $with)));
            }
        }
        $this->withSession(['locale' => 'bn']);
        $this->get(route('panel.diag_reagents.index'))->assertSee('মোটামুটি ১৫০ টা টেস্টের মতো')->assertSee('৩০ দিনের মধ্যে মেয়াদ শেষ হবে')->assertSee('R-7');
        $this->put(route('panel.diag_reagents.update', $item->id), ['kind' => 'kit', 'tests_each' => '২০'])->assertSessionHasNoErrors();
        $this->assertSame(['kit', false, 20], [$row->fresh()->kind, $row->fresh()->keep_cool, $row->fresh()->tests_each]);

        // Off the list, the item stays and can come back.
        $this->delete(route('panel.diag_reagents.destroy', $item->id))->assertSessionHasNoErrors();
        $this->assertSame([0, 300.0], [DiagReagent::query()->count(), $this->held($row)]);
        $this->post(route('panel.diag_reagents.adopt.store'), ['item_id' => $item->id, 'kind' => 'reagent'])->assertSessionHasNoErrors();
        $this->assertSame(1, DiagReagent::query()->count());
    }

    public function test_common_alerts_and_goods_that_come_in(): void
    {
        $kit = $this->kit(expires: '2027-01-20');
        $this->more($kit, '5', '2027-01-05');
        $found = StockAlerts::runFor($this->centre, '2027-01-12');
        $this->assertSame([1, 1], [$found['expiring'], $found['expired']]);
        $this->whole($this->get(route('panel.diag_reagents.index')))->assertSee('মেয়াদ শেষ হয়ে গেছে')->assertSee('ফেলে দেওয়া লিখুন');
        $this->get(route('panel.stock.move_create', ['kind' => 'damage', 'item' => $kit->item_id]))->assertOk();
        $this->get(route('panel.lots.alerts'))->assertOk();
        // The page of the purchase opens for a centre too: stock against money, no expense beside it.
        $this->get(route('panel.purchases.create', ['item' => $kit->item_id]))->assertOk()->assertSee($kit->item->name);
    }

    public function test_the_first_out_of_date_goes_first_and_never_what_is_over(): void
    {
        ReagentSettings::save($this->centre, 'auto');
        $kit = $this->kit(qty: '3', expires: '2027-06-30');
        $soon = $this->more($kit, '3', '2027-02-01');
        $over = $this->more($kit, '50', '2027-01-11');
        $test = $this->test('নমুনা রক্ত', 500);
        $this->takes($test, $kit);
        $this->assertSame(3, TestSupplies::left($this->centre)[(string) $test->id]['left']);

        $this->ready($this->bill([$test]));
        $this->assertSame([1.0, 50.0], [(float) $soon->fresh()->qty_balance, (float) $over->fresh()->qty_balance]);
        $this->assertSame(-2000, $this->ledger('5949'));
        $this->ready($this->bill([$test]));
        $this->ready($this->bill([$test]));
        $this->assertSame([0.0, 50.0], [(float) $soon->fresh()->qty_balance, (float) $over->fresh()->qty_balance]);

        // Only what is out of date is left: it stays on the list, the papers go on.
        $bill = $this->ready($this->bill([$test]));
        $use = ReagentUse::query()->where('bill_id', $bill->id)->sole();
        $this->assertSame(['short', 'lot', 50.0], [$use->state, $use->lines()->sole()->why, $this->held($kit)]);
        $this->whole($this->get(route('panel.diag_reagents.uses')))->assertSee('যা আছে তার মেয়াদ শেষ')->assertSee($bill->label());
        $this->refused('over', fn () => Uses::hand($this->centre, ['day' => '2027-01-12', 'why' => 'control', 'rows' => [['item_id' => (string) $kit->item_id, 'qty' => '1', 'unit_id' => $this->unit('piece')]], 'key' => (string) Str::uuid()], $this->by()));

        // New goods, then once more.
        $this->more($kit, '10', '2027-09-30');
        $this->post(route('panel.diag_reagents.uses.confirm', $use), [])->assertSessionHasNoErrors();
        $this->assertSame(['done', 58.0], [$use->fresh()->state, $this->held($kit)]);
    }

    public function test_asked_first_confirmed_skipped_and_many_at_once(): void
    {
        $kit = $this->kit();
        [$test, $free] = [$this->test('নমুনা রক্ত', 500), $this->test('নমুনা এক্স-রে', 700, 'xray')];
        $this->put(route('panel.diag_reagents.tests.save', $test), ['rows' => [['item_id' => $kit->item_id, 'qty' => '২', 'unit_id' => $this->unit('piece')], ['item_id' => '', 'qty' => '']]])->assertSessionHasNoErrors();
        $this->whole($this->get(route('panel.diag_reagents.tests')))->assertSee('আর ৫০ টা হবে');
        $this->whole($this->get(route('panel.diag_reagents.tests.edit', $test)));

        $one = $this->ready($this->bill([$test, $free]));
        $this->ready($this->bill([$free]));
        $use = ReagentUse::query()->sole();
        $this->assertSame(['ask', 100.0, 1], [$use->state, $this->held($kit), $use->lines()->count()]);
        $this->whole($this->get(route('panel.diag_reagents.uses')))->assertSee($one->label())->assertSee('নমুনা কিট');
        $line = $use->lines()->sole();
        $this->post(route('panel.diag_reagents.uses.confirm', $use), ['qty' => [$line->id => '৩']])->assertSessionHasNoErrors();
        $this->assertSame(['done', 97.0, 3000], [$use->fresh()->state, $this->held($kit), $line->fresh()->cost_paisa]);
        $this->post(route('panel.diag_reagents.uses.confirm', $use), [])->assertSessionHasErrors('form');
        $this->whole($this->get(route('panel.diag_reagents.uses.show', $use)))->assertSee('৳৩০.০০');

        // The books know neither the bill nor the test.
        $voucher = Voucher::query()->where('voucher_type', 'diag_reagent')->sole();
        $words = DB::table('ledger_entries')->where('voucher_id', $voucher->id)->value('description').$voucher->notes;
        $this->assertStringNotContainsString('বিল', $words);
        $this->assertStringNotContainsString('নমুনা রক্ত', $words);
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee('রিএজেন্ট ও কিটের ব্যবহার দেখুন');
        // From there it does not go alone.
        $this->post(route('panel.vouchers.reverse', $voucher), ['reason' => 'ভুল হয়েছিল']);
        $this->assertSame(97.0, $this->held($kit));

        // Two bills in one press.
        $this->ready($this->bill([$test]));
        $this->ready($this->bill([$test]));
        $this->post(route('panel.diag_reagents.uses.many'), ['uses' => ReagentUse::query()->where('state', 'ask')->pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertSame([93.0, 0], [$this->held($kit), ReagentUse::query()->where('state', 'ask')->count()]);

        // Not used; written wrongly; taken back waits again.
        $this->ready($this->bill([$test]));
        $last = ReagentUse::query()->where('state', 'ask')->sole();
        $this->post(route('panel.diag_reagents.uses.skip', $last));
        $this->assertSame(['skipped', 93.0], [$last->fresh()->state, $this->held($kit)]);
        $this->post(route('panel.diag_reagents.uses.undo', $use), ['reason' => 'ভুল পরিমাণ'])->assertSessionHasNoErrors();
        $this->assertSame(['ask', 96.0], [$use->fresh()->state, $this->held($kit)]);
    }

    public function test_papers_that_are_not_ready_after_all_bring_it_back(): void
    {
        ReagentSettings::save($this->centre, 'auto');
        [$kit, $tube] = [$this->kit(), $this->kit('নমুনা টিউব', about: ['kind' => 'tube'])];
        [$blood, $other] = [$this->test('নমুনা রক্ত', 500), $this->test('নমুনা প্রস্রাব', 200, 'urine_stool')];
        $this->takes($blood, $kit);
        $this->takes($other, $tube, '1');
        $bill = $this->ready($this->bill([$blood, $other]));
        $this->assertSame([98.0, 99.0, -3000], [$this->held($kit), $this->held($tube), $this->ledger('5949')]);

        $line = $bill->lines()->where('test_id', $blood->id)->sole();
        Ready::unmark($this->centre, $bill, [(string) $line->id], $this->by());
        $this->assertSame([100.0, 99.0, -1000], [$this->held($kit), $this->held($tube), $this->ledger('5949')]);
        $this->assertSame(['done', 1], [ReagentUse::query()->sole()->state, ReagentUseLine::query()->count()]);

        // Ready again, once more: taken once.
        $this->ready($bill->fresh());
        Uses::ready($bill->fresh());
        $this->assertSame([98.0, 99.0, -3000], [$this->held($kit), $this->held($tube), $this->ledger('5949')]);

        // All of it back: nothing is left on the account.
        Ready::unmark($this->centre, $bill->fresh(), $bill->lines()->pluck('id')->map(strval(...))->all(), $this->by());
        $this->assertSame([100.0, 100.0, 0, 0], [$this->held($kit), $this->held($tube), $this->ledger('5949'), ReagentUse::query()->count()]);

        ReagentSettings::save($this->centre->refresh(), 'off');
        $this->ready($bill->fresh());
        $this->assertSame(0, ReagentUse::query()->count());
    }

    public function test_by_hand_and_the_sums(): void
    {
        ReagentSettings::save($this->centre, 'auto');
        $kit = $this->kit();
        $test = $this->test('নমুনা রক্ত', 500);
        $this->takes($test, $kit);
        $this->ready($this->bill([$test]));
        $form = ['form_key' => (string) Str::uuid(), 'day' => '2027-01-12', 'why' => 'control', 'rows' => [['item_id' => $kit->item_id, 'qty' => '৫', 'unit_id' => $this->unit('piece')]]];
        $this->post(route('panel.diag_reagents.uses.store'), ['why' => 'রোগী'] + $form)->assertSessionHasErrors('why');
        $this->post(route('panel.diag_reagents.uses.store'), ['rows' => [['item_id' => $kit->item_id, 'qty' => '500', 'unit_id' => $this->unit('piece')]]] + $form)->assertSessionHasErrors('rows');
        $this->assertSame(1, ReagentUse::query()->count());
        $this->post(route('panel.diag_reagents.uses.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.diag_reagents.uses.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([93.0, -7000], [$this->held($kit), $this->ledger('5949')]);

        foreach (['item' => '৯৩', 'test' => '৳২০.০০', 'month' => '৳৭০.০০'] as $by => $see) {
            $this->whole($this->get(route('panel.diag_reagents.report', ['by' => $by])))->assertSee($see);
            $this->whole($this->withSession(['locale' => 'en'])->get(route('panel.diag_reagents.report', ['by' => $by])));
            $this->withSession(['locale' => 'bn']);
            $this->assertStringNotContainsString('বিল', $this->get(route('panel.diag_reagents.report', ['by' => $by, 'export' => 'csv']))->assertOk()->getContent());
        }

        // What it costs is not for the desk.
        $this->asCentreStaff();
        $this->get(route('panel.diag_reagents.report', ['by' => 'month']))->assertOk()->assertDontSee('৳৭০.০০');
        $hand = ReagentUse::query()->whereNull('bill_id')->sole();
        $this->get(route('panel.diag_reagents.uses.show', $hand))->assertOk()->assertDontSee('৳৫০.০০');
        $this->asOwner();
        $this->post(route('panel.diag_reagents.uses.undo', $hand), ['reason' => 'ভুল হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(['undone', 98.0, -2000], [$hand->fresh()->state, $this->held($kit), $this->ledger('5949')]);
    }

    public function test_walls_and_keys(): void
    {
        $kit = $this->kit();
        $test = $this->test('নমুনা রক্ত', 500);
        $this->takes($test, $kit);
        $bill = $this->ready($this->bill([$test]));
        $use = ReagentUse::query()->sole();

        // Without the key of bills neither the bill nor the test is told.
        $this->asCentreStaff('data_entry', ['health.diagnostic.bill.view', 'health.diagnostic.reagent.record']);
        foreach ([route('panel.diag_reagents.uses'), route('panel.diag_reagents.uses.show', $use)] as $url) {
            $this->get($url)->assertOk()->assertSee('একটা বিলের টেস্ট')->assertDontSee($bill->label())->assertDontSee('নমুনা রক্ত');
        }
        $this->post(route('panel.diag_reagents.uses.confirm', $use), [])->assertForbidden();
        $this->get(route('panel.diag_reagents.tests.edit', $test))->assertForbidden();
        $this->put(route('panel.diag_reagents.mode'), ['use' => 'auto'])->assertForbidden();

        ['business' => $other] = $this->signInOwner('diagnostic');
        foreach ([route('panel.diag_reagents.show', $kit->item_id), route('panel.diag_reagents.uses.show', $use), route('panel.diag_reagents.tests.edit', $test)] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post(route('panel.diag_reagents.uses.confirm', $use), [])->assertNotFound();
        $this->post(route('panel.diag_reagents.uses.many'), ['uses' => [$use->id]]);
        $this->assertSame('ask', $use->fresh()->state);
        $mine = Tests::save($other, null, ['name' => 'অন্য টেস্ট', 'kind' => 'blood', 'price_paisa' => 100, 'starts_on' => '2027-01-01'], (string) auth()->id());
        $this->put(route('panel.diag_reagents.tests.save', $mine), ['rows' => [['item_id' => $kit->item_id, 'qty' => '1', 'unit_id' => '']]])->assertSessionHasErrors('rows.0.item_id');
        $this->assertSame(1, TestSupply::query()->withoutGlobalScopes()->count());
    }
}
