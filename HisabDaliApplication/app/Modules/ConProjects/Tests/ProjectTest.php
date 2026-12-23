<?php

namespace App\Modules\ConProjects\Tests;

use App\Models\AuditLog;
use App\Models\Operation;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Models\ConProjectChange;
use App\Modules\ConProjects\Support\Progress;
use App\Modules\ConProjects\Support\ProjectException;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\ConProjects\Support\StillOpen;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Stock\Support\StockService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.01 Projects without the pages: numbers, steps, the contract with extra work, the store of the site, progress. Added by hand (batch 28). */
class ProjectTest extends TestCase
{
    use ContractorSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpContractor();
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (ProjectException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('con_projects.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    private function move(ConProject $project, string $to, array $data = []): ConProject
    {
        return Projects::move($project, $to, $data, $this->conUserId);
    }

    public function test_a_project_its_number_and_its_operation(): void
    {
        $this->assertStringStartsWith('PJ-26-', $this->school->number());
        $this->assertSame(['active', 5000000_00, 5000000_00, '2026-11-01', 'active'], [$this->school->state, $this->school->contract_paisa, $this->school->base_paisa, $this->school->operation->starts_on->toDateString(), $this->school->operation->status]);
        $this->assertSame([4000000_00, null, 128, false], [$this->school->budget(), $this->house->budget(), $this->school->daysLeft(), $this->school->isLate()]);
        $this->assertSame('বালিয়াপুর, সাভার, ঢাকা', $this->school->placeText());
        $this->assertSame([(string) $this->house->id, (string) $this->school->id], array_keys(Projects::options($this->contractor)));
        // The expense form offers it too.
        $this->assertArrayHasKey((string) $this->school->operation_id, CategoryVouchers::pickers('expense')['operations']);

        $key = (string) Str::uuid();
        $make = fn () => $this->contractorProject('ঘাট', $this->anis, ['form_key' => $key]);
        $this->assertSame((string) $make()->id, (string) $make()->id);
        $this->assertSame(3, Operation::query()->where('operation_type', Operation::PROJECT)->count());
        $this->refused('days', fn () => $this->contractorProject('উল্টো', $this->anis, ['ends_on' => '2026-11-01']));
    }

    public function test_the_steps_with_day_and_reason(): void
    {
        $tender = $this->contractorProject('টেন্ডার', $this->engineerOffice, ['starts_on' => '2027-01-10', 'ends_on' => '2027-06-30', 'defects_months' => 6], false);
        $this->refused('step', fn () => $this->move($tender, 'completed'));
        $this->contractorClock('2027-01-15 10:00');
        $this->refused('day_late', fn () => $this->move($tender, 'active', ['on' => '2027-01-16']));
        $tender = $this->move($tender, 'active', ['on' => '2027-01-12']);
        $this->assertSame(['2027-01-12', '2027-01-12'], [$tender->starts_on->toDateString(), $tender->operation->starts_on->toDateString()]);

        $this->contractorClock('2027-05-31 10:00');
        $this->refused('day_early', fn () => $this->move($tender, 'completed', ['on' => '2027-01-01']));
        $tender = $this->move($tender, 'completed', ['on' => '2027-05-30']);
        $this->assertSame(['completed', '2027-05-30', '2027-11-30', true], [$tender->state, $tender->handed_over_on->toDateString(), $tender->defects_until->toDateString(), $tender->isOpen()]);
        $this->refused('reason', fn () => $this->move($tender, 'active'));
        $this->assertNull($this->move($tender, 'active', ['reason' => 'আরও কাজ বাকি'])->defects_until);
        $this->refused('defects_early', fn () => $this->move($tender, 'completed', ['on' => '2027-05-30', 'defects_until' => '2027-05-01']));
        $this->move($tender, 'completed', ['on' => '2027-05-30', 'defects_until' => '2028-01-01']);

        $this->refused('day_early', fn () => $this->move($tender, 'closed', ['on' => '2027-05-29']));
        $tender = $this->move($tender, 'closed');
        $this->assertSame(['closed', '2027-05-31', false, 'closed', '2028-01-01'], [$tender->state, $tender->closed_on->toDateString(), $tender->isOpen(), $tender->operation->status, $tender->defects_until->toDateString()]);
        $this->refused('over', fn () => Projects::addChange($tender, ['on_day' => '2027-05-31', 'what' => 'x', 'amount_paisa' => 100], $this->conUserId));
        $tender = $this->move($tender, 'completed', ['reason' => 'একটা বিল বাকি ছিল']);
        $this->assertSame([null, '2027-05-30', '2028-01-01'], [$tender->closed_on, $tender->handed_over_on->toDateString(), $tender->defects_until->toDateString()]);

        // Cancelled and back; one that never began too.
        $this->assertSame('cancelled', $this->move($this->house, 'cancelled', ['reason' => 'মালিক রাজি নন'])->state);
        $this->assertSame('planned', $this->move($this->house, 'planned', ['reason' => 'আবার রাজি'])->state);
        $later = $this->contractorProject('পরে', $this->anis, ['starts_on' => '2027-09-01'], false);
        $this->assertSame('cancelled', $this->move($later, 'cancelled', ['reason' => 'হলো না'])->state);
    }

    public function test_the_contract_is_the_first_sum_with_the_extra_work_that_stands(): void
    {
        $add = fn (int $paisa, ConProject $p, string $what = 'বাড়তি') => Projects::addChange($p, ['on_day' => '2026-12-20', 'what' => $what, 'amount_paisa' => $paisa], $this->conUserId);
        $wall = $add(200000_00, $this->school);
        $add(-50000_00, $this->school, 'বারান্দা বাদ');
        $this->assertSame([5150000_00, 5000000_00], [$this->school->refresh()->contract_paisa, $this->school->base_paisa]);
        $this->assertSame(5150000_00, (int) $this->school->operation->refresh()->planned_amount_paisa);
        $this->refused('extras_bigger', fn () => $add(-5150000_00, $this->school));
        $this->refused('reason', fn () => Projects::cancelChange($wall, ' ', $this->conUserId));
        Projects::cancelChange($wall, 'ভুল লেখা', $this->conUserId);
        Projects::cancelChange($wall, 'ভুল লেখা', $this->conUserId);
        $this->assertSame([4950000_00, 2], [$this->school->refresh()->contract_paisa, ConProjectChange::query()->count()]);

        // Changing the first sum keeps the extra work; it cannot be emptied then.
        $same = ['name' => 'স্কুল ভবন', 'party_id' => (string) $this->engineerOffice->id, 'starts_on' => '2026-11-01', 'manager_membership_id' => (string) $this->siteMember->id];
        $this->assertSame(5950000_00, Projects::update($this->school, $same + ['base_paisa' => 6000000_00], $this->conUserId)->contract_paisa);
        $this->refused('extras_stand', fn () => Projects::update($this->school, $same, $this->conUserId));
        $this->refused('manager', fn () => Projects::update($this->school, ['manager_membership_id' => (string) Str::uuid(), 'base_paisa' => 100] + $same, $this->conUserId));
        $this->refused('no_contract', fn () => $add(100, $this->contractorProject('দর হয়নি', $this->anis)));

        $log = AuditLog::query()->where('event', 'service.contractor.project.contract_changed')->get();
        $this->assertCount(3, $log);
        // The address of the site is not in the log.
        $this->assertStringNotContainsString('বালিয়াপুর', (string) json_encode(AuditLog::query()->where('event', 'like', 'service.contractor.%')->get()->toArray(), JSON_UNESCAPED_UNICODE));
    }

    public function test_the_store_of_the_site(): void
    {
        $store = Projects::store($this->school);
        $this->assertSame(['site', 'স্কুল ভবন', (string) $store->id], [$store->kind, $store->name, (string) Projects::store($this->school->fresh())->id]);
        $twin = $this->contractorProject('স্কুল ভবন', $this->anis);
        $this->assertSame('স্কুল ভবন (২)', Projects::store($twin)->name);

        // What still lies there is asked about before the project ends; the empty store goes out of the lists with it.
        StockService::transfer($this->contractor, $this->rod, $this->mainStore, $store, 10000, $this->school, '2026-12-20');
        $this->move($this->school, 'completed');
        $this->assertSame(['stock'], array_keys(StillOpen::of($this->school->refresh())));
        $this->refused('still_open', fn () => $this->move($this->school, 'closed'));
        $this->get(route('panel.con_projects.show', $this->school))->assertOk()->assertSee('সাইটে পড়ে থাকা মালামাল');
        $this->move($this->school, 'closed', ['sure' => true]);
        $this->assertFalse($store->refresh()->isArchived());
        $this->move($twin, 'cancelled', ['reason' => 'দুইবার লেখা']);
        $this->assertTrue($twin->store()->first()->isArchived());
        $this->move($twin, 'planned', ['reason' => 'ঠিক ছিল']);
        $this->assertFalse($twin->store()->first()->isArchived());
    }

    public function test_the_progress(): void
    {
        $say = fn (int $percent, string $day, array $more = []) => Progress::record($this->school, $more + ['on_day' => $day, 'percent' => $percent], $this->conUserId);
        $say(20, '2026-12-01');
        $say(40, '2026-12-20');
        // A day in between that was forgotten is compared with the one before it.
        $say(30, '2026-12-10');
        $this->assertSame(40, Progress::latest([(string) $this->school->id, (string) $this->house->id])[(string) $this->school->id]->percent);
        $this->refused('less', fn () => $say(35, '2026-12-22'));
        $say(35, '2026-12-22', ['reason' => 'মাপে ভুল ছিল']);
        $this->refused('day_early', fn () => $say(5, '2026-10-31'));
        $this->assertSame([29, null], [Progress::daysPercent($this->school), Progress::daysPercent($this->contractorProject('খোলা', $this->anis))]);
        $this->assertSame([25, null, 100], [Progress::share(25, 100), Progress::share(5, 0), Progress::share(7, 7)]);
    }

    public function test_settings_keep_the_rest_and_other_parts(): void
    {
        ProjectSettings::save($this->contractor, ['own_sites' => true, 'unknown' => 5]);
        $set = ProjectSettings::of($this->contractor->fresh());
        $this->assertTrue($set['own_sites']);
        $this->assertArrayNotHasKey('unknown', $set);
        $this->assertSame(1, AuditLog::query()->where('event', 'service.contractor.settings.updated')->count());
    }
}
