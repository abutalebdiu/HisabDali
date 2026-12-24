<?php

namespace App\Modules\MosqueCosts\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Tests\FundSetup;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MosqueCosts\Models\MosqueProject;
use App\Modules\MosqueCosts\Support\Projects;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M48.04 The costs of a mosque, its building and repair. Added by hand (batch 30). */
class MosqueCostTest extends TestCase
{
    use FundSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFunds();
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        preg_match_all('/\b(funds|mosque_costs|operations|vouchers)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags(preg_replace('/<(script|style).*?<\/\1>/s', '', $page->getContent())), $keys);
        $this->assertSame([], $keys[0]);

        return $page;
    }

    /** @param array<string, mixed> $more */
    private function write(string $kind, string $amount, array $more = []): TestResponse
    {
        return $this->from(route('panel.mosque_costs.create', ['kind' => $kind]))->post(route('panel.mosque_costs.store'), $more + ['kind' => $kind, 'amount' => $amount, 'day' => '2026-12-23', 'account_id' => $this->account('1010'), 'fund_id' => '', 'words' => 'নভেম্বরের বিল', 'form_key' => (string) Str::uuid()]);
    }

    /** @param array<string, mixed> $more */
    private function project(array $more = []): MosqueProject
    {
        return Projects::save($this->mosque, null, $more + ['name' => 'দোতলার ছাদ', 'budget_paisa' => 50000000, 'starts_on' => '2026-12-01', 'ends_on' => '2027-03-31', 'started' => true, 'form_key' => (string) Str::uuid()], $this->mosqueUserId);
    }

