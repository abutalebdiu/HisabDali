<?php

namespace App\Modules\PressJobs\Tests;

use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Modules\PressEstimates\Support\Estimates;
use App\Modules\PressEstimates\Tests\EstimateHelp;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\JobBoard;
use App\Modules\PressJobs\Support\JobMoney;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressJobs\Support\PressDay;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Tests\PressSetup;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationInvoicer;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M46.01 Jobs of a press: where they come from, their steps, their money, the board, the morning notice, the pages. Added by hand (batch 28). */
class PressJobTest extends TestCase
{
    use EstimateHelp;
    use PressSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress();
    }

    /** @return array<string, mixed> */
    private function data(array $more = []): array
    {
        return array_replace(['form_key' => $this->key(), 'party_id' => (string) $this->school->getKey(), 'name' => 'ক্যাশ মেমো', 'kind' => 'memo', 'quantity' => 100, 'due_on' => '2026-12-28', 'size' => '৫.৫ × ৮.৫ ইঞ্চি'], $more);
    }

    private function job(array $more = []): PressJob
    {
        return Jobs::create($this->press, $this->data($more), $this->pressUserId);
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
        } catch (PressException $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_a_job_is_typed_with_bangla_digits_and_walks_its_steps(): void
    {
        $this->get(route('panel.press_jobs.create'))->assertOk();
        $form = ['form_key' => $this->key(), 'customer_name' => 'মায়ের দোয়া স্টোর', 'mobile' => '০১৭১১০০০৪৬৫', 'name' => 'ক্যাশ মেমো', 'kind' => 'memo', 'quantity' => '১০০', 'due_on' => '2026-12-28', 'due_time' => '17:00', 'urgent' => '1', 'price' => '৬,৫০০', 'proof_on' => '2026-12-23', 'proof_by' => 'মালিক নিজে', 'file_place' => 'দোকানের কম্পিউটার'];
        $this->post(route('panel.press_jobs.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.press_jobs.store'), $form)->assertSessionHasNoErrors();
        $job = PressJob::query()->with('operation')->sole();
        $this->assertSame([100, 650000, true, '17:00', 'planned'], [$job->quantity, $job->price_paisa, $job->urgent, $job->due_time, $job->state]);
        $this->assertStringStartsWith('JB-26-', $job->code());
        $this->assertSame([Operation::PRESS_JOB, '2026-12-28', $job->party_id], [$job->operation->operation_type, $job->operation->planned_end_on->toDateString(), $job->operation->party_id]);
        $this->assertSame('+8801711000465', Party::query()->findOrFail($job->party_id)->mobile);
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('বিকাল ৫:০০')->assertSee('৳৬,৫০০.০০')->assertSee('মালিক নিজে রাজি হয়েছেন')->assertDontSee('1711000465');

        $this->post(route('panel.press_jobs.move', $job), ['to' => 'active'])->assertSessionHasNoErrors();
        $this->pressClock('2026-12-27 10:00');
        Jobs::move($job, 'ready');
        Jobs::move($job, 'delivered');
        $this->assertSame(['2026-12-23', '2026-12-27', '2026-12-27'], [$job->started_on->toDateString(), $job->ready_on->toDateString(), $job->delivered_on->toDateString()]);
        $this->assertSame('delivered', $job->operation->refresh()->status);
        $this->refused('state', fn () => Jobs::change($job, $this->data()));
        $this->refused('state', fn () => Jobs::move($job, 'planned'));
        // One step back: it was not handed over after all.
        Jobs::move($job, 'ready');
        $this->assertSame([null, '2026-12-27'], [$job->delivered_on, $job->ready_on->toDateString()]);
        Jobs::move($job, 'active');
        $this->assertNull($job->ready_on);
        $this->refused('reason', fn () => Jobs::move($job, 'cancelled', '  '));
        Jobs::move($job, 'cancelled', 'কাস্টমার চান না');
        $this->assertSame(['cancelled', 'কাস্টমার চান না'], [$job->operation->refresh()->status, $job->cancel_reason]);
        Jobs::move($job, 'planned');
        $this->assertSame([null, null, null], [$job->cancelled_on, $job->cancel_reason, $job->started_on]);
    }

    public function test_what_is_refused(): void
    {
        $this->post(route('panel.press_jobs.store'), [])->assertSessionHasErrors(['form_key', 'name', 'kind', 'quantity', 'due_on']);
        $this->refused('due_past', fn () => $this->job(['due_on' => '2026-12-22']));
        $this->refused('due_far', fn () => $this->job(['due_on' => '2028-12-22']));
        $this->refused('proof_future', fn () => $this->job(['proof_on' => '2026-12-24']));
        $this->refused('name', fn () => $this->job(['party_id' => null]));
        $this->refused('mobile_other', fn () => $this->job(['party_id' => null, 'customer_name' => 'অন্য', 'mobile' => '+8801711000461']));
        // A name alone is enough for a job, but makes no account.
        $this->assertNull($this->job(['party_id' => null, 'customer_name' => 'করিম'])->party_id);
        // A day that is over by now stays when something else is changed.
        $job = $this->job();
        $this->pressClock('2026-12-30 10:00');
        Jobs::change($job, ['quantity' => 200] + $this->data());
        $this->assertSame([200, true], [$job->quantity, $job->isLate()]);
    }

    public function test_from_an_estimate_by_a_quotation_to_the_money(): void
    {
        $estimate = $this->estimate();
        $q = Estimates::quote($this->press, $estimate, [0], [], $this->pressUserId);
        $data = $this->data(['quotation_id' => (string) $q->getKey(), 'quotation_line' => 1, 'price_paisa' => 5, 'party_id' => null]);
        // Not before the customer has agreed.
        $this->refused('not_agreed', fn () => Jobs::create($this->press, $data, $this->pressUserId));
        $this->refused('not_agreed', fn () => $this->job(['estimate_id' => (string) $estimate->getKey(), 'estimate_option' => 0]));
        $this->get(route('panel.press_jobs.create', ['quotation' => $q->getKey(), 'line' => 1]))->assertRedirect(route('panel.quotations.show', $q));
        Quotations::order($this->press, $q, $this->pressUserId);
        $this->get(route('panel.quotations.show', $q))->assertOk()->assertSee('কাজের অর্ডার বানান');
        $this->get(route('panel.press_jobs.create', ['quotation' => $q->getKey(), 'line' => 1]))->assertOk()->assertSee('value="ভর্তি লিফলেট"', false)->assertSee('value="১০০০"', false)->assertSee('৳৫,৯৩৯.০০')->assertDontSee('name="price"', false);
        $job = Jobs::create($this->press, $data, $this->pressUserId);
        // The price and the customer are those of the quotation, whatever is sent; pressed twice it is one job.
        $this->assertSame([593900, (string) $this->school->getKey(), (string) $estimate->getKey(), 0], [$job->price_paisa, $job->party_id, $job->estimate_id, $job->estimate_option]);
        $this->assertSame($job->getKey(), Jobs::create($this->press, ['form_key' => $this->key()] + $data, $this->pressUserId)->getKey());
        $this->get(route('panel.press_jobs.create', ['quotation' => $q->getKey(), 'line' => 1]))->assertRedirect(route('panel.press_jobs.show', $job));

        QuotationInvoicer::advance($this->press, $q->fresh(), ['voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->pressCash, 'amount' => '2000']]], $this->pressUserId);
        $this->assertSame(['agreed' => 593900, 'billed' => 0, 'paid' => 200000, 'due' => 0, 'to_bill' => 593900, 'advance' => 200000], JobMoney::of($q->fresh()));
        $line = $q->fresh()->lines[0];
        $sale = QuotationInvoicer::invoice($this->press, $q->fresh(), ['voucher_date' => '2026-12-23', 'lines' => [(string) $line->getKey() => ['qty' => (string) $line->qty]], 'payments' => [['account_id' => $this->pressCash, 'amount' => '1000']]], $this->pressUserId);
        $this->assertSame(['agreed' => 593900, 'billed' => 593900, 'paid' => 300000, 'due' => 293900, 'to_bill' => 0, 'advance' => 0], JobMoney::of($q->fresh()));
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('৳২,৯৩৯.০০')->assertSee('৳৩,০০০.০০');
        SalesService::createCollection($this->press, ['party_id' => (string) $this->school->getKey(), 'voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->pressCash, 'amount' => '2939']]], $this->pressUserId);
        $this->assertSame([593900, 0], array_values(array_intersect_key(JobMoney::of($q->fresh()), ['paid' => 1, 'due' => 1])));
        // Billed: the bill goes first.
        $this->refused('billed', fn () => Jobs::move($job, 'cancelled', 'ভুল'));
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'sale')->where('id', $sale->getKey())->count());
        // The customer of a quotation is not changed here, nor the price.
        Jobs::change($job, $this->data(['party_id' => null, 'customer_name' => 'অন্য কেউ', 'price_paisa' => 1]));
        $this->assertSame([(string) $this->school->getKey(), 593900], [$job->party_id, $job->price_paisa]);
    }

    public function test_a_job_without_a_quotation_gets_one_in_one_press(): void
    {
        $job = $this->job(['party_id' => null, 'customer_name' => 'করিম', 'price_paisa' => null]);
        $this->post(route('panel.press_jobs.quote', $job))->assertSessionHas('error');
        Jobs::change($job, $this->data(['party_id' => null, 'customer_name' => 'করিম', 'price_paisa' => 650000]));
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('অগ্রিম ও বিলের জন্য অর্ডার বানান');
        $this->post(route('panel.press_jobs.quote', $job))->assertSessionHasNoErrors()->assertRedirect(route('panel.press_jobs.show', $job));
        $this->post(route('panel.press_jobs.quote', $job));
        $q = Quotation::query()->with('lines')->sole();
        // Ordered at once, and করিম is a customer now.
        $this->assertSame([Quotation::ORDERED, 650000, '100.000', 6500, $q->party_id], [$q->status, $q->total_paisa, $q->lines[0]->qty, $q->lines[0]->rate_paisa, $job->refresh()->party_id]);
        $this->assertTrue($q->canTakeAdvance());
        $this->get(route('panel.quotations.show', $q))->assertOk()->assertSee(route('panel.press_jobs.show', $job), false)->assertDontSee('press_jobs/create', false);
        // The quotation cancelled, the job lives on and can have another one.
        Quotations::cancel($q, 'ভুল হয়েছে', $this->pressUserId);
        $this->assertNull($job->fresh()->liveQuotation());
        Jobs::quote($job, $this->pressUserId, false);
        $this->assertSame(2, Quotation::query()->count());
    }

    public function test_straight_from_an_estimate_and_like_an_old_one(): void
    {
        $estimate = $this->estimate();
        $this->get(route('panel.press_estimates.show', $estimate))->assertOk()->assertSee('২০০০টা-র কাজের অর্ডার বানান');
        $this->get(route('panel.press_jobs.create', ['estimate' => $estimate->getKey(), 'option' => 1]))->assertOk()->assertSee('value="২০০০"', false)->assertSee('value="৮২৭৮"', false);
        $job = $this->job(['estimate_id' => (string) $estimate->getKey(), 'estimate_option' => 1, 'price_paisa' => 827800]);
        // Now the estimate stands behind a job: not changed, not deleted, no quotation beside the one of the job.
        $this->refused('has_job', fn () => Estimates::delete($estimate));
        $this->refused('has_job', fn () => Estimates::quote($this->press, $estimate, [0], [], $this->pressUserId));
        $this->get(route('panel.press_estimates.show', $estimate))->assertOk()->assertSee($job->number());
        $this->get(route('panel.press_jobs.create', ['like' => $job->getKey()]))->assertOk()->assertSee('value="ক্যাশ মেমো"', false)->assertSee('কাজ ১ থেকে নেওয়া');
        $this->refused('option', fn () => $this->job(['estimate_id' => (string) $estimate->getKey(), 'estimate_option' => 5]));
    }

    public function test_two_lines_are_two_jobs_and_a_cancelled_one_makes_room(): void
    {
        $q = Estimates::quote($this->press, $this->estimate(), [0, 1], [], $this->pressUserId);
        Quotations::accept($q, $this->pressUserId);
        $of = fn (int $line) => $this->job(['quotation_id' => (string) $q->getKey(), 'quotation_line' => $line]);
        [$one, $two] = [$of(1), $of(2)];
        $this->assertSame([593900, 827800], [$one->price_paisa, $two->price_paisa]);
        $this->refused('line', fn () => $of(3));
        Jobs::move($one, 'cancelled', 'ভুল');
        $again = $of(1);
        $this->assertNotSame($one->getKey(), $again->getKey());
        // Taken up again, the first one no longer belongs to the line.
        Jobs::move($one, 'planned');
        $this->assertNull($one->refresh()->quotation_id);
        $this->get(route('panel.press_jobs.show', $two))->assertOk()->assertSee('আরও ১ টা কাজ আছে');
    }

    public function test_the_board_and_the_lists(): void
    {
        $this->job(['name' => 'আজকেরটা', 'due_on' => '2026-12-23', 'due_time' => '18:00']);
        $this->job(['name' => 'সকালেরটা', 'due_on' => '2026-12-23', 'due_time' => '09:00']);
        $this->job(['name' => 'কালকেরটা', 'due_on' => '2026-12-24']);
        $this->job(['name' => 'পরেরটা', 'due_on' => '2026-12-29']);
        $urgent = $this->job(['name' => 'জরুরিটা', 'due_on' => '2026-12-29', 'urgent' => true]);
        $ready = $this->job(['name' => 'তৈরিটা', 'due_on' => '2026-12-23']);
        Jobs::move($ready, 'ready');
        $this->assertSame(['late' => ['সকালেরটা'], 'today' => ['আজকেরটা'], 'tomorrow' => ['কালকেরটা'], 'later' => ['জরুরিটা', 'পরেরটা'], 'ready' => ['তৈরিটা']], array_map(fn ($rows) => $rows->pluck('name')->all(), JobBoard::of($this->press)));
        $this->get(route('panel.press_jobs.index'))->assertOk()->assertSeeInOrder(['সময় পেরিয়েছে', 'সকালেরটা', 'আজ দিতে হবে', 'আজকেরটা', 'আগামীকাল']);
        $this->get(route('panel.press_jobs.index', ['q' => $urgent->code()]))->assertOk()->assertSee('জরুরিটা')->assertDontSee('কালকেরটা');
        $this->get(route('panel.press_jobs.index', ['q' => '৩']))->assertSee('কালকেরটা')->assertDontSee('পরেরটা');
        $this->get(route('panel.press_jobs.index', ['party' => $this->school->getKey()]))->assertOk()->assertSee('পরেরটা');
        $this->get(route('panel.press_jobs.index', ['tab' => 'delivered']))->assertOk()->assertDontSee('পরেরটা');

        DB::enableQueryLog();
        $this->get(route('panel.press_jobs.index'));
        $n = count(DB::getQueryLog());
        foreach (range(1, 6) as $i) {
            $this->job();
        }
        DB::flushQueryLog();
        $this->get(route('panel.press_jobs.index'));
        $this->assertLessThanOrEqual($n + 1, count(DB::getQueryLog()));
    }

    public function test_the_job_card_has_the_work_and_no_money_and_no_mobile(): void
    {
        $estimate = $this->estimate();
        $job = $this->job(['estimate_id' => (string) $estimate->getKey(), 'estimate_option' => 0, 'quantity' => 1000, 'name' => 'ভর্তি লিফলেট', 'price_paisa' => 593900, 'file_place' => 'ড্রাইভ', 'paper' => 'অফসেট ৮০ জিএসএম']);
        $html = $this->get(route('panel.press_jobs.card', $job))->assertOk()->assertSee('জব কার্ড')->assertSee('ড্রাইভ')->assertSee('১৫৫')->assertSee('২৩ × ১৮')->getContent();
        foreach (['৫,৯৩৯', '৫৯৩৯', '4,751', '৪,৭৫১', '1711000461', '১৭১১০০০৪৬১'] as $not) {
            $this->assertStringNotContainsString($not, $html);
        }
    }

    public function test_the_morning_notice_comes_once_and_without_names(): void
    {
        $this->job(['due_on' => '2026-12-24', 'name' => 'গোপন কাজ']);
        $late = $this->job(['due_on' => '2026-12-23']);
        $this->pressClock('2026-12-24 06:30');
        $this->assertSame(0, PressDay::run());
        $this->pressClock('2026-12-24 07:09');
        $this->assertSame([1, 0], [PressDay::run(), PressDay::run()]);
        $note = DB::table('notifications')->where('type', 'press.day')->where('channel', 'in_app')->sole();
        $this->assertStringContainsString('১ টা কাজ', json_encode(json_decode((string) json_encode($note)), JSON_UNESCAPED_UNICODE) ?: '');
        $this->assertStringNotContainsString('গোপন', json_encode($note, JSON_UNESCAPED_UNICODE) ?: '');
        // Ready is not late, and nobody is told who does not want it.
        Jobs::move($late, 'ready');
        PressSettings::save($this->press, ['day_notice' => false]);
        $this->pressClock('2026-12-25 07:09');
        $this->assertSame(0, PressDay::run());
    }

    public function test_who_may_do_what_and_never_in_another_press(): void
    {
        $job = $this->job(['price_paisa' => 650000]);
        $this->asPressStaff('data_entry');
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertDontSee('কাজ শুরু হয়েছে');
        $this->post(route('panel.press_jobs.move', $job), ['to' => 'active'])->assertForbidden();
        $this->get(route('panel.press_jobs.edit', $job))->assertForbidden();
        $this->post(route('panel.press_jobs.store'), array_diff_key($this->data(), ['price_paisa' => 1]))->assertSessionHasNoErrors();
        $this->asPressStaff('manager');
        $this->post(route('panel.press_jobs.move', $job), ['to' => 'active'])->assertSessionHasNoErrors();
        $this->put(route('panel.press_jobs.update', $job), ['name' => 'ক্যাশ মেমো বড়', 'price' => '৭০০০', 'quantity' => '১২০'] + array_diff_key($this->data(), ['form_key' => 1]))->assertSessionHasNoErrors();
        $this->assertSame([700000, 120, 'active'], [$job->refresh()->price_paisa, $job->quantity, $job->state]);

        $this->signInOwner('printing');
        $this->get(route('panel.press_jobs.show', $job))->assertNotFound();
        $this->get(route('panel.press_jobs.card', $job))->assertNotFound();
        $this->post(route('panel.press_jobs.move', $job), ['to' => 'ready'])->assertNotFound();
        $this->get(route('panel.press_jobs.create', ['like' => $job->getKey()]))->assertOk()->assertDontSee('ক্যাশ মেমো বড়');
        $this->get(route('panel.press_jobs.index', ['party' => $this->school->getKey()]))->assertOk()->assertDontSee('ক্যাশ মেমো বড়');
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $job = $this->job(['price_paisa' => 650000]);
        $other = $this->job(['price_paisa' => 100]);
        Jobs::quote($other, $this->pressUserId, true);
        $this->withSession(['locale' => 'en']);

        foreach ([route('panel.press_jobs.index'), route('panel.press_jobs.index', ['tab' => 'cancelled']), route('panel.press_jobs.create'), route('panel.press_jobs.show', $job), route('panel.press_jobs.show', $other), route('panel.press_jobs.edit', $job), route('panel.press_jobs.card', $job), route('panel.quotations.show', $other->quotation_id)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/press_(rates|estimates|jobs)\.[a-z]/', (string) preg_replace('/(name|href|action)="[^"]*"/', '', $html), $url);
            $this->assertDoesNotMatchRegularExpression('/@(if|else|end|allowed|foreach|include|unless|php|error|class)/', $html, $url);
        }
    }
}
