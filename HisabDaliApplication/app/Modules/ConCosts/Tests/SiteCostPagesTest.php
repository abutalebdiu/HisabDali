<?php

namespace App\Modules\ConCosts\Tests;

use App\Models\Asset;
use App\Models\Voucher;
use App\Modules\ConCosts\Models\ConCostRow;
use App\Modules\ConCosts\Support\Costs;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\ConProjects\Tests\ContractorSetup;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.02 The pages of a site's costs: the phone form with Bangla digits, rights, privacy of wages, other businesses, English, Excel. Added by hand (batch 28). */
class SiteCostPagesTest extends TestCase
{
    use ContractorSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpContractor();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'project_id' => (string) $this->school->getKey(), 'kind' => 'other', 'what' => 'ভ্যান ভাড়া', 'amount' => '১,২৫০.৫০', 'paid' => 'all', 'payment_account_id' => $this->conCash, 'day' => '2026-12-23'];
    }

    private function cost(int $paisa, ?ConProject $project = null): Voucher
    {
        return Costs::create($project ?? $this->school, ['kind' => 'other', 'what' => 'নাশতা', 'amount_paisa' => $paisa, 'day' => '2026-12-23', 'payment_account_id' => $this->conCash], $this->conUserId);
    }

    public function test_the_form_takes_bangla_digits_and_remembers_the_project(): void
    {
        $this->asSiteStaff();
        $this->get(route('panel.con_costs.create'))->assertOk()->assertSee(__('con_costs.form.save'));
        $this->post(route('panel.con_costs.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect(route('panel.con_costs.create', ['project' => $this->school->getKey()]));
        $this->assertSame(125050, Costs::figures($this->school)['other']);
        $this->get(route('panel.con_costs.create'))->assertOk()->assertSee('value="'.$this->school->getKey().'" selected', false)->assertSee('ভ্যান ভাড়া');

        // Time and rate make the sum.
        $this->post(route('panel.con_costs.store'), $this->form(['kind' => 'hire', 'what' => '', 'machine' => 'এক্সকাভেটর', 'qty' => '৭.৫', 'per' => 'hour', 'rate' => '২,০০০', 'amount' => '', 'paid' => 'none', 'party_name' => 'সুমন ট্রেডার্স']))->assertSessionHasNoErrors();
        $this->assertSame(1500000, Costs::figures($this->school)['hire']);
        $this->post(route('panel.con_costs.store'), $this->form(['paid' => 'part', 'paid_now' => '৫০০', 'party_name' => 'রহিম হার্ডওয়্যার']))->assertSessionHasNoErrors();
        $this->assertSame(50000, (int) Voucher::query()->orderByDesc('created_at')->orderByDesc('number')->first()->paid_paisa);

        $this->post(route('panel.con_costs.store'), $this->form(['amount' => '']))->assertSessionHasErrors('amount');
        $this->post(route('panel.con_costs.store'), $this->form(['what' => '']))->assertSessionHasErrors('what');
        $this->post(route('panel.con_costs.store'), $this->form(['paid' => 'part']))->assertSessionHasErrors('paid_now');
        $this->post(route('panel.con_costs.store'), $this->form(['paid' => 'none']))->assertSessionHasErrors('party_id');
        $this->post(route('panel.con_costs.store'), $this->form(['kind' => 'heading']))->assertSessionHasErrors('account_id');
        $this->post(route('panel.con_costs.store'), $this->form(['day' => '2026-12-24']))->assertSessionHasErrors('day');
    }

    public function test_an_own_machine_by_the_form_and_taking_back(): void
    {
        $asset = new Asset(['name' => 'আমাদের মিক্সার']);
        $asset->forceFill(['business_id' => $this->contractor->getKey(), 'asset_type' => 'machine', 'code' => 'MC-001', 'status' => 'active'])->save();
        $this->contractorModule('M33');
        $this->get(route('panel.con_costs.create'))->assertOk()->assertSee('আমাদের মিক্সার');
        $this->post(route('panel.con_costs.store'), $this->form(['kind' => 'hire', 'what' => '', 'amount' => '', 'asset_id' => (string) $asset->getKey(), 'qty' => '৬', 'per' => 'hour']))->assertSessionHasNoErrors();
        $row = ConCostRow::query()->firstOrFail();
        $this->assertSame([null, 0], [$row->voucher_id, Voucher::query()->count()]);
        $this->get(route('panel.con_costs.index', ['project' => $this->school->getKey(), 'by' => 'machine']))->assertOk()->assertSee('আমাদের মিক্সার')->assertSee(__('con_costs.per_n.hour', ['n' => '৬']));
        $cost = $this->cost(5000);
        $this->asSiteStaff();
        $this->post(route('panel.con_costs.machines.undo', $row), ['reason' => 'ভুল দিন লেখা'])->assertForbidden();
        $this->post(route('panel.con_costs.undo', $cost), ['reason' => 'ভুল দিন লেখা'])->assertForbidden();
        $this->get(route('panel.con_costs.show', $cost))->assertOk()->assertDontSee(__('con_costs.show.undo_button'));
        $this->asContractorManager();
        $this->post(route('panel.con_costs.machines.undo', $row), ['reason' => 'ভুল দিন লেখা'])->assertSessionHasNoErrors();
        $this->assertNotNull($row->refresh()->undone_at);
        $this->post(route('panel.con_costs.undo', $cost), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.con_costs.undo', $cost), ['reason' => 'ভুল দিন লেখা'])->assertSessionHasNoErrors();
        $this->assertSame(0, Costs::figures($this->school)['other']);
        $this->get(route('panel.con_costs.show', $cost))->assertOk()->assertSee(__('con_costs.show.undone'));
    }

    public function test_only_the_own_sites_and_the_own_business(): void
    {
        $theirs = $this->cost(7770000, $this->house);
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $this->asSiteStaff();
        $this->get(route('panel.con_costs.index'))->assertOk()->assertSee('স্কুল ভবন')->assertDontSee('আনিস ভাইয়ের বাড়ি')->assertDontSee('৭৭,৭০০');
        $this->get(route('panel.con_costs.index', ['project' => $this->house->getKey()]))->assertNotFound();
        $this->get(route('panel.con_costs.show', $theirs))->assertNotFound();
        $this->post(route('panel.con_costs.store'), $this->form(['project_id' => (string) $this->house->getKey()]))->assertNotFound();

        $this->freshAccess();
        $this->signInOwner('construction');
        $this->get(route('panel.con_costs.index'))->assertOk()->assertSee(__('con_costs.none'));
        $this->get(route('panel.con_costs.create'))->assertOk()->assertSee(__('con_costs.none'));
        $this->get(route('panel.con_costs.show', $theirs))->assertNotFound();
        $this->get(route('panel.con_costs.index', ['project' => $this->school->getKey()]))->assertNotFound();
    }

    public function test_whose_wages_they_were_needs_the_right_to_see_labour(): void
    {
        $wage = CategoryVouchers::record($this->contractor, 'expense', ['voucher_date' => '2026-12-20', 'party_id' => (string) $this->anis->getKey(), 'operation_id' => (string) $this->house->operation_id, 'notes' => 'গোপন নোট', 'lines' => [['account_id' => (string) SystemAccounts::ensure($this->contractor, '5140')->getKey(), 'amount_paisa' => 900000]], 'payments' => [['account_id' => $this->conCash, 'amount_paisa' => 900000]]], $this->conUserId);
        $url = fn (array $more = []) => route('panel.con_costs.index', $more + ['project' => $this->house->getKey()]);
        $this->asSiteStaff();
        $this->get($url())->assertOk()->assertSee('গোপন নোট');
        \DB::table('role_permissions')->where('permission', 'service.contractor.labour.view')->delete();
        $this->asSiteStaff();
        $this->get($url())->assertOk()->assertSee('৯,০০০')->assertDontSee('গোপন নোট')->assertDontSee($wage->number)->assertDontSee('<option value="'.$this->anis->getKey(), false);
        $this->get($url(['by' => 'party']))->assertOk()->assertSee(__('con_costs.no_party'));
        $this->get($url(['party' => $this->anis->getKey()]))->assertOk()->assertSee(__('con_costs.lines_none'));
        $this->get(route('panel.con_costs.show', $wage))->assertNotFound();
    }

    public function test_every_page_opens_in_both_languages_and_on_paper(): void
    {
        $cost = Costs::create($this->school, ['kind' => 'hire', 'machine' => 'রোলার', 'qty' => '2', 'per' => 'day', 'rate_paisa' => 500000, 'paid_paisa' => 0, 'party_id' => (string) $this->anis->getKey(), 'day' => '2026-12-23', 'note' => 'নোট', 'receipt_no' => '৫৫'], $this->conUserId);
        $project = ['project' => $this->school->getKey()];
        $pages = [route('panel.con_costs.index'), route('panel.con_costs.index', ['from' => '2026-12-01', 'to' => '2026-12-31']), route('panel.con_costs.create', $project + ['kind' => 'hire']), route('panel.con_costs.show', $cost), route('panel.con_projects.show', $this->school), route('panel.vouchers.show', $cost),
            ...array_map(fn ($by) => route('panel.con_costs.index', $project + ['by' => $by]), ['lines', 'month', 'party', 'heading', 'machine']), route('panel.con_costs.index', $project + ['kind' => 'hire', 'party' => $this->anis->getKey()])];

        foreach (['bn', 'en'] as $locale) {
            $this->conOwner->forceFill(['locale' => $locale])->save();

            foreach ($pages as $url) {
                $html = $this->withSession(['locale' => $locale])->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\b(con_materials|con_costs)\.[a-z_]+/', (string) preg_replace('/(href|action|src|for|id|name)="[^"]*"/', '', $html), $url);
                $this->assertStringNotContainsString('1711445566', $url === $pages[4] ? '' : $html, $url);
            }
        }

        $this->withSession(['locale' => 'bn']);

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.con_costs.index', ['export' => $format]))->assertOk();
            $this->get(route('panel.con_costs.index', $project + ['export' => $format]))->assertOk();
        }

        $this->conOwner->forceFill(['locale' => 'bn'])->save();
        $this->get(route('panel.con_costs.index', $project + ['by' => 'party', 'export' => 'pdf']))->assertOk()->assertSee('আনিসুর রহমান')->assertSee('৳১০,০০০');
        $this->get(route('panel.reports.index'))->assertOk()->assertSee('সাইটের খরচ')->assertSee('সাইটের মালামাল');
    }

    public function test_the_cost_of_a_site_is_an_ordinary_expense_too(): void
    {
        $cost = $this->cost(6100);
        $this->get(route('panel.expenses.index'))->assertOk()->assertSee($cost->number);
        $this->get(route('panel.expenses.create', ['operation_id' => (string) $this->school->operation_id]))->assertOk()->assertSee('স্কুল ভবন');
        $this->post(route('panel.vouchers.reverse', $cost), ['reason' => 'ভুলে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(0, Costs::figures($this->school)['other']);
        $this->asContractorStaff('viewer');
        $this->get(route('panel.con_costs.index'))->assertOk()->assertDontSee(__('con_costs.new'));
        $this->get(route('panel.con_costs.create'))->assertForbidden();
        $this->post(route('panel.con_costs.store'), $this->form())->assertForbidden();
    }
}
