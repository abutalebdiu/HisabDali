<?php

namespace App\Modules\PressJobs\Tests;

use App\Models\Voucher;
use App\Modules\PressEstimates\Support\Estimates;
use App\Modules\PressEstimates\Tests\EstimateHelp;
use App\Modules\PressJobs\Support\JobAdvance;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Tests\PressSetup;
use App\Modules\PressSteps\Support\JobSteps;
use App\Modules\PressSteps\Tests\WorkHelp;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\Quotations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M46.03 The advance of a job: agreed, received on its own page by the way of the quotation, and asked about when work starts. Added by hand (batch 29). */
class JobAdvanceTest extends TestCase
{
    use EstimateHelp;
    use PressSetup;
    use RefreshDatabase;
    use WorkHelp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress();
    }

    /** @return array<string, mixed> */
    private function form(string $amount): array
    {
        return ['_idempotency_key' => (string) Str::uuid7(), 'voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->pressCash, 'amount' => $amount]]];
    }

    public function test_what_is_agreed_comes_and_is_missing(): void
    {
        $job = $this->job();
        $this->assertNull(JobAdvance::of($this->press, $job)['agreed']);
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('কত অগ্রিম, তা ঠিক করা নেই');
        // A third of 5,939 is 1,979.67: up to the next taka.
        PressSettings::save($this->press, ['advance_bp' => 3333]);
        $this->assertSame([198000, false], [JobAdvance::of($this->press->fresh(), $job)['agreed'], JobAdvance::of($this->press->fresh(), $job)['own']]);
        $this->put(route('panel.press_jobs.advance.agree', $job), ['advance' => '৩,০০০'])->assertSessionHasNoErrors();
        $this->put(route('panel.press_jobs.advance.agree', $job), ['advance' => '6000'])->assertSessionHasErrors('advance');
        $this->assertSame([300000, 300000], [$job->refresh()->advance_paisa, JobAdvance::of($this->press, $job)['missing']]);

        // One press: the quotation, the order and the money. The page in between takes the message of the refused sum away.
        $this->get(route('panel.press_jobs.show', $job));
        $form = $this->form('২,০০০');
        $this->post(route('panel.press_jobs.advance', $job), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.press_jobs.show', $job).'#money');
        $this->post(route('panel.press_jobs.advance', $job), $form)->assertSessionHasNoErrors();
        $q = Quotation::query()->sole();
        $this->assertSame([Quotation::ORDERED, 1], [$q->status, Voucher::query()->where('voucher_type', 'collection')->count()]);
        $now = JobAdvance::of($this->press, $job->refresh());
        $this->assertSame([200000, 100000, 1], [$now['came'], $now['missing'], $now['papers']->count()]);
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee(route('panel.collections.show', $now['papers'][0]->voucher_id), false)->assertSee('value="১০০০"', false);
        $this->post(route('panel.press_jobs.advance', $job), $this->form('1000'))->assertSessionHasNoErrors();
        $this->assertSame(0, JobAdvance::of($this->press, $job->refresh())['missing']);
        $this->post(route('panel.press_jobs.advance', $job), $this->form(''))->assertSessionHasErrors('payments');
        // 0 = none for this job; empty = the percent again.
        $this->put(route('panel.press_jobs.advance.agree', $job), ['advance' => '0']);
        $this->assertSame(0, JobAdvance::of($this->press, $job->refresh())['agreed']);
        $this->put(route('panel.press_jobs.advance.agree', $job), ['advance' => '']);
        $this->assertSame(198000, JobAdvance::of($this->press->fresh(), $job->refresh())['agreed']);
    }

    public function test_jobs_of_one_quotation_are_reckoned_together(): void
    {
        PressSettings::save($this->press, ['advance_bp' => 5000]);
        $q = Estimates::quote($this->press, $this->estimate(), [0, 1], [], $this->pressUserId);
        Quotations::accept($q, $this->pressUserId);
        $of = fn (int $line) => $this->job(['quotation_id' => (string) $q->getKey(), 'quotation_line' => $line]);
        [$one, $two] = [$of(1), $of(2)];
        // Agreed to, but no order yet: that is made with the money.
        $this->post(route('panel.press_jobs.advance', $one), $this->form('1000'))->assertSessionHasNoErrors();
        $this->assertSame(Quotation::ORDERED, $q->fresh()->status);
        foreach ([$one, $two] as $job) {
            $now = JobAdvance::of($this->press, $job->refresh());
            $this->assertSame([297000 + 413900, 100000, 1], [$now['agreed'], $now['came'], $now['shared']]);
        }
    }

    public function test_work_that_starts_without_it_is_asked_about_when_the_press_wants_that(): void
    {
        PressSettings::save($this->press, ['advance_bp' => 5000]);
        $quiet = $this->job();
        JobSteps::begin($quiet);
        $this->assertSame('active', $quiet->refresh()->state);
        PressSettings::save($this->press, ['advance_warn' => true]);
        $job = $this->job();
        $this->post(route('panel.press_jobs.move', $job), ['to' => 'active'])->assertSessionHasErrors('no_advance');
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('ঠিক করা অগ্রিম এখনো পুরো আসেনি');
        $this->post(route('panel.press_jobs.move', $job), ['to' => 'active', 'no_advance' => '1'])->assertSessionHasNoErrors();
        $paid = $this->job();
        JobAdvance::take($this->press, $paid, ['voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->pressCash, 'amount' => '2970']]], $this->pressUserId);
        $this->post(route('panel.press_jobs.move', $paid), ['to' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame(['active', 'active'], [$job->refresh()->state, $paid->refresh()->state]);
    }

    public function test_who_may_take_it_and_when_it_cannot_be_taken(): void
    {
        $none = $this->job(['price_paisa' => null]);
        $this->get(route('panel.press_jobs.show', $none))->assertOk()->assertDontSee('কত টাকা দিলেন');
        $this->post(route('panel.press_jobs.advance', $none), $this->form('100'))->assertForbidden();
        $job = $this->job();
        Jobs::move($job, 'cancelled', 'ভুল');
        $this->post(route('panel.press_jobs.advance', $job), $this->form('100'))->assertForbidden();
        $open = $this->job();
        $this->asPressStaff('viewer');
        $this->post(route('panel.press_jobs.advance', $open), $this->form('100'))->assertForbidden();
        $this->put(route('panel.press_jobs.advance.agree', $open), ['advance' => '5'])->assertForbidden();
        $this->signInOwner('printing');
        $this->post(route('panel.press_jobs.advance', $open), $this->form('100'))->assertNotFound();
        $this->assertSame(0, Voucher::query()->withoutGlobalScopes()->where('voucher_type', 'collection')->count());
    }

    public function test_english(): void
    {
        PressSettings::save($this->press, ['advance_bp' => 5000, 'advance_warn' => true]);
        $job = $this->job();
        $paid = $this->job();
        JobAdvance::take($this->press, $paid, ['voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->pressCash, 'amount' => '500']]], $this->pressUserId);
        $this->withSession(['locale' => 'en']);
        $this->words(route('panel.press_jobs.show', $job));
        $this->words(route('panel.press_jobs.show', $paid));
    }
}
