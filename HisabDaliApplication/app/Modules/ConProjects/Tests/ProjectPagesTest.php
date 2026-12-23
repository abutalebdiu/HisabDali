<?php

namespace App\Modules\ConProjects\Tests;

use App\Models\AuditLog;
use App\Modules\ConProjects\Models\ConProgress;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Progress;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\Documents\Support\DocumentOwners;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.01 The pages of projects and of the progress: forms, Bangla digits, who sees what, English. Added by hand (batch 28). */
class ProjectPagesTest extends TestCase
{
    use ContractorSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpContractor();
    }

    /** @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'name' => 'কালভার্ট মেরামত', 'client_name' => 'মেসার্স সুরমা ট্রেডার্স', 'client_mobile' => '০১৮১১২২৩৩৪৪', 'contract' => '১২,৫০,০০০.৫০', 'starts_on' => '2026-12-10', 'ends_on' => '2027-02-28', 'started' => '1', 'retention' => '৭.৫', 'defects_months' => '৬', 'budget_materials' => '৬০০০০০'];
    }

    public function test_a_project_with_a_new_client_in_bangla_digits_once(): void
    {
        $this->get(route('panel.con_projects.create'))->assertOk()->assertSee('নতুন ক্লায়েন্ট')->assertSee('bppa.gov.bd');
        $form = $this->form();
        $this->post(route('panel.con_projects.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.con_projects.store'), $form)->assertSessionHasNoErrors();
        $project = ConProject::query()->where('name', 'কালভার্ট মেরামত')->with('party')->sole();
        $this->assertSame([125000050, 125000050, 750, 6, 'active', 60000000, 'dhaka', 'সাভার', '+8801811223344'], [$project->base_paisa, $project->contract_paisa, $project->retention_bp, $project->defects_months, $project->state, $project->budget_materials_paisa, $project->district, $project->upazila, $project->party->mobile]);
        $this->assertTrue($project->party->roles()->where('role_key', 'customer')->exists());

        // The same mobile under another name is asked about.
        $other = $this->form(['name' => 'দেয়াল', 'client_name' => 'করিম', 'contract' => '']);
        $this->post(route('panel.con_projects.store'), $other)->assertSessionHasErrors('same_person');
        $this->post(route('panel.con_projects.store'), $other + ['same_person' => '1'])->assertSessionHasNoErrors();
        $wall = ConProject::query()->where('name', 'দেয়াল')->sole();
        $this->assertSame([(string) $project->party_id, null, false], [(string) $wall->party_id, $wall->contract_paisa, $wall->hasContract()]);
        $this->get(route('panel.con_projects.show', $wall))->assertOk()->assertSee('এখনো ঠিক হয়নি');
        $this->assertSame(1, Party::query()->where('mobile', '+8801811223344')->count());

        $this->post(route('panel.con_projects.store'), $this->form(['client_name' => '', 'starts_on' => '2027-03-01', 'retention' => '60', 'contract' => '0']))->assertSessionHasErrors(['client_name', 'ends_on', 'retention', 'contract']);
        $this->post(route('panel.con_projects.store'), $this->form(['starts_on' => '2026-12-24', 'client_name' => '', 'party_id' => (string) $this->anis->id]))->assertSessionHasErrors('starts_on');
    }

    public function test_changing_moving_and_extra_work_through_the_pages(): void
    {
        $form = ['name' => 'স্কুল ভবন ২', 'party_id' => (string) $this->engineerOffice->id, 'contract' => '51,00,000', 'starts_on' => '2026-11-01', 'ends_on' => '2027-05-31', 'is_government' => '1', 'manager_membership_id' => (string) $this->siteMember->id];
        $this->get(route('panel.con_projects.edit', $this->school))->assertOk()->assertSee('T-55/2026');
        $this->put(route('panel.con_projects.update', $this->school), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.con_projects.show', $this->school));
        $this->assertSame(['স্কুল ভবন ২', 5100000_00, 'স্কুল ভবন ২'], [$this->school->refresh()->name, $this->school->contract_paisa, $this->school->operation->title]);

        $this->post(route('panel.con_projects.changes.store', $this->school), ['form_key' => $key = (string) Str::uuid(), 'extra_way' => 'more', 'extra_day' => '2026-12-20', 'extra_what' => 'সীমানা দেয়াল', 'extra_amount' => '২,০০,০০০', 'extra_paper' => 'VO-1'])->assertSessionHasNoErrors();
        $this->post(route('panel.con_projects.changes.store', $this->school), ['form_key' => $key, 'extra_way' => 'more', 'extra_day' => '2026-12-20', 'extra_what' => 'সীমানা দেয়াল', 'extra_amount' => '200000'])->assertSessionHasNoErrors();
        $this->assertSame(5300000_00, $this->school->refresh()->contract_paisa);
        $this->get(route('panel.con_projects.show', $this->school))->assertOk()->assertSee('সীমানা দেয়াল')->assertSee('৳৫৩,০০,০০০');
        $change = $this->school->extras()->sole();
        $this->post(route('panel.con_projects.changes.cancel', [$this->house, $change]), ['extra_reason' => 'ভুল কাজ'])->assertNotFound();
        $this->post(route('panel.con_projects.changes.cancel', [$this->school, $change]), ['extra_reason' => 'ভুল কাজ'])->assertSessionHasNoErrors();
        $this->assertSame(5100000_00, $this->school->refresh()->contract_paisa);

        $this->post(route('panel.con_projects.move', $this->school), ['to' => 'paused'])->assertSessionHasErrors('reason');
        $this->post(route('panel.con_projects.move', $this->school), ['to' => 'paused', 'reason' => 'বৃষ্টি'])->assertSessionHasNoErrors();
        $this->post(route('panel.con_projects.move', $this->school), ['to' => 'closed'])->assertSessionHasErrors('project');
        $this->assertSame('paused', $this->school->refresh()->state);
    }

    public function test_the_lists_and_the_search(): void
    {
        $this->contractorProject('পুকুর ঘাট', $this->anis, ['starts_on' => '2026-10-01', 'ends_on' => '2026-12-01']);
        $this->contractorProject('নতুন টেন্ডার', $this->engineerOffice, ['starts_on' => '2027-02-01'], false);
        $list = fn (array $q) => $this->get(route('panel.con_projects.index', $q))->assertOk();
        $list([])->assertSee('স্কুল ভবন')->assertSee('পুকুর ঘাট')->assertDontSee('নতুন টেন্ডার')->assertSee('২২ দিন পেরিয়েছে');
        $list(['show' => 'late'])->assertSee('পুকুর ঘাট')->assertDontSee('স্কুল ভবন');
        $list(['show' => 'planned'])->assertSee('নতুন টেন্ডার')->assertDontSee('পুকুর ঘাট');
        $list(['show' => 'over'])->assertDontSee('পুকুর ঘাট');
        $list(['q' => 'প্রকৌশল'])->assertSee('স্কুল ভবন')->assertSee('নতুন টেন্ডার')->assertDontSee('পুকুর ঘাট');
        $list(['q' => 't-55/২০২৬'])->assertSee('স্কুল ভবন')->assertDontSee('পুকুর ঘাট');
        $list(['q' => $this->house->number()])->assertSee('আনিস ভাইয়ের বাড়ি')->assertDontSee('স্কুল ভবন');
    }

    public function test_the_progress_and_its_warning(): void
    {
        $this->get(route('panel.con_progress.index'))->assertOk()->assertSee('স্কুল ভবন')->assertSee('লেখা হয়নি');
        $this->asSiteStaff();
        $write = fn (ConProject $p, array $more) => $this->post(route('panel.con_progress.store', $p), $more + ['on_day' => '2026-12-22']);
        $write($this->school, ['percent' => '৩০', 'note' => 'ভিত্তি ঢালাই'])->assertSessionHasNoErrors();
        // Not the site this person looks after.
        $write($this->house, ['percent' => '10'])->assertForbidden();
        $bag = 'p'.str_replace('-', '', (string) $this->school->id);
        $write($this->school, ['percent' => '101'])->assertSessionHasErrorsIn($bag, ['percent']);
        $write($this->school, ['percent' => '20'])->assertSessionHasErrorsIn($bag, ['reason']);
        $write($this->school, ['percent' => '20', 'reason' => 'এক পাশ ভেঙে গেছে'])->assertSessionHasNoErrors();
        $write($this->school, ['percent' => '25', 'on_day' => '2026-12-24'])->assertSessionHasErrorsIn($bag, ['on_day']);
        $this->assertSame([20, 34], [Progress::latest([(string) $this->school->id])[(string) $this->school->id]->percent, ConProgress::query()->sum('percent') - 16]);
        $this->get(route('panel.con_progress.show', $this->school))->assertOk()->assertSee('ভিত্তি ঢালাই')->assertSee('এক পাশ ভেঙে গেছে');

        // One entry of the own hand, today: it goes.
        $entry = ConProgress::query()->where('percent', 20)->sole();
        $this->delete(route('panel.con_progress.destroy', [$this->school, $entry]))->assertSessionHasNoErrors();
        $this->assertSame(1, ConProgress::query()->count());
        $this->contractorClock('2026-12-24 10:00');
        $this->delete(route('panel.con_progress.destroy', [$this->school, ConProgress::query()->sole()]))->assertForbidden();
        $this->assertSame(3, AuditLog::query()->where('event', 'like', 'service.contractor.project.progress%')->count());
    }

    public function test_who_sees_what(): void
    {
        $this->asSiteStaff();
        // The entry role works on every site at the start, but is not told the contract.
        $this->get(route('panel.con_projects.index'))->assertOk()->assertSee('স্কুল ভবন')->assertSee('আনিস ভাইয়ের বাড়ি')->assertDontSee('৫০,০০,০০০');
        $this->get(route('panel.con_projects.show', $this->school))->assertOk()->assertDontSee('৫০,০০,০০০')->assertDontSee('panel/con_projects/'.$this->school->id.'/edit');
        $this->get(route('panel.con_progress.index'))->assertOk()->assertDontSee('বিল (চুক্তির)');
        foreach ([route('panel.con_projects.create'), route('panel.con_projects.settings'), route('panel.con_projects.edit', $this->school)] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('panel.con_projects.move', $this->school), ['to' => 'paused', 'reason' => 'বৃষ্টি'])->assertForbidden();

        $this->asContractorOwner();
        $this->put(route('panel.con_projects.settings.save'), ['own_sites' => '1', 'progress_warn' => '১৫'])->assertSessionHasNoErrors();
        $this->assertSame([true, 15], array_values(array_intersect_key(ProjectSettings::of($this->contractor->refresh()), ['own_sites' => 1, 'progress_warn' => 1])));
        $this->assertCount(2, Projects::options($this->contractor));
        $this->asSiteStaff();
        $this->assertSame([(string) $this->school->id], array_keys(Projects::options($this->contractor->refresh())));
        $this->get(route('panel.con_projects.index'))->assertOk()->assertSee('স্কুল ভবন')->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.con_projects.show', $this->house))->assertNotFound();
        $this->get(route('panel.con_progress.show', $this->house))->assertNotFound();
        $this->asContractorManager();
        $this->assertSame([], Projects::options($this->contractor));

        $this->asContractorStaff('viewer');
        $this->get(route('panel.con_projects.settings'))->assertForbidden();
    }

    public function test_the_papers_when_documents_are_on(): void
    {
        $page = route('panel.con_projects.show', $this->school);
        $this->get($page)->assertOk()->assertDontSee('চুক্তি, কার্যাদেশ, নকশা');
        $this->contractorModule('M34');
        ModuleSwitch::flush();
        $this->get($page)->assertOk()->assertSee('চুক্তি, কার্যাদেশ, নকশা')->assertSee('operation%3A'.$this->school->operation_id, false);
        $this->get(route('panel.documents.create', ['owner' => 'operation:'.$this->school->operation_id]))->assertOk()->assertSee('স্কুল ভবন');

        $this->assertSame($page, DocumentOwners::url($this->school->operation));
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $this->asContractorManager();
        $this->assertFalse(DocumentOwners::canView($this->school->operation));
        $this->asSiteStaff();
        $this->assertTrue(DocumentOwners::canView($this->school->operation));
    }

    public function test_another_business_sees_nothing(): void
    {
        $this->signInOwner('construction');
        $this->get(route('panel.con_projects.index'))->assertOk()->assertDontSee('স্কুল ভবন');
        $this->get(route('panel.con_projects.show', $this->school))->assertNotFound();
        $this->put(route('panel.con_projects.update', $this->school), ['name' => 'আমার'])->assertNotFound();
        $this->post(route('panel.con_progress.store', $this->school), ['percent' => 5, 'on_day' => '2026-12-22'])->assertNotFound();
        $this->post(route('panel.con_projects.store'), $this->form(['client_name' => '', 'party_id' => (string) $this->anis->id]))->assertSessionHasErrors('party_id');

        // Another type of business has no such pages.
        $this->signInOwner('retail');
        $this->assertNotSame(200, $this->get(route('panel.con_projects.index'))->status());
    }

    public function test_every_page_in_english_without_a_missing_word(): void
    {
        Projects::addChange($this->school, ['on_day' => '2026-12-20', 'what' => 'Wall', 'amount_paisa' => -5000_00], $this->conUserId);
        Progress::record($this->school, ['on_day' => '2026-12-22', 'percent' => 30], $this->conUserId);
        $over = $this->contractorProject('Old', $this->anis, ['starts_on' => '2026-10-01']);
        Projects::move($over, 'completed', ['on' => '2026-12-01'], $this->conUserId);
        Projects::move($over, 'closed', [], $this->conUserId);
        $this->app->setLocale('en');
        session(['locale' => 'en']);

        foreach ([route('panel.con_projects.index'), route('panel.con_projects.index', ['show' => 'over']), route('panel.con_projects.create'), route('panel.con_projects.edit', $this->school), route('panel.con_projects.show', $this->school), route('panel.con_projects.show', $over), route('panel.con_projects.settings'), route('panel.con_progress.index'), route('panel.con_progress.show', $this->school)] as $url) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(con_projects|con_profit)\.[a-z_]+/', preg_replace('/(href|action)="[^"]*"/', '', $html), $url);
        }

        $bn = Arr::dot(require app_path('Modules/ConProjects/lang/bn/con_projects.php'));
        $en = Arr::dot(require app_path('Modules/ConProjects/lang/en/con_projects.php'));
        $this->assertSame(array_keys($bn), array_keys($en));
    }
}
