<?php

namespace App\Modules\ConProjects\Tests;

use App\Models\Operation;
use App\Models\Unit;
use App\Modules\ConMaterials\Support\Materials;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\CoreReports\Support\StockReport;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.01, M45.04 Batch 29: with "own sites only" the shared pickers name no other site, and sand is kept by the cubic foot. Added by hand (batch 29). */
class OwnSitesTest extends TestCase
{
    use ContractorSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpContractor();
    }

    /** @param list<array<string, mixed>> $lines */
    private function buy(array $lines, string $store, array $more = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.purchases.store'), $more + ['voucher_date' => '2026-12-23', 'store_id' => $store, 'lines' => $lines, 'pay_mode' => 'full', 'payments' => [['account_id' => $this->conCash, 'amount' => (string) array_sum(array_map(fn ($l) => $l['qty'] * $l['rate'], $lines))]]]);
    }

    public function test_the_shared_pickers_name_no_other_site(): void
    {
        [$school, $house] = [(string) Projects::store($this->school)->getKey(), (string) Projects::store($this->house)->getKey()];
        $this->buy([['item_id' => $this->cement->id, 'qty' => 10, 'unit_id' => $this->cement->base_unit_id, 'rate' => 500]], $house)->assertSessionHasNoErrors();
        $bought = \App\Models\Voucher::query()->ofType('purchase')->sole();
        $ops = [(string) $this->school->operation_id, (string) $this->house->operation_id];

        // Without the setting everybody sees both.
        $this->asSiteStaff();
        $this->assertCount(3, Stores::options($this->contractor));
        $this->assertEqualsCanonicalizing($ops, array_keys(Operation::options(Operation::PROJECT)));
        $this->asContractorOwner();
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $this->assertCount(3, Stores::options($this->contractor));

        $this->asSiteStaff();
        $this->assertEqualsCanonicalizing([(string) $this->mainStore->getKey(), $school], array_keys(Stores::options($this->contractor)));
        $this->assertArrayHasKey($house, Stores::options($this->contractor, keep: [$house]));
        $this->assertSame([$ops[0]], array_keys(Operation::options(Operation::PROJECT)));
        $this->assertSame([$ops[0]], array_keys(Operation::options(null)));
        $this->assertArrayHasKey($ops[1], Operation::options(Operation::PROJECT, $ops[1]));
        $this->assertArrayNotHasKey($ops[1], CategoryVouchers::pickers('expense')['operations']);
        $this->get(route('panel.purchases.create'))->assertOk()->assertSee('স্কুল ভবন')->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.stock.index'))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.stock.index', ['store' => $house]))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.stock.card', $this->cement))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');

        // A manager without a site of his own: his correction of what is there keeps its store.
        $this->asContractorManager();
        $this->assertCount(1, Stores::options($this->contractor));
        $this->get(route('panel.purchases.correct', $bought))->assertOk()->assertSee('value="'.$house.'" selected', false);
        $this->get(route('panel.purchases.return_create', $bought))->assertOk()->assertSee('value="'.$house.'" selected', false);
    }

    /** Batch 30: the stock report, its print and its files too. */
    public function test_the_stock_report_names_no_other_site(): void
    {
        [$school, $house] = [(string) Projects::store($this->school)->getKey(), (string) Projects::store($this->house)->getKey()];
        foreach ([[$school, 10], [$house, 7]] as [$store, $qty]) {
            $this->buy([['item_id' => $this->cement->id, 'qty' => $qty, 'unit_id' => $this->cement->base_unit_id, 'rate' => 500]], $store)->assertSessionHasNoErrors();
        }
        $item = (string) $this->cement->getKey();
        $pages = [['group_by' => 'store'], ['filter' => ['store_id' => $house]], ['view' => 'movement'], ['view' => 'movement', 'filter' => ['item_id' => $item]], []];
        $report = fn (array $q) => $this->get(route('panel.reports.stock', $q));

        // Everybody else: both, as before.
        $report($pages[0])->assertOk()->assertSee('স্কুল ভবন')->assertSee('আনিস ভাইয়ের বাড়ি')->assertSee('১৭');
        $report($pages[1])->assertOk()->assertSee('আনিস ভাইয়ের বাড়ি');
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $report($pages[0])->assertOk()->assertSee('আনিস ভাইয়ের বাড়ি');

        \App\Models\Role::query()->where('business_id', $this->contractor->id)->where('key', 'data_entry')->firstOrFail()->permissions()->firstOrCreate(['permission' => \App\Modules\Reports\Support\ReportRegistry::find('core.report.stock')['permission']]);
        $this->asSiteStaff();
        foreach ($pages as $page) {
            $report($page)->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি')->assertDontSee('১৭ ')->assertDontSee($house, false);
        }
        $report($pages[0])->assertSee('স্কুল ভবন')->assertSee('১০');
        $this->get(route('panel.stores.show', $house))->assertNotFound();
        $this->get(route('panel.stores.show', $school))->assertOk();

        // The sums: the seven bags of the other site are left out, at the same average.
        $f = StockReport::filters(request());
        $all = StockReport::items($this->contractor, '2026-12-23');
        $mine = StockReport::inStores($all, StockReport::ownStores($this->contractor));
        $total = fn (array $items) => StockReport::balanceRows($this->contractor, $items, $f)['total'];
        $this->assertArrayNotHasKey($house, $mine[$item]['stores']);
        $this->assertSame([$all[$item]['qty'] - 7000, $total($all) - 7 * 50000], [$mine[$item]['qty'], $total($mine)]);
    }

    public function test_a_forged_form_cannot_name_another_site(): void
    {
        [$school, $house] = [(string) Projects::store($this->school)->getKey(), (string) Projects::store($this->house)->getKey()];
        $line = fn (array $more = []) => $more + ['item_id' => $this->cement->id, 'qty' => 10, 'unit_id' => $this->cement->base_unit_id, 'rate' => 500];
        $this->buy([$line()], $house)->assertSessionHasNoErrors();
        $old = \App\Models\Voucher::query()->ofType('purchase')->sole();
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $costs = CategoryVouchers::pickers('expense')['categories'];
        $expense = fn (\App\Modules\ConProjects\Models\ConProject $site) => $this->post(route('panel.expenses.store'), ['voucher_date' => '2026-12-23', 'operation_id' => (string) $site->operation_id, 'lines' => [['account_id' => (string) array_key_first($costs), 'amount' => '100']], 'paid_in_full' => '1', 'full_account_id' => $this->conCash]);

        // Everybody else as before.
        $expense($this->house)->assertSessionHasNoErrors();

        $this->asSiteStaff();
        $this->buy([$line()], $house)->assertSessionHasErrors('store_id');
        $this->buy([$line(['store_id' => $house])], $school)->assertSessionHasErrors('lines.0.store_id');
        $this->buy([$line(['operation_id' => (string) $this->house->operation_id])], $school)->assertSessionHasErrors('lines.0.operation_id');
        $this->buy([$line(['operation_id' => (string) $this->school->operation_id])], $school)->assertSessionHasNoErrors();
        $expense($this->house)->assertSessionHasErrors('operation_id');
        $expense($this->school)->assertSessionHasNoErrors();
        $this->get(route('panel.expenses.create', ['operation' => $this->house->operation_id]))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');

        $this->asContractorManager();
        $main = (string) $this->mainStore->getKey();
        $move = ['kind' => 'transfer', 'entry_date' => '2026-12-23', 'item_id' => (string) $this->cement->id, 'qty' => '1', 'unit_id' => (string) $this->cement->base_unit_id];
        $this->post(route('panel.stock.move_store'), ['store_id' => $house, 'to_store_id' => $main] + $move)->assertSessionHasErrors('store_id');
        $this->post(route('panel.stock.move_store'), ['store_id' => $main, 'to_store_id' => $house] + $move)->assertSessionHasErrors('to_store_id');
        $this->post(route('panel.stock.opening_store'), ['entry_date' => '2026-12-23', 'lines' => [['item_id' => (string) $this->cement->id, 'store_id' => $house, 'qty' => '1', 'unit_id' => (string) $this->cement->base_unit_id, 'rate' => '500']]])->assertSessionHasErrors('lines.0.store_id');
        // What a purchase stands on already may stay.
        $this->post(route('panel.purchases.return_store', $old), ['voucher_date' => '2026-12-23', 'reason' => 'ভেজা ছিল, ফেরত', 'lines' => [(string) $old->lines()->where('line_kind', 'item')->value('id') => ['qty' => '1', 'store_id' => $house]]])->assertSessionDoesntHaveErrors(array_map(fn ($id) => 'lines.'.$id.'.store_id', $old->lines()->pluck('id')->all()));
    }

    public function test_sand_is_bought_sent_and_used_by_the_cubic_foot(): void
    {
        $cft = (string) Unit::query()->where('key', 'cft')->value('id');
        $form = ['item_type' => 'goods', 'name' => 'সিলেট বালু', 'category_id' => $this->cement->category_id, 'base_unit_id' => $cft, 'buy_price' => '৫৫', 'track_stock' => '1'];
        $this->get(route('panel.items.create'))->assertOk()->assertSee('value="'.$cft.'"', false);
        $this->post(route('panel.items.store'), $form + ['pack_unit_id' => $cft, 'pack_factor' => '2'])->assertSessionHasErrors('pack_unit_id');
        $this->post(route('panel.items.store'), ['base_unit_id' => (string) Unit::query()->where('key', 'bag')->value('id')] + $form)->assertSessionHasErrors('base_unit_id');
        $this->post(route('panel.items.store'), $form)->assertSessionHasNoErrors();
        $sand = Item::query()->where('name', 'সিলেট বালু')->sole();
        // Its own unit alone: nothing is worked out into kilos, bags or maunds.
        $this->assertSame([$cft], array_keys(ItemUnits::options($sand, $this->contractor)));
        $this->get(route('panel.items.edit', $sand))->assertOk()->assertSee('value="'.$cft.'" selected', false);
        $this->get(route('panel.items.show', $sand))->assertOk()->assertSee('ঘনফুট');

        $main = (string) $this->mainStore->getKey();
        $this->buy([['item_id' => $sand->id, 'qty' => 250, 'unit_id' => $cft, 'rate' => 55]], $main)->assertSessionHasNoErrors();
        $this->assertSame(250000, StockService::onHand((string) $sand->id, $main));
        Materials::send($this->school, ['store_id' => $main, 'day' => '2026-12-23', 'form_key' => (string) Str::uuid(), 'used' => false, 'rows' => [['item_id' => (string) $sand->id, 'qty' => '100.5', 'unit_id' => $cft]]], $this->conUserId);
        $this->post(route('panel.con_materials.use', $this->school), ['form_key' => (string) Str::uuid(), 'day' => '2026-12-23', 'rows' => [['item_id' => (string) $sand->id, 'qty' => '৪০.৫']]])->assertSessionHasNoErrors();
        $this->assertSame([149500, 60000], [StockService::onHand((string) $sand->id, $main), StockService::onHand((string) $sand->id, (string) $this->school->refresh()->store_id)]);
        // 40.5 cubic feet at 55 taka.
        $this->assertSame(222750, $this->contractorBalance('5992', $this->school));
        $this->get(route('panel.con_materials.site', $this->school))->assertOk()->assertSee('ঘনফুট');
    }
}
