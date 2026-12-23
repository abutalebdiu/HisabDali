<?php

namespace App\Modules\PressProofs\Tests;

use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressJobs\Support\PressDay;
use App\Modules\PressProofs\Models\PressProof;
use App\Modules\PressProofs\Support\Proofs;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Tests\PressSetup;
use App\Modules\PressSteps\Support\JobSteps;
use App\Modules\PressSteps\Support\Steps;
use App\Modules\PressSteps\Tests\WorkHelp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M46.03 Proofs, what the customer said, the list of those that wait, and the morning notice. Added by hand (batch 29). */
class PressProofTest extends TestCase
{
    use PressSetup;
    use RefreshDatabase;
    use WorkHelp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress(false);
    }

    private function proof(PressJob $job, array $more = []): PressProof
    {
        return Proofs::give($job, $more + ['form_key' => $this->key(), 'shown_on' => PressSettings::today(), 'way' => 'whatsapp', 'what' => '১ম সংস্করণ'], $this->pressUserId);
    }

    public function test_a_proof_is_changed_shown_again_and_agreed(): void
    {
        $job = $this->job();
        $form = ['form_key' => $this->key(), 'shown_on' => '2026-12-23', 'way' => 'paper', 'what' => 'সামনের পাতা', 'file_place' => 'দোকানের কম্পিউটার'];
        $this->post(route('panel.press_proofs.store', $job), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.press_proofs.store', $job), $form)->assertSessionHasNoErrors();
        $first = PressProof::query()->sole();
        $this->assertSame([1, 'waiting'], [$first->no, $first->state]);
        $this->post(route('panel.press_proofs.answer', $first), ['state' => 'change', 'answered_on' => '2026-12-23', 'answer' => ''])->assertSessionHasErrors('answer');
        $this->post(route('panel.press_proofs.answer', $first), ['state' => 'change', 'answered_on' => '2026-12-23', 'answer' => 'ফোন নম্বর বদলান'])->assertSessionHasNoErrors();
        $this->assertFalse($job->refresh()->consented());

        $this->pressClock('2026-12-24 10:00');
        $second = $this->proof($job);
        $this->assertSame(2, $second->no);
        $this->post(route('panel.press_proofs.answer', $second), ['state' => 'agreed', 'answered_on' => '2026-12-23', 'answer_by' => 'প্রধান শিক্ষক'])->assertSessionHasErrors('answered_on');
        $this->post(route('panel.press_proofs.answer', $second), ['state' => 'agreed', 'answered_on' => '2026-12-24', 'answer_by' => ''])->assertSessionHasErrors('answer_by');
        $this->post(route('panel.press_proofs.answer', $second), ['state' => 'agreed', 'answered_on' => '2026-12-24', 'answer_by' => 'প্রধান শিক্ষক'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-24', 'প্রধান শিক্ষক'], [$job->refresh()->proof_on->toDateString(), $job->proof_by]);
        $this->refused('proof_answered', fn () => Proofs::answer($second, 'change', ['answered_on' => '2026-12-24', 'answer' => 'আবার'], $this->pressUserId));
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('প্রুফ ২')->assertSee('ফোন নম্বর বদলান')->assertSee('প্রধান শিক্ষক রাজি হয়েছেন');

        // The form of the job no longer writes over it.
        $this->get(route('panel.press_jobs.edit', $job))->assertOk()->assertDontSee('name="proof_on"', false);
        Jobs::change($job, ['name' => 'ভর্তি লিফলেট', 'kind' => 'leaflet', 'quantity' => 1200, 'due_on' => '2026-12-28', 'party_id' => (string) $this->school->getKey()]);
        $this->assertSame('প্রধান শিক্ষক', $job->refresh()->proof_by);

        // Something new shown is a new question; taken back, the earlier yes stands again.
        $third = $this->proof($job, ['what' => 'পেছনের পাতা']);
        $this->assertFalse($job->refresh()->consented());
        $this->post(route('panel.press_proofs.withdraw', $third), ['withdraw_reason' => ''])->assertSessionHasErrors('withdraw_reason');
        $this->post(route('panel.press_proofs.withdraw', $third), ['withdraw_reason' => 'ভুল কাজে লেখা'])->assertSessionHasNoErrors();
        $this->assertTrue($job->refresh()->consented());
        Proofs::withdraw($second, 'ভুল', $this->pressUserId);
        $this->assertSame([null, null], [$job->refresh()->proof_on, $job->proof_by]);
    }

    public function test_the_yes_opens_the_way_to_the_plates(): void
    {
        Steps::takeUsual($this->press);
        PressSettings::save($this->press, ['proof_check' => 'refuse']);
        $job = $this->step(JobSteps::begin($this->job()));
        $proof = $this->proof($job);
        $this->refused('proof_refused', fn () => $this->step($job));
        Proofs::answer($proof, 'agreed', ['answered_on' => '2026-12-23', 'answer_by' => 'মালিক'], $this->pressUserId);
        $this->step($job);
        $this->assertSame('প্লেট', $this->at($job));
    }

    public function test_the_list_of_those_that_wait_and_words_to_send(): void
    {
        $job = $this->job();
        $this->proof($job, ['shown_on' => '2026-12-20', 'what' => null]);
        $gone = $this->job(['name' => 'বাতিল কাজ']);
        $this->proof($gone);
        Jobs::move($gone, 'cancelled', 'কাস্টমার চান না');
        $html = $this->get(route('panel.press_proofs.index'))->assertOk()->assertSee('৩ দিন ধরে উত্তরের অপেক্ষায়')->assertSee('আপনার "ভর্তি লিফলেট" কাজের ১ নম্বর প্রুফ ২০-১২-২০২৬ তারিখে WhatsApp-এ পাঠানো হয়েছে')->assertDontSee('বাতিল কাজ')->getContent();
        $this->assertStringNotContainsString('1711000461', $html);
        Proofs::answer(PressProof::query()->where('job_id', $job->getKey())->sole(), 'change', ['answered_on' => '2026-12-23', 'answer' => 'রং বদলান'], $this->pressUserId);
        $this->get(route('panel.press_proofs.index'))->assertOk()->assertDontSee('ভর্তি লিফলেট');
        $this->get(route('panel.press_proofs.index', ['tab' => 'change']))->assertOk()->assertSee('রং বদলান');
        $this->proof($job);
        $this->get(route('panel.press_proofs.index', ['tab' => 'change']))->assertDontSee('রং বদলান');
        $this->refused('state', fn () => $this->proof($gone));
        $this->refused('day_future', fn () => $this->proof($job, ['shown_on' => '2026-12-24']));
    }

    public function test_the_morning_notice_speaks_of_late_proofs_and_jobs_on_the_shelf_in_the_same_line(): void
    {
        $this->proof($this->job(['due_on' => '2027-01-05', 'name' => 'গোপন কাজ']));
        Jobs::move($this->job(['due_on' => '2026-12-24']), 'ready');
        $this->pressClock('2026-12-24 08:09');
        // Today a job goes out; the proof is one day old, which is not late.
        $this->assertSame([1, 0], [PressDay::run(), PressDay::run()]);
        $body = fn () => json_encode(DB::table('notifications')->where('type', 'press.day')->where('channel', 'in_app')->orderByDesc('created_at')->orderByDesc('id')->first(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringNotContainsString('প্রুফের উত্তর', $body());
        $this->pressClock('2026-12-25 08:09');
        $this->assertSame([1, 0], [PressDay::run(), PressDay::run()]);
        $text = $body();
        foreach (['১ টা প্রুফের উত্তর আসেনি', '১ টা তৈরি কাজ এখনো নেওয়া হয়নি'] as $words) {
            $this->assertStringContainsString($words, $text);
        }
        $this->assertStringNotContainsString('গোপন', $text);
        $this->assertSame(2, DB::table('notifications')->where('type', 'press.day')->where('channel', 'in_app')->count());
    }

    public function test_who_may_and_not_in_another_press_and_english(): void
    {
        $job = $this->job();
        $proof = $this->proof($job);
        $agreed = $this->job();
        Proofs::answer($this->proof($agreed), 'agreed', ['answered_on' => '2026-12-23', 'answer_by' => 'Owner'], $this->pressUserId);
        $this->withSession(['locale' => 'en']);
        foreach ([route('panel.press_proofs.index'), route('panel.press_proofs.index', ['tab' => 'change']), route('panel.press_jobs.show', $job), route('panel.press_jobs.show', $agreed), route('panel.press_jobs.edit', $agreed)] as $url) {
            $this->words($url);
        }
        $this->asPressStaff('viewer');
        $this->get(route('panel.press_proofs.index'))->assertOk();
        $this->post(route('panel.press_proofs.withdraw', $proof), ['withdraw_reason' => 'x'])->assertForbidden();
        $this->signInOwner('printing');
        $this->post(route('panel.press_proofs.withdraw', $proof), ['withdraw_reason' => 'x'])->assertNotFound();
        $this->post(route('panel.press_proofs.store', $job), ['form_key' => $this->key(), 'shown_on' => '2026-12-23', 'way' => 'paper'])->assertNotFound();
        $this->get(route('panel.press_proofs.index'))->assertOk()->assertDontSee('ভর্তি লিফলেট');
    }
}