    public function test_a_cost_is_written_with_a_big_button_once_and_taken_back(): void
    {
        $this->complete($this->get(route('panel.mosque_costs.index')))->assertSee('এই মাসে এখনো কোনো খরচ লেখা হয়নি')->assertSee('kind=electricity', false);
        $this->complete($this->get(route('panel.mosque_costs.create', ['kind' => 'electricity'])))->assertDontSee('name="fund_id"', false);
        $key = (string) Str::uuid();
        $this->write('electricity', '২,৪৫০', ['form_key' => $key])->assertSessionHasNoErrors();
        $this->write('electricity', '২,৪৫০', ['form_key' => $key])->assertSessionHasNoErrors();
        $voucher = Voucher::query()->sole();
        $this->assertSame(['expense', 245000, 'বিদ্যুৎ', $this->account('5110')], [$voucher->voucher_type, (int) $voucher->total_paisa, $voucher->lines->first()->description, (string) $voucher->lines->first()->account_id]);
        $this->complete($this->get(route('panel.mosque_costs.index')))->assertSee('৳২,৪৫০.০০')->assertSee('নভেম্বরের বিল');

        $this->post(route('panel.mosque_costs.undo', $voucher), ['why' => 'x'])->assertSessionHasErrors('why');
        $this->post(route('panel.mosque_costs.undo', $voucher), ['why' => 'দুবার লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertTrue($voucher->refresh()->isReversed());
        // A cost of the ordinary form is taken back on its own page.
        $this->post(route('panel.mosque_costs.undo', $this->paid(100)), ['why' => 'দুবার লেখা হয়েছিল'])->assertNotFound();
    }

    public function test_every_button_opens_and_writes_on_its_heading(): void
    {
        $codes = ['electricity' => '5110', 'water' => '5110', 'repair' => '5160', 'cleaning' => '5290', 'gathering' => '5984', 'help' => '5978', 'building' => '5979'];

        foreach ($codes as $kind => $code) {
            $this->complete($this->get(route('panel.mosque_costs.create', ['kind' => $kind])));
            $this->write($kind, '১০')->assertSessionHasNoErrors();
            $this->assertSame($code, Voucher::query()->orderByDesc('created_at')->orderByDesc('number')->first()->lines->firstWhere('line_kind', 'account')->account->code, $kind);
        }

        $this->complete($this->get(route('panel.mosque_costs.create', ['kind' => 'other'])))->assertSee('name="heading_id"', false);
        $this->write('other', '10')->assertSessionHasErrors('heading_id');
        $this->write('other', '10', ['heading_id' => $this->account('1010')])->assertSessionHasErrors('heading_id');
        $this->write('other', '10', ['heading_id' => $this->account('5120')])->assertSessionHasNoErrors();
    }

    public function test_help_out_of_zakat_names_nobody_and_other_costs_of_zakat_are_asked(): void
    {
        $zakat = $this->fund();
        $this->came(5000, $zakat);
        $this->complete($this->get(route('panel.mosque_costs.create', ['kind' => 'help'])))->assertSee('নাম লিখবেন না')->assertSee('selected>যাকাত', false)->assertDontSee('name="party_id"', false);
        $with = ['fund_id' => (string) $zakat->getKey()];
        $this->write('help', '3000', ['people' => '৩', 'words' => 'চিকিৎসার জন্য'] + $with)->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->assertSame('৩ জনকে, চিকিৎসার জন্য', $voucher->notes);
        $this->assertSame([2000, 0], [$this->has($zakat), $this->has()]);
        $this->write('repair', '100', $with)->assertSessionHasErrors('fund_sure');
        $this->write('help', '2001', $with)->assertSessionHasErrors('fund_id');
        $this->write('repair', '100', $with + ['fund_sure' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1900, $this->has($zakat));
        $this->assertStringNotContainsString('চিকিৎসার', json_encode(AuditLog::query()->get()->toArray(), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_month_stands_beside_the_one_before_by_heading_and_fund(): void
    {
        $building = $this->fund(Fund::BUILDING);
        $this->came(9000, $building, day: '2026-11-01');
        $this->paid(1100, day: '2026-11-10');
        $this->paid(1300, day: '2026-12-10');
        $this->paid(700, $building, '5160', '2026-12-12');
        $page = $this->complete($this->get(route('panel.mosque_costs.index')));
        $this->assertSame([200000, 110000], [$page->viewData('sums')['now'], $page->viewData('sums')['before']]);
        $this->assertSame([['name' => 'সাধারণ ফান্ড', 'now' => 130000, 'before' => 110000], ['name' => 'নির্মাণ', 'now' => 70000, 'before' => 0]], $page->viewData('sums')['funds']);
        $this->complete($this->get(route('panel.mosque_costs.index', ['month' => '২০২৬-১১'])))->assertSee('৳১,১০০.০০')->assertDontSee('৳১,৩০০.০০');
        $this->get(route('panel.mosque_costs.index', ['month' => 'abc']))->assertOk();
    }

    public function test_a_building_project_from_plan_to_end(): void
    {
        $building = $this->fund(Fund::BUILDING);
        $this->complete($this->get(route('panel.mosque_costs.projects.index')));
        $this->complete($this->get(route('panel.mosque_costs.projects.create')));
        $this->post(route('panel.mosque_costs.projects.store'), ['name' => 'মিনার', 'budget' => '৫০,০০০', 'fund_id' => (string) $building->getKey(), 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-10', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('ends_on');
        $this->post(route('panel.mosque_costs.projects.store'), ['name' => 'মিনার', 'budget' => '৫০,০০০', 'fund_id' => (string) $building->getKey(), 'starts_on' => '2026-12-20', 'ends_on' => '', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $project = MosqueProject::query()->sole();
        $this->assertSame(['planned', 5000000], [$project->state(), $project->budget_paisa]);
        $this->assertStringStartsWith('MJ', $project->number());
        $url = route('panel.mosque_costs.projects.show', $project);
        $this->post(route('panel.mosque_costs.projects.move', $project), ['to' => 'completed'])->assertSessionHasErrors('step');
        $this->post(route('panel.mosque_costs.projects.move', $project), ['to' => 'active', 'on' => '2026-12-21'])->assertSessionHasNoErrors();

        // Money given for it, and spent on it, out of its fund.
        CategoryVouchers::record($this->mosque, 'income', ['voucher_date' => '2026-12-21', 'operation_id' => (string) $project->getKey(), 'lines' => [['account_id' => $this->account('4020'), 'amount_paisa' => 6000000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 6000000]], 'fund_id' => (string) $building->getKey()], $this->mosqueUserId);
        $this->complete($this->get(route('panel.mosque_costs.create', ['kind' => 'building', 'project' => $project->getKey()])))->assertSee('selected>নির্মাণ', false)->assertSee('selected>মিনার', false);
        $this->write('building', '৫৫০০০', ['project_id' => (string) $project->getKey(), 'fund_id' => (string) $building->getKey()])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertSame(['spent' => 5500000, 'given' => 6000000], Projects::figures($project));
        $this->complete($this->get($url))->assertSee('৳৫৫,০০০.০০')->assertSee('বাজেটের চেয়ে বেশি গেছে')->assertSee('৳৫,০০০.০০')->assertSee('মসজিদ নির্মাণ ও সংস্কার');
        $this->complete($this->get(route('panel.mosque_costs.projects.print', $project)))->assertSee('৳৬০,০০০.০০');
        $this->complete($this->get(route('panel.mosque_costs.projects.index', ['q' => 'মিনার'])))->assertSee('৳৫৫,০০০.০০');
        $this->get(route('panel.mosque_costs.projects.index', ['q' => 'অন্য কিছু']))->assertOk()->assertDontSee($url, false);

        $move = fn (array $data) => $this->from($url)->post(route('panel.mosque_costs.projects.move', $project), $data);
        $move(['to' => 'cancelled'])->assertSessionHasErrors('reason');
        $move(['to' => 'cancelled', 'reason' => 'টাকা নেই'])->assertSessionHasErrors('sure');
        $move(['to' => 'completed', 'on' => '2026-12-23'])->assertSessionHasNoErrors();
        $this->assertSame([], Projects::options($this->mosque));
        $this->assertSame([(string) $project->getKey() => 'মিনার'], Projects::options($this->mosque, (string) $project->getKey()));
        // The last bill often comes after the end.
        $this->write('building', '100', ['project_id' => (string) $project->getKey(), 'fund_id' => (string) $building->getKey()])->assertSessionHasNoErrors();
        $this->get(route('panel.mosque_costs.projects.edit', $project))->assertRedirect($url);
        $move(['to' => 'active', 'reason' => 'আরও কাজ আছে'])->assertSessionHasNoErrors();
        $move(['to' => 'cancelled', 'reason' => 'টাকা নেই', 'sure' => '1'])->assertSessionHasNoErrors();
        $this->write('building', '100', ['project_id' => (string) $project->getKey()])->assertSessionHasErrors('project_id');
        $this->complete($this->get($url));
    }

    public function test_the_same_form_makes_one_project_and_a_change_is_logged(): void
    {
        $data = ['name' => 'অজুখানা', 'starts_on' => '2026-12-20', 'form_key' => (string) Str::uuid()];
        $one = Projects::save($this->mosque, null, $data, $this->mosqueUserId);
        $this->assertSame($one->getKey(), Projects::save($this->mosque, null, $data, $this->mosqueUserId)->getKey());
        $this->complete($this->get(route('panel.mosque_costs.projects.edit', $one)));
        $this->put(route('panel.mosque_costs.projects.update', $one), ['name' => 'নতুন অজুখানা', 'starts_on' => '2026-12-25', 'budget' => '৯০০০'])->assertSessionHasNoErrors();
        $this->assertSame(['নতুন অজুখানা', 900000, 'নতুন অজুখানা'], [$one->refresh()->name, $one->budget_paisa, $one->operation()->sole()->title]);
        $this->assertSame(1, AuditLog::query()->where('event', 'community.mosque.cost.project_updated')->count());
    }

    public function test_rights_and_another_mosque(): void
    {
        $project = $this->project();
        $voucher = $this->write('water', '50')->assertSessionHasNoErrors() ? Voucher::query()->sole() : null;
        ['user' => $them, 'business' => $other] = $this->signInOwner('mosque');
        $theirs = Projects::save($other, null, ['name' => 'অন্য মসজিদের কাজ', 'starts_on' => '2026-12-20'], (string) $them->getKey());
        $this->get(route('panel.mosque_costs.projects.show', $project))->assertNotFound();
        $this->post(route('panel.mosque_costs.undo', $voucher), ['why' => 'অন্যের খরচ'])->assertNotFound();

        $this->asMosqueStaff('data_entry');
        $this->get(route('panel.mosque_costs.index'))->assertOk()->assertDontSee(route('panel.mosque_costs.undo', $voucher), false);
        $this->write('water', '20')->assertSessionHasNoErrors();
        $this->write('building', '20', ['project_id' => (string) $theirs->getKey()])->assertSessionHasErrors('project_id');
        $this->get(route('panel.mosque_costs.projects.show', $project))->assertOk();
        $this->post(route('panel.mosque_costs.undo', $voucher), ['why' => 'ভুল লেখা'])->assertForbidden();
        $this->get(route('panel.mosque_costs.projects.create'))->assertForbidden();
        $this->post(route('panel.mosque_costs.projects.move', $project), ['to' => 'paused'])->assertForbidden();

        $this->asMosqueStaff('viewer');
        $this->get(route('panel.mosque_costs.create'))->assertForbidden();
        $this->write('water', '20')->assertForbidden();
        $this->signInOwner('grocery');
        $this->assertNotSame(200, $this->get(route('panel.mosque_costs.index'))->getStatusCode());
        $this->assertSame(2, Vouchers::hasType('expense') ? Voucher::withoutGlobalScope('business')->where('voucher_type', 'expense')->count() : 0);
    }

    public function test_every_page_in_english(): void
    {
        $this->withSession(['locale' => 'en']);
        $project = $this->project(['name' => 'Roof']);
        $this->fund(Fund::BUILDING, 'Building money');

        foreach (['panel.mosque_costs.index', ['panel.mosque_costs.create', ['kind' => 'help']], ['panel.mosque_costs.create', ['kind' => 'other']], 'panel.mosque_costs.projects.index', 'panel.mosque_costs.projects.create', ['panel.mosque_costs.projects.show', $project], ['panel.mosque_costs.projects.edit', $project], ['panel.mosque_costs.projects.print', $project]] as $to) {
            $page = $this->complete($this->get(is_array($to) ? route(...$to) : route($to)));
            $this->assertSame(0, preg_match('/ফান্ড|খরচ|কাজের/u', $page->getContent()), json_encode($to));
        }
    }
}
