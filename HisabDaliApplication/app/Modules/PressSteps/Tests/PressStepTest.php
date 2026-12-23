<?php

namespace App\Modules\PressSteps\Tests;

use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Tests\PressSetup;
use App\Modules\PressSteps\Models\PressJobStep;
use App\Modules\PressSteps\Models\PressStep;
use App\Modules\PressSteps\Support\JobSteps;
use App\Modules\PressSteps\Support\StepBoard;
use App\Modules\PressSteps\Support\Steps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M46.03 The list of steps, jobs through their steps, what is asked before one starts, the board of the workshop. Added by hand (batch 29). */
class PressStepTest extends TestCase
{
    use PressSetup;
    use RefreshDatabase;
    use WorkHelp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress(false);
    }

    public function test_the_list_of_the_press(): void
    {
        $this->get(route('panel.press_steps.index'))->assertOk()->assertSee('এই ধাপগুলোই নিন');
        $this->post(route('panel.press_steps.usual'))->assertSessionHasNoErrors();
        $this->post(route('panel.press_steps.usual'));
        $this->assertSame(['ডিজাইন', 'প্রুফ', 'প্লেট', 'ছাপা', 'ল্যামিনেশন বা বাঁধাই', 'কাটিং', 'প্যাকিং'], Steps::of($this->press)->pluck('name')->all());
        $this->assertSame(['প্লেট', 'ছাপা'], Steps::of($this->press)->where('needs_proof', true)->pluck('name')->values()->all());

        $this->post(route('panel.press_steps.store'), ['name' => 'নম্বর বসানো', 'kinds' => ['memo'], 'sort' => '৫'])->assertSessionHasNoErrors();
        $own = PressStep::query()->where('name', 'নম্বর বসানো')->sole();
        $this->assertSame([5, ['memo'], false], [$own->sort, $own->kinds, $own->needs_proof]);
        $this->post(route('panel.press_steps.store'), ['name' => 'নম্বর  বসানো'])->assertSessionHasErrors('name');
        $this->post(route('panel.press_steps.store'), ['name' => 'x', 'kinds' => ['nothing'], 'sort' => '-১'])->assertSessionHasErrors(['kinds.0', 'sort']);
        $this->put(route('panel.press_steps.update', $own), ['name' => 'নম্বর', 'sort' => '6', 'needs_proof' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['নম্বর', null, true], [$own->refresh()->name, $own->kinds, $own->needs_proof]);
        $this->post(route('panel.press_steps.off', $own))->assertSessionHasNoErrors();
        $this->assertFalse(Steps::of($this->press)->contains('name', 'নম্বর'));
        $this->get(route('panel.press_steps.list'))->assertOk()->assertSee('নম্বর')->assertSee('আবার চালু করুন');
        $this->post(route('panel.press_steps.on', $own));
        $this->assertTrue($own->refresh()->active);
    }

    public function test_a_job_goes_through_its_steps_and_the_state_follows(): void
    {
        Steps::takeUsual($this->press);
        $job = $this->job(['proof_on' => '2026-12-23', 'proof_by' => 'প্রধান শিক্ষক']);
        $this->assertCount(0, JobSteps::of($job));
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('শুরু হলে এই ধাপগুলো পাবে: ডিজাইন, প্রুফ')->assertDontSee('কাজ শুরু হয়েছে');
        $this->asPressStaff('data_entry');
        $this->post(route('panel.press_steps.begin', $job), ['board' => '1', 'at' => 'waiting'])->assertSessionHasNoErrors()->assertRedirect(route('panel.press_steps.index', ['step' => 'waiting']));
        $this->assertSame(['active', '2026-12-23', 'ডিজাইন'], [$job->refresh()->state, $job->started_on->toDateString(), $this->at($job)]);
        $this->assertSame('active', $job->operation->refresh()->status);
        $first = (string) JobSteps::current(JobSteps::of($job))->getKey();
        $this->pressClock('2026-12-23 14:30');
        $this->post(route('panel.press_steps.done', $job), ['step' => $first])->assertSessionHasNoErrors();
        // Pressed twice it is one step.
        $this->post(route('panel.press_steps.done', $job), ['step' => $first])->assertSessionHasNoErrors();
        $this->assertSame('প্রুফ', $this->at($job));
        // A step that is not in hand is not finished by an old page.
        $third = (string) JobSteps::of($job)[3]->getKey();
        $this->post(route('panel.press_steps.done', $job), ['step' => $third])->assertSessionHas('error');
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('শেষ করেছেন, ২৩-১২-২০২৬, দুপুর ২:৩০')->assertSee('শেষ, পরের ধাপ: প্লেট');

        for ($i = 0; $i < 5; $i++) {
            $this->step($job);
        }
        $this->assertSame(['active', 'প্যাকিং'], [$job->state, $this->at($job)]);
        $this->get(route('panel.press_jobs.show', $job))->assertSee('শেষ, কাজ তৈরি');
        $this->step($job);
        $this->assertSame(['ready', null, '2026-12-23'], [$job->state, $this->at($job), $job->ready_on->toDateString()]);

        // One step back: from ready to the last one, then to the one before.
        $this->post(route('panel.press_steps.back', $job))->assertSessionHasNoErrors();
        $this->assertSame(['active', 'প্যাকিং', null], [$job->refresh()->state, $this->at($job), $job->ready_on]);
        $last = (string) JobSteps::current(JobSteps::of($job))->getKey();
        $this->post(route('panel.press_steps.back', $job), ['step' => $last])->assertSessionHasNoErrors();
        $this->post(route('panel.press_steps.back', $job), ['step' => $last])->assertSessionHas('error');
        $this->assertSame('কাটিং', $this->at($job));
    }

    public function test_back_before_the_first_step_and_the_plain_buttons_keep_the_steps_right(): void
    {
        Steps::takeUsual($this->press);
        $job = $this->job();
        Jobs::move($job, 'active');
        $this->assertSame('ডিজাইন', $this->at($job));
        JobSteps::back($job, (string) JobSteps::current(JobSteps::of($job))->getKey());
        $this->assertSame(['planned', 7, 0], [$job->refresh()->state, JobSteps::of($job)->count(), JobSteps::of($job)->whereNotNull('started_at')->count()]);
        // Ready without the steps: they stay open, and back at work it goes on where it was.
        $this->step(JobSteps::begin($job));
        Jobs::move($job, 'ready');
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('লেখা হয়নি');
        Jobs::move($job, 'active');
        $this->assertSame('প্রুফ', $this->at($job));
        // Called off and taken up again: what was done stays done.
        Jobs::move($job, 'cancelled', 'কাস্টমার চান না');
        Jobs::move($job, 'planned');
        JobSteps::begin($job);
        $this->assertSame('প্রুফ', $this->at($job));
    }

    public function test_without_the_customers_yes_it_asks_or_refuses(): void
    {
        Steps::takeUsual($this->press);
        $job = JobSteps::begin($this->job());
        $this->step($job);
        // "ask" is where a press starts: plates need a reason, on the page of the job.
        $step = (string) JobSteps::current(JobSteps::of($job))->getKey();
        $this->post(route('panel.press_steps.done', $job), ['step' => $step, 'board' => '1'])->assertSessionHasErrors('no_proof')->assertRedirect(route('panel.press_jobs.show', $job).'#steps');
        $this->assertSame('প্রুফ', $this->at($job));
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('সম্মতি ছাড়া শুরুর কারণ');
        $this->post(route('panel.press_jobs.move', $job), ['to' => 'ready'])->assertSessionHasErrors('no_proof');
        $this->post(route('panel.press_steps.done', $job), ['step' => $step, 'no_proof' => 'ফোনে বলেছেন'])->assertSessionHasNoErrors();
        $this->assertSame(['প্লেট', 'ফোনে বলেছেন'], [$this->at($job), JobSteps::current(JobSteps::of($job))->start_note]);
        // The reason holds for the printing too.
        $this->step($job);
        $this->assertSame('ছাপা', $this->at($job));

        $strict = JobSteps::begin($this->job());
        PressSettings::save($this->press, ['proof_check' => 'refuse']);
        $this->step($strict);
        $this->refused('proof_refused', fn () => $this->step($strict, ['no_proof' => 'তবু']));
        $this->get(route('panel.press_jobs.show', $strict))->assertOk()->assertSee('পরের ধাপ শুরু করা যাবে না')->assertDontSee('শেষ, পরের ধাপ');
        PressSettings::save($this->press, ['proof_check' => 'off']);
        $this->step($strict);
        $this->assertSame('প্লেট', $this->at($strict));
    }

    public function test_the_steps_of_one_job_alone(): void
    {
        Steps::takeUsual($this->press);
        $job = $this->job();
        $list = Steps::of($this->press);
        $row = fn (int $i, array $more = []) => $more + ['step_id' => (string) $list[$i]->getKey(), 'name' => $list[$i]->name, 'order' => (string) ($i + 1), 'keep' => '1'];
        $this->get(route('panel.press_steps.job', $job))->assertOk()->assertSee('value="ল্যামিনেশন বা বাঁধাই"', false);
        $this->put(route('panel.press_steps.job.save', $job), ['steps' => [$row(0), $row(1, ['keep' => '']), $row(3, ['order' => '২', 'needs_proof' => '1']), ['name' => 'ভাঁজ', 'order' => '৩', 'keep' => '1'], ['name' => '', 'keep' => '1']]])->assertSessionHasNoErrors();
        $this->assertSame([['ডিজাইন', 1], ['ছাপা', 2], ['ভাঁজ', 3]], JobSteps::of($job)->map(fn ($s) => [$s->name, $s->sort])->all());
        JobSteps::begin($job);
        $this->step($job, ['no_proof' => 'জরুরি']);
        // Done and begun ones stay whatever is sent; the rest changes places.
        $rows = JobSteps::of($job);
        JobSteps::arrange($job, [['id' => (string) $rows[0]->getKey(), 'name' => 'অন্য', 'order' => 9, 'keep' => false, 'needs_proof' => false], ['id' => (string) $rows[2]->getKey(), 'name' => 'ভাঁজ করা', 'order' => 5, 'keep' => true, 'needs_proof' => false], ['id' => null, 'name' => 'কাটিং', 'order' => 4, 'keep' => true, 'needs_proof' => false]]);
        $this->assertSame(['ডিজাইন', 'ছাপা', 'কাটিং', 'ভাঁজ করা'], JobSteps::of($job)->pluck('name')->all());
        // The list of the press and other jobs do not change.
        $this->assertCount(7, Steps::of($this->press));
        $empty = $this->job();
        $this->refused('steps_none', fn () => JobSteps::arrange($empty, []));
        $this->refused('steps_many', fn () => JobSteps::arrange($empty, array_fill(0, 21, ['id' => null, 'name' => 'ক', 'order' => null, 'keep' => true, 'needs_proof' => false])));
        Jobs::move($empty, 'ready');
        $this->refused('state', fn () => JobSteps::arrange($empty, [['id' => null, 'name' => 'ক', 'order' => 1, 'keep' => true, 'needs_proof' => false]]));
    }

    public function test_jobs_without_steps_go_on_as_before(): void
    {
        $old = $this->job(['name' => 'পুরোনো কাজ']);
        Jobs::move($old, 'active');
        $this->assertCount(0, JobSteps::of($old));
        $this->get(route('panel.press_steps.index'))->assertOk()->assertSee('পুরোনো কাজ')->assertSee('ধাপ ছাড়া চলছে');
        Steps::takeUsual($this->press);
        $this->get(route('panel.press_jobs.show', $old))->assertOk()->assertSee('এই কাজে ধাপ দিন')->assertSee('কাজ তৈরি');
        $this->post(route('panel.press_jobs.move', $old), ['to' => 'ready'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $old->refresh()->state);
        // Given steps in the middle, the first one is in hand at once.
        Jobs::move($old, 'active');
        JobSteps::arrange($old, [['id' => null, 'name' => 'ছাপা', 'order' => 1, 'keep' => true, 'needs_proof' => false]]);
        $this->assertNotNull(JobSteps::current(JobSteps::of($old))->started_at);
        // A step of a list for other work is not given.
        PressStep::query()->update(['kinds' => json_encode(['book'])]);
        $card = $this->job(['kind' => 'card']);
        Jobs::move($card, 'active');
        $this->assertCount(0, JobSteps::of($card));
    }

    public function test_the_board_shows_no_price_and_can_show_one_step(): void
    {
        Steps::takeUsual($this->press);
        $begun = fn (array $more) => JobSteps::begin($this->job($more));
        $begun(['name' => 'পরেরটা', 'due_on' => '2026-12-29']);
        $begun(['name' => 'জরুরিটা', 'due_on' => '2026-12-30', 'urgent' => true]);
        $begun(['name' => 'দেরিরটা', 'due_on' => '2026-12-23', 'due_time' => '09:00']);
        $this->job(['name' => 'শুরু হয়নি']);
        $other = $this->step($begun(['name' => 'প্রুফেরটা', 'colours' => '৪+৪']));
        [$design, $proof] = Steps::of($this->press)->take(2)->map(fn ($s) => (string) $s->getKey())->all();
        $board = StepBoard::of($this->press);
        $this->assertSame(['দেরিরটা', 'জরুরিটা', 'পরেরটা'], $board[$design]['jobs']->pluck('name')->all());
        $html = $this->get(route('panel.press_steps.index'))->assertOk()->assertSeeInOrder(['শুরু হয়নি', 'দেরিরটা', 'জরুরিটা', 'প্রুফেরটা'])->assertSee('৪+৪')->getContent();
        foreach (['৫,৯৩৯', '5939', '1711000461', '৳'] as $not) {
            $this->assertStringNotContainsString($not, $html);
        }
        $this->get(route('panel.press_steps.index', ['step' => $proof]))->assertOk()->assertSee('প্রুফেরটা')->assertDontSee('দেরিরটা');
        $step = (string) JobSteps::current(JobSteps::of($other))->getKey();
        $this->post(route('panel.press_steps.done', $other), ['step' => $step, 'board' => '1', 'at' => $proof, 'no_proof' => 'ফোনে'])->assertRedirect(route('panel.press_steps.index', ['step' => $proof]));

        DB::enableQueryLog();
        $this->get(route('panel.press_steps.index'));
        $n = count(DB::getQueryLog());
        foreach (range(1, 5) as $i) {
            $begun([]);
        }
        DB::flushQueryLog();
        $this->get(route('panel.press_steps.index'));
        $this->assertLessThanOrEqual($n + 1, count(DB::getQueryLog()));
    }

    public function test_the_rules_and_who_may_do_what(): void
    {
        Steps::takeUsual($this->press);
        $job = $this->job();
        $good = ['proof_check' => 'refuse', 'proof_late_days' => '৩', 'advance' => '৫০', 'advance_warn' => '1', 'delivery_late_days' => '২'];
        $this->put(route('panel.press_steps.settings.save'), ['advance' => ''] + $good)->assertSessionHasErrors('advance_warn');
        $this->put(route('panel.press_steps.settings.save'), $good)->assertSessionHasNoErrors();
        $set = PressSettings::of($this->press->fresh());
        $this->assertSame(['refuse', 3, 5000, true, false, 2], [$set['proof_check'], $set['proof_late_days'], $set['advance_bp'], $set['advance_warn'], $set['ask_due'], $set['delivery_late_days']]);

        $this->asPressStaff('data_entry');
        $this->get(route('panel.press_steps.index'))->assertOk()->assertSee('কাজ শুরু');
        $this->get(route('panel.press_steps.settings'))->assertForbidden();
        $this->post(route('panel.press_steps.usual'))->assertForbidden();
        $this->asPressStaff('viewer');
        $this->get(route('panel.press_steps.index'))->assertOk()->assertDontSee('কাজ শুরু');
        $this->post(route('panel.press_steps.begin', $job))->assertForbidden();
        $this->get(route('panel.press_steps.job', $job))->assertForbidden();

        // Another press finds neither the job nor the step.
        $this->signInOwner('printing');
        $this->post(route('panel.press_steps.begin', $job))->assertNotFound();
        $this->put(route('panel.press_steps.job.save', $job), ['steps' => [['name' => 'ক', 'keep' => '1']]])->assertNotFound();
        $this->get(route('panel.press_steps.edit', PressStep::query()->withoutGlobalScopes()->first()))->assertNotFound();
        $this->get(route('panel.press_steps.index'))->assertOk()->assertDontSee('ভর্তি লিফলেট');
        $this->assertSame([PressJob::PLANNED, 0], [$job->fresh()?->state ?? PressJob::query()->withoutGlobalScopes()->find($job->getKey())->state, PressJobStep::query()->withoutGlobalScopes()->count()]);
    }

    public function test_the_pages_in_english_have_their_words(): void
    {
        $this->withSession(['locale' => 'en']);
        $this->words(route('panel.press_steps.index'));
        Steps::takeUsual($this->press);
        [$new, $running, $asked] = [$this->job(), JobSteps::begin($this->job()), $this->step(JobSteps::begin($this->job()))];

        foreach ([route('panel.press_steps.index'), route('panel.press_steps.list'), route('panel.press_steps.create'), route('panel.press_steps.edit', Steps::of($this->press)->first()), route('panel.press_steps.settings'), route('panel.press_steps.job', $new), route('panel.press_steps.job', $running), route('panel.press_jobs.show', $new), route('panel.press_jobs.show', $running), route('panel.press_jobs.show', $asked)] as $url) {
            $this->words($url);
        }
    }
}
