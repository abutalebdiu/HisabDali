<?php

namespace App\Modules\ConMaterials\Tests;

use App\Models\User;
use App\Modules\ConMaterials\Models\ConMaterialPaper;
use App\Modules\ConMaterials\Support\Materials;
use App\Modules\ConProjects\Database\Seeders\ContractorDemoSeeder;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\ConProjects\Tests\ContractorSetup;
use App\Modules\Stock\Support\StockService;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.04 The pages of materials: forms with Bangla digits, rights, other sites and businesses, English, paper and Excel. Added by hand (batch 28). */
class MaterialPagesTest extends TestCase
{
    use ContractorSetup;
    use RefreshDatabase;

    private ConMaterialPaper $sent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpContractor();
        $this->sent = Materials::send($this->school, ['store_id' => (string) $this->mainStore->getKey(), 'day' => '2026-12-22', 'used' => false, 'carried_by' => 'রফিক', 'rows' => [['item_id' => (string) $this->cement->getKey(), 'qty' => '40'], ['item_id' => (string) $this->rod->getKey(), 'qty' => '100']]], $this->conUserId);
    }

    /** @return array<string, mixed> */
    private function rows(array $qtys, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'day' => '2026-12-23', 'rows' => array_map(fn ($item, $q) => ['item_id' => (string) $item->getKey(), 'qty' => $q], [$this->cement, $this->rod], $qtys)];
    }

    public function test_the_site_manager_writes_todays_use_with_bangla_digits(): void
    {
        $this->asSiteStaff();
        $this->get(route('panel.con_materials.site', $this->school))->assertOk()->assertSee('সিমেন্ট')->assertSee(__('con_materials.sites.save_use'));
        $this->post(route('panel.con_materials.use', $this->school), $this->rows(['১২.৫', '']))->assertRedirect(route('panel.con_materials.site', $this->school))->assertSessionHasNoErrors();
        $this->assertSame(27500, StockService::onHand((string) $this->cement->getKey(), (string) $this->school->refresh()->store_id));
        $this->post(route('panel.con_materials.use', $this->school), $this->rows(['', '']))->assertSessionHasErrors('rows');
        $this->post(route('panel.con_materials.use', $this->school), $this->rows(['500', '']))->assertSessionHas('error');
        $this->post(route('panel.con_materials.use', $this->school), $this->rows(['1', ''], ['day' => '2026-12-24']))->assertSessionHasErrors('day');

        // Counting yes, writing off no; no taking back.
        $form = $this->rows(['20', '100']);
        $form['rows'][0]['part'] = 'loss';
        $this->get(route('panel.con_materials.count', $this->school))->assertOk()->assertSee(__('con_materials.counting.loss_who'))->assertDontSee('value="loss"', false);
        $this->post(route('panel.con_materials.count.save', $this->school), $form + ['loss_reason' => 'জানা নেই'])->assertForbidden();
        $form['rows'][0]['part'] = 'use';
        $this->post(route('panel.con_materials.count.save', $this->school), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.con_materials.papers.undo', $this->sent), ['reason' => 'ভুলে লেখা হয়েছে'])->assertForbidden();
        $this->get(route('panel.con_materials.papers.show', $this->sent))->assertOk()->assertDontSee(__('con_materials.papers.undo_button'));
    }

    public function test_sending_bringing_back_and_moving_by_the_form(): void
    {
        $this->asContractorManager();
        $this->get(route('panel.con_materials.create', ['kind' => 'send', 'project' => $this->house->getKey()]))->assertOk()->assertSee(__('con_materials.form.save_send'));
        $this->post(route('panel.con_materials.store'), $this->rows(['৩০', ''], ['kind' => 'send', 'project_id' => (string) $this->house->getKey(), 'store_id' => (string) $this->mainStore->getKey(), 'vehicle' => 'পিকআপ', 'used' => '0']))->assertSessionHasNoErrors();
        $paper = ConMaterialPaper::query()->orderByDesc('no')->first();
        $this->assertSame(['send', 'পিকআপ', 2], [$paper->kind, $paper->vehicle, $paper->no]);

        // Without a site it is asked for first.
        $this->get(route('panel.con_materials.create', ['kind' => 'back']))->assertOk()->assertSee(__('con_materials.form.pick_site'))->assertDontSee(__('con_materials.form.save_back'));
        $this->get(route('panel.con_materials.create', ['kind' => 'back', 'project' => $this->house->getKey()]))->assertOk()->assertSee(__('con_materials.form.save_back'));
        $this->post(route('panel.con_materials.store'), $this->rows(['5', ''], ['kind' => 'back', 'project_id' => (string) $this->house->getKey(), 'store_id' => (string) $this->mainStore->getKey()]))->assertSessionHasNoErrors();
        $this->get(route('panel.con_materials.create', ['kind' => 'move', 'project' => $this->house->getKey()]))->assertOk()->assertSee(__('con_materials.form.save_move'));
        $this->post(route('panel.con_materials.store'), $this->rows(['5', ''], ['kind' => 'move', 'project_id' => (string) $this->house->getKey(), 'to_project_id' => (string) $this->school->getKey()]))->assertSessionHasNoErrors();
        $this->post(route('panel.con_materials.store'), $this->rows(['5', ''], ['kind' => 'move', 'project_id' => (string) $this->house->getKey()]))->assertSessionHasErrors('to_project_id');
        $this->assertSame([20000, 45000], array_map(fn ($p) => StockService::onHand((string) $this->cement->getKey(), (string) $p->refresh()->store_id), [$this->house, $this->school]));

        $this->post(route('panel.con_materials.papers.undo', $paper), ['reason' => 'ভুলে লেখা হয়েছে'])->assertSessionHasErrors('reason');
        $this->post(route('panel.con_materials.papers.undo', $this->sent), ['reason' => ''])->assertSessionHasErrors('reason');
        $last = ConMaterialPaper::query()->orderByDesc('no')->first();
        $this->post(route('panel.con_materials.papers.undo', $last), ['reason' => 'ভুলে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->get(route('panel.con_materials.papers.show', $last))->assertOk()->assertSee(__('con_materials.papers.undone'))->assertDontSee(__('con_materials.papers.undo_button'));
    }

    public function test_a_member_sees_only_the_own_sites_when_set_and_nobody_sees_another_business(): void
    {
        Materials::send($this->house, ['store_id' => (string) $this->mainStore->getKey(), 'day' => '2026-12-22', 'used' => false, 'rows' => [['item_id' => (string) $this->cement->getKey(), 'qty' => '7']]], $this->conUserId);
        $other = ConMaterialPaper::query()->orderByDesc('no')->first();
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $this->asSiteStaff();
        $this->get(route('panel.con_materials.index'))->assertOk()->assertSee('স্কুল ভবন')->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.con_materials.items'))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.con_materials.papers.index'))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.con_materials.site', $this->house))->assertNotFound();
        $this->get(route('panel.con_materials.papers.show', $other))->assertNotFound();
        $this->post(route('panel.con_materials.use', $this->house), $this->rows(['1', '']))->assertNotFound();
        $this->post(route('panel.con_materials.store'), $this->rows(['5', ''], ['kind' => 'move', 'project_id' => (string) $this->school->getKey(), 'to_project_id' => (string) $this->house->getKey()]))->assertNotFound();

        $this->freshAccess();
        $this->signInOwner('construction');
        $this->get(route('panel.con_materials.site', $this->school))->assertNotFound();
        $this->get(route('panel.con_materials.papers.show', $this->sent))->assertNotFound();
        $this->get(route('panel.con_materials.index'))->assertOk()->assertSee(__('con_materials.sites.none'));
    }

    public function test_a_viewer_only_looks_and_the_module_can_be_off(): void
    {
        $this->asContractorStaff('viewer');
        $this->get(route('panel.con_materials.index'))->assertOk()->assertDontSee(__('con_materials.send'));
        $this->get(route('panel.con_materials.create'))->assertForbidden();
        $this->post(route('panel.con_materials.use', $this->school), $this->rows(['1', '']))->assertForbidden();
        $this->asContractorOwner();
        $this->contractorModule('M45', false);
        $this->assertNotSame(200, $this->get(route('panel.con_materials.index'))->getStatusCode());
    }

    public function test_what_goods_are_worth_is_for_who_may_read_the_books(): void
    {
        $pages = [route('panel.con_materials.index'), route('panel.con_materials.items'), route('panel.con_materials.site', $this->school), route('panel.con_materials.register', [$this->school, $this->cement]), route('panel.con_materials.papers.show', $this->sent)];
        $this->asSiteStaff();
        $this->get($pages[2])->assertOk()->assertSee('৳২০,০০০');
        \DB::table('role_permissions')->where('permission', 'core.ledger.ledger.view')->delete();
        $this->asSiteStaff();

        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertSee('সিমেন্ট')->assertDontSee('২০,০০০')->assertDontSee('২৯,০০০');
        }
    }

    public function test_every_page_opens_in_both_languages_and_the_slip_has_no_price(): void
    {
        $use = Materials::use($this->school, ['day' => '2026-12-23', 'rows' => [['item_id' => (string) $this->cement->getKey(), 'qty' => '3']]], $this->conUserId);
        $count = Materials::count($this->school, ['day' => '2026-12-23', 'loss_reason' => 'পাওয়া যায়নি', 'rows' => [['item_id' => (string) $this->cement->getKey(), 'qty' => '36', 'part' => 'loss'], ['item_id' => (string) $this->rod->getKey(), 'qty' => '100']]], $this->conUserId);
        $pages = [route('panel.con_materials.index'), route('panel.con_materials.items'), route('panel.con_materials.papers.index'), route('panel.con_materials.papers.index', ['kind' => 'use', 'project' => $this->school->getKey()]), route('panel.con_materials.create'), route('panel.con_materials.create', ['kind' => 'back']), route('panel.con_materials.create', ['kind' => 'move', 'project' => $this->school->getKey()]),
            route('panel.con_materials.site', $this->school), route('panel.con_materials.site', $this->house), route('panel.con_materials.count', $this->school), route('panel.con_materials.register', [$this->school, $this->cement]), route('panel.con_materials.register', [$this->house, $this->cement]),
            route('panel.con_materials.papers.show', $this->sent), route('panel.con_materials.papers.show', $use), route('panel.con_materials.papers.show', $count), route('panel.vouchers.show', $use->voucher_id), route('panel.stock.card', $this->cement), route('panel.stores.index'), route('panel.con_projects.show', $this->school)];

        foreach (['bn', 'en'] as $locale) {
            $this->conOwner->forceFill(['locale' => $locale])->save();

            foreach ($pages as $url) {
                $html = $this->withSession(['locale' => $locale])->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\b(con_materials|con_costs|stores)\.[a-z_]+/', (string) preg_replace('/(href|action|src|for|id|name)="[^"]*"/', '', $html), $url);
            }
        }

        $this->withSession(['locale' => 'bn']);
        $this->get(route('panel.vouchers.show', $use->voucher_id))->assertSee(route('panel.con_materials.papers.show', $use), false);
        $slip = $this->get(route('panel.con_materials.papers.print', $this->sent))->assertOk()->assertSee('রফিক')->assertSee('বালিয়াপুর')->assertSee('সিমেন্ট')->getContent();
        $this->assertStringNotContainsString('৳', $slip);
        $this->assertStringNotContainsString('+8801711445566', $slip);
        $this->get(route('panel.con_materials.papers.print', $use))->assertNotFound();
    }

    public function test_the_setting_is_kept_with_the_others_of_the_contractor(): void
    {
        $this->get(route('panel.con_projects.settings'))->assertOk()->assertSee(__('con_materials.settings.used_at_once'));
        $this->put(route('panel.con_projects.settings.save'), ['own_sites' => '0', 'progress_warn' => '10', 'materials_used_at_once' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(ProjectSettings::of($this->contractor->fresh())['materials_used_at_once']);
        $this->get(route('panel.con_materials.create'))->assertOk()->assertSee('name="used" value="1" class="mt-1 h-5 w-5 rounded text-emerald-600" checked', false);
    }

    public function test_bought_straight_for_the_site(): void
    {
        $this->asContractorManager();
        $this->get(route('panel.con_materials.site', $this->house))->assertOk()->assertSee(__('con_materials.sites.buy'));
        $go = $this->post(route('panel.con_materials.buy', $this->house))->assertRedirect()->headers->get('Location');
        $store = (string) $this->house->refresh()->store_id;
        $this->get($go)->assertOk()->assertSee('value="'.$store.'" selected', false);
        $this->post(route('panel.purchases.store'), ['voucher_date' => '2026-12-23', 'store_id' => $store, 'pay_mode' => 'full', 'payments' => [['account_id' => $this->conCash]], 'lines' => [['item_id' => (string) $this->cement->getKey(), 'qty' => '20', 'unit_id' => (string) $this->cement->base_unit_id, 'rate' => '510']]])->assertSessionHasNoErrors();
        $this->assertSame(20000, StockService::onHand((string) $this->cement->getKey(), $store));
        $figures = Materials::figures($this->house);
        $this->assertSame([1020000, 0], [$figures['sent'], $figures['used']]);
        $this->contractorModule('M11', false);
        $this->get(route('panel.con_materials.site', $this->house))->assertOk()->assertDontSee(__('con_materials.sites.buy'));
    }

    public function test_the_demo_can_run_twice(): void
    {
        CurrentBusiness::clear();
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(ContractorDemoSeeder::class);
        $business = ContractorDemoSeeder::business();
        $count = fn () => array_map(fn (string $t) => \DB::table($t)->where('business_id', $business->getKey())->count(), ['con_material_papers', 'con_material_lines', 'con_cost_rows']);
        $this->assertSame([5, 12, 2], $first = $count());
        $this->seed(ContractorDemoSeeder::class);
        $this->assertSame($first, $count());
    }

    public function test_goods_kept_by_the_kilo_and_counted_in_bags(): void
    {
        $bag = (string) \DB::table('units')->where('key', 'bag')->value('id');
        $gum = $this->contractorItem('টাইলস গাম', 'kg', '500', '20');
        $gum->forceFill(['pack_unit_id' => $bag, 'pack_factor' => '25'])->save();
        Materials::send($this->house, ['store_id' => (string) $this->mainStore->getKey(), 'day' => '2026-12-22', 'used' => false, 'rows' => [['item_id' => (string) $gum->getKey(), 'qty' => '10', 'unit_id' => $bag]]], $this->conUserId);
        $html = $this->get(route('panel.con_materials.site', $this->house))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="rows\[0\]\[unit_id\]"[^>]*><option value="'.$bag.'"\s+selected/', $html);
        $this->post(route('panel.con_materials.use', $this->house), $this->rows([], ['rows' => [['item_id' => (string) $gum->getKey(), 'qty' => '৩', 'unit_id' => $bag]]]))->assertSessionHasNoErrors();
        $this->assertSame(175000, StockService::onHand((string) $gum->getKey(), (string) $this->house->refresh()->store_id));
    }

    public function test_many_goods_are_picked_from_a_list(): void
    {
        config(['hisabdali.contractor.material_rows_max' => 1]);
        $this->get(route('panel.con_materials.create', ['project' => $this->school->getKey()]))->assertOk()->assertSee('name="rows[0][item_id]"', false)->assertSee(__('con_materials.form.more_rows'));
        $this->post(route('panel.con_materials.store'), $this->rows(['', ''], ['kind' => 'send', 'project_id' => (string) $this->school->getKey(), 'store_id' => (string) $this->mainStore->getKey(), 'used' => '0', 'rows' => [3 => ['item_id' => '', 'qty' => '২'], 4 => ['item_id' => (string) $this->rod->getKey(), 'qty' => '']]]))->assertSessionHasErrors('rows.3.item_id');
    }

    public function test_paper_and_excel(): void
    {
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.con_materials.site', ['project' => $this->school, 'export' => $format]))->assertOk();
            $this->get(route('panel.con_materials.items', ['export' => $format]))->assertOk();
        }

        $this->get(route('panel.con_materials.site', ['project' => $this->school, 'export' => 'pdf']))->assertSee('সিমেন্ট')->assertSee('৳২৯,০০০');
    }

    public function test_the_list_asks_the_database_no_more_for_more_sites(): void
    {
        $count = function (): int {
            \DB::enableQueryLog();
            \DB::flushQueryLog();
            $this->get(route('panel.con_materials.index'))->assertOk();
            $n = count(\DB::getQueryLog());
            \DB::disableQueryLog();

            return $n;
        };
        $count();
        $before = $count();

        foreach (range(1, 4) as $i) {
            $more = $this->contractorProject('সাইট '.$i, $this->anis);
            Materials::send($more, ['store_id' => (string) $this->mainStore->getKey(), 'day' => '2026-12-22', 'used' => false, 'rows' => [['item_id' => (string) $this->cement->getKey(), 'qty' => '2']]], $this->conUserId);
        }

        $this->assertLessThanOrEqual($before + 2, $count());
    }
}
