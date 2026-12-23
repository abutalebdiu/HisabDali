<?php

namespace App\Modules\ConLabour\Tests;

use App\Modules\ConLabour\Models\ConGangJob;
use App\Modules\ConLabour\Models\ConWageRun;
use App\Modules\ConProjects\Database\Seeders\ContractorDemoSeeder;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.03 The pages: from the first name to the money, permissions, own sites, English, other businesses. Added by hand (batch 28). */
class LabourPagesTest extends TestCase
{
    use LabourSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'project_id' => (string) $this->school->getKey(), 'worked_on' => '2026-12-23'];
    }

    public function test_a_day_from_the_sheet_to_the_payment_in_bangla_digits(): void
    {
        $this->get(route('panel.con_labour.index'))->assertOk()->assertSee('আজকের হাজিরা');
        $this->get(route('panel.con_labour.sheet'))->assertOk()->assertSee('করিম মিয়া')->assertDontSee('1911223344');
        $k = (string) $this->karim->party_id;
        $this->post(route('panel.con_labour.sheet.store'), $this->form(['people' => [$k => ['mark' => 'full', 'rate' => '৯০০', 'overtime' => '২', 'overtime_rate' => '১২০'], (string) $this->rafiq->party_id => ['mark' => 'absent', 'rate' => '600']],
            'gangs' => [['party_id' => (string) $this->jobbar->party_id, 'trade' => 'helper', 'headcount' => '৪', 'mark' => 'half', 'rate' => '৫৫০'], ['party_id' => '', 'trade' => '', 'headcount' => '', 'mark' => 'full', 'rate' => '']]]))
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.con_labour.day', [$this->school->getKey(), '2026-12-23']));
        $this->assertSame(114000 + 110000, $this->contractorBalance('5140', $this->school));
        $this->get(route('panel.con_labour.day', [$this->school->getKey(), '2026-12-23']))->assertOk()->assertSeeInOrder(['করিম মিয়া', '১,১৪০'], false)->assertSee('৪ জন');
        $this->get(route('panel.con_labour.index'))->assertOk()->assertSee('৫ জন')->assertSee('২,২৪০');
        $this->get(route('panel.con_labour.sheet', ['project' => $this->school->getKey(), 'day' => '2026-12-23']))->assertOk()->assertSee(__('con_labour.sheet.is_there'));

        // The next day as the last; the same people elsewhere ask for a yes.
        $this->get(route('panel.con_labour.sheet', ['copy' => 1, 'day' => '2026-12-23']))->assertOk();
        $again = $this->form(['project_id' => (string) $this->house->getKey(), 'people' => [$k => ['mark' => 'half']]]);
        $this->post(route('panel.con_labour.sheet.store'), $again)->assertSessionHas('sheet_warnings');
        $this->get(route('panel.con_labour.sheet', ['project' => $this->house->getKey(), 'day' => '2026-12-23']))->assertOk()->assertSee('স্কুল ভবন');
        $this->post(route('panel.con_labour.sheet.store'), ['yes' => 1] + $again)->assertSessionHasNoErrors()->assertSessionMissing('sheet_warnings');

        $this->get(route('panel.con_labour.pay'))->assertOk()->assertSee('১৫৯০.০০')->assertDontSee('রফিক উদ্দিন');
        $this->get(route('panel.con_labour.pay', ['project' => $this->house->getKey()]))->assertOk()->assertDontSee('জব্বার সর্দার');
        $this->get(route('panel.con_labour.pay', ['until' => '2026-12-22']))->assertOk()->assertDontSee('১৫৯০.০০');
        $this->post(route('panel.con_labour.pay.store'), ['form_key' => (string) Str::uuid(), 'account_id' => $this->conCash, 'day' => '2026-12-23', 'pay' => [$k => ['on' => 1, 'amount' => '১৫৯১']]])->assertSessionHasErrors('pay.'.$k);
        $this->post(route('panel.con_labour.pay.store'), ['form_key' => (string) Str::uuid(), 'account_id' => $this->conCash, 'day' => '2026-12-23', 'pay' => [$k => ['on' => 1, 'amount' => '১,৫৯০'], (string) $this->jobbar->party_id => ['amount' => '1100']]])->assertSessionHasNoErrors();
        $this->assertSame([0, 1100], [$this->owed($this->karim), $this->owed($this->jobbar)]);
        $run = ConWageRun::query()->sole();
        $this->get(route('panel.con_labour.payment', $run))->assertOk()->assertSee('করিম মিয়া');
        $this->get(route('panel.con_labour.payments'))->assertOk()->assertSee('করিম মিয়া');
        $this->post(route('panel.con_labour.wage.undo', WagePayment::query()->sole()), ['reason' => 'ভুল জনকে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(1590, $this->owed($this->karim));
    }

    public function test_workers_rates_jobs_and_corrections_by_forms(): void
    {
        $this->post(route('panel.con_labour.worker.store'), ['name' => 'সেলিম', 'mobile' => '০১৭১১৪৪৫৫৬৬', 'trade' => 'painter', 'rate' => '৭০০'])->assertSessionHasErrors('same');
        $this->post(route('panel.con_labour.worker.store'), ['name' => 'সেলিম', 'mobile' => '০১৮১১৪৪৫৫৬৬', 'trade' => 'painter', 'rate' => '৭০০'])->assertSessionHasNoErrors();
        $this->assertSame(70000, Worker::query()->where('skill', 'painter')->sole()->daily_rate_paisa);
        $this->post(route('panel.con_labour.worker.rate', $this->jobbar), ['kind' => 'rod', 'rate' => '৮৫০'])->assertSessionHasNoErrors();
        $this->get(route('panel.con_labour.worker', $this->jobbar))->assertOk()->assertSee('৮৫০');
        $this->put(route('panel.con_labour.worker.update', $this->rafiq), ['name' => 'রফিক', 'mobile' => '01911223344', 'trade' => 'mason', 'rate' => '650'])->assertSessionHasNoErrors();
        $this->get(route('panel.con_labour.workers', ['q' => 'রফিক', 'trade' => 'mason']))->assertOk()->assertSee('রফিক')->assertDontSee('করিম মিয়া');

        $this->post(route('panel.con_labour.job.store'), $this->form(['party_id' => (string) $this->jobbar->party_id, 'what' => 'ছাদের ঢালাই', 'quantity' => '৫০০', 'unit' => 'বর্গফুট', 'rate' => '৩০', 'day' => '2026-12-20']))->assertSessionHasNoErrors();
        $job = ConGangJob::query()->sole();
        $this->post(route('panel.con_labour.job.work', $job), ['form_key' => (string) Str::uuid(), 'day' => '2026-12-23', 'quantity' => '৬০০'])->assertSessionHasErrors('over');
        $this->get(route('panel.con_labour.job', $job))->assertOk()->assertSee('name="yes"', false);
        $this->post(route('panel.con_labour.job.work', $job), ['form_key' => (string) Str::uuid(), 'day' => '2026-12-23', 'quantity' => '৬০০', 'yes' => 1, 'over' => 'বারান্দা যোগ হয়েছে'])->assertSessionHasNoErrors();
        $this->get(route('panel.con_labour.job', $job))->assertOk()->assertSee('বারান্দা যোগ হয়েছে')->assertSee('১৮,০০০');
        $this->get(route('panel.con_labour.jobs'))->assertOk()->assertSee('ছাদের ঢালাই');
        $row = Attendance::query()->sole();
        $this->post(route('panel.con_labour.row.cancel', $row), ['reason' => 'মাপ ভুল হয়েছিল'])->assertRedirect(route('panel.con_labour.job', $job));
        $this->post(route('panel.con_labour.job.state', $job), ['to' => 'cancelled'])->assertSessionHasNoErrors();

        [$row] = $this->sheet([[$this->karim, 'full']])->all();
        $this->get(route('panel.con_labour.row', $row))->assertOk();
        $this->put(route('panel.con_labour.row.update', $row), ['project_id' => (string) $this->school->getKey(), 'day' => '2026-12-22', 'mark' => 'half', 'rate' => '১,০০০'])->assertSessionHasNoErrors();
        $this->assertSame(50000, $this->contractorBalance('5140'));
        $this->post(route('panel.con_labour.row.cancel', $row), ['reason' => 'কম'])->assertSessionHasErrors('reason');
    }

    public function test_every_page_is_there_in_english_without_a_missing_word(): void
    {
        $this->sheet([[$this->karim, 'full', ['overtime' => '2', 'overtime_rate' => 10000]]], [$this->gang('mason', 2, 900)]);
        $run = $this->payAll([[$this->karim, 500]]);
        $this->post(route('panel.con_labour.job.store'), $this->form(['party_id' => (string) $this->jobbar->party_id, 'what' => 'Roof', 'total' => '5000', 'day' => '2026-12-20']));
        $job = ConGangJob::query()->sole();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $pages = ['index' => [], 'sheet' => [], 'workers' => [], 'jobs' => ['state' => 'all'], 'payments' => [], 'report' => [], 'paper' => [], 'pay' => [], 'job.create' => [], 'worker' => [$this->karim], 'job' => [$job], 'payment' => [$run], 'row' => [Attendance::query()->first()], 'day' => [$this->school->getKey(), '2026-12-23']];

        foreach ($pages as $name => $with) {
            $html = (string) $this->get(route('panel.con_labour.'.$name, $with))->assertOk()->getContent();
            $this->assertStringNotContainsString('con_labour.', preg_replace('/(href|action|src)="[^"]*"/', '', $html), $name);
        }

        foreach (['person', 'project', 'month'] as $by) {
            $this->get(route('panel.con_labour.report', ['by' => $by]))->assertOk();
        }

        $this->get(route('panel.con_labour.report', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.con_labour.report', ['export' => 'csv', 'by' => 'project']))->assertOk();
        $this->get(route('panel.con_labour.paper', ['from' => '2026-12-19', 'to' => '2026-12-25', 'project' => $this->school->getKey()]))->assertOk()->assertSee('স্কুল ভবন');
        $this->assertSame(array_keys($this->dots('bn')), array_keys($this->dots('en')));
    }

    /** @return array<string, string> */
    private function dots(string $locale): array
    {
        return collect(\Illuminate\Support\Arr::dot(trans()->get('con_labour', [], $locale)))->sortKeys()->all();
    }

    public function test_the_site_staff_write_and_neither_pay_nor_change(): void
    {
        $this->sheet([[$this->karim, 'full']], day: '2026-12-22');
        $row = Attendance::query()->sole();
        $this->asSiteStaff();
        $this->get(route('panel.con_labour.sheet'))->assertOk()->assertDontSee('[rate]', false);
        // A rate slipped into the form does not count.
        $this->post(route('panel.con_labour.sheet.store'), $this->form(['people' => [(string) $this->karim->party_id => ['mark' => 'full', 'rate' => '5000']]]))->assertSessionHasNoErrors();
        $this->assertSame(180000, $this->contractorBalance('5140'));
        $this->get(route('panel.con_labour.worker', $this->rafiq))->assertOk()->assertDontSee('1911223344');
        $this->get(route('panel.con_labour.pay'))->assertForbidden();
        $this->post(route('panel.con_labour.pay.store'), [])->assertForbidden();
        $this->get(route('panel.con_labour.row', $row))->assertForbidden();
        $this->post(route('panel.con_labour.row.cancel', $row), ['reason' => 'বাতিল করতে চাই'])->assertForbidden();
        $this->post(route('panel.con_labour.worker.store'), ['name' => 'কেউ', 'trade' => 'mason'])->assertForbidden();
        $this->get(route('panel.con_labour.job.create'))->assertForbidden();

        // With the setting only the own site.
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $this->sheetOnHouse();
        $this->asSiteStaff();
        $this->get(route('panel.con_labour.index'))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.con_labour.sheet', ['project' => $this->house->getKey()]))->assertOk()->assertDontSee('আনিস ভাইয়ের বাড়ি');
        $this->get(route('panel.con_labour.day', [$this->house->getKey(), '2026-12-23']))->assertNotFound();
        $this->post(route('panel.con_labour.sheet.store'), $this->form(['project_id' => (string) $this->house->getKey(), 'people' => [(string) $this->karim->party_id => ['mark' => 'full']]]))->assertNotFound();
        $this->get(route('panel.con_labour.payments'))->assertOk()->assertDontSee('রফিক উদ্দিন');
        $this->get(route('panel.con_labour.payment', ConWageRun::query()->sole()))->assertNotFound();
    }

    private function sheetOnHouse(): void
    {
        $this->asContractorOwner();
        $this->sheet([[$this->rafiq, 'full']], project: $this->house);
        $this->payAll([[$this->rafiq, 600]]);
    }

    public function test_only_the_owner_takes_money_back_when_the_owner_said_so(): void
    {
        $this->sheet([[$this->karim, 'full']]);
        $run = $this->payAll([[$this->karim, 900]]);
        config(['hisabdali.vouchers.owner_only_reverse' => true]);
        $this->asContractorManager();
        $this->post(route('panel.con_labour.payment.undo', $run), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasErrors('labour');
        $this->post(route('panel.con_labour.row.cancel', Attendance::query()->sole()), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasErrors('labour');
        $this->assertSame(0, $this->owed($this->karim));
        $this->asContractorOwner();
        $this->post(route('panel.con_labour.payment.undo', $run), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(900, $this->owed($this->karim));
    }

    public function test_another_business_sees_and_changes_nothing(): void
    {
        $this->sheet([[$this->karim, 'full']]);
        $row = Attendance::query()->sole();
        $run = $this->payAll([[$this->karim, 100]]);
        $this->signInOwner('construction');
        $this->freshAccess();
        $this->get(route('panel.con_labour.worker', $this->karim))->assertNotFound();
        $this->get(route('panel.con_labour.row', $row))->assertNotFound();
        $this->get(route('panel.con_labour.payment', $run))->assertNotFound();
        $this->get(route('panel.con_labour.day', [$this->school->getKey(), '2026-12-23']))->assertNotFound();
        $this->post(route('panel.con_labour.sheet.store'), $this->form(['people' => [(string) $this->karim->party_id => ['mark' => 'full']]]))->assertNotFound();
        $this->get(route('panel.con_labour.index'))->assertOk()->assertDontSee('স্কুল ভবন');
    }

    public function test_the_list_of_dues_and_the_page_of_the_project_lead_here(): void
    {
        $this->sheet([[$this->karim, 'full']]);
        $this->get(route('panel.dues.index', ['tab' => 'pay']))->assertOk()->assertSee(route('panel.con_labour.pay', ['worker' => $this->karim->party_id]), false);
        $this->get(route('panel.con_projects.show', $this->school))->assertOk()->assertSee(route('panel.con_labour.sheet', ['project' => $this->school->getKey()]), false)->assertSee('৯০০');
    }

    public function test_the_demo_has_people_a_gang_and_a_payment_once(): void
    {
        \App\Models\User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(ContractorDemoSeeder::class);
        $count = fn () => array_map(fn (string $t) => DB::table($t)->where('business_id', ContractorDemoSeeder::business()->getKey())->count(), ['labour_workers', 'labour_attendances', 'con_gang_jobs', 'con_wage_run_rows']);
        $this->assertSame([6, 10, 1, 4], $count());
        $this->seed(ContractorDemoSeeder::class);
        $this->assertSame([6, 10, 1, 4], $count());
    }
}
