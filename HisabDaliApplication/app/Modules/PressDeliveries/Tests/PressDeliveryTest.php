<?php

namespace App\Modules\PressDeliveries\Tests;

use App\Modules\PressDeliveries\Models\PressDelivery;
use App\Modules\PressDeliveries\Support\Deliveries;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\JobAdvance;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Tests\PressSetup;
use App\Modules\PressSteps\Tests\WorkHelp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M46.03 Jobs go out whole or in parts, what is asked first, the slip, taking back, the page of the day. Added by hand (batch 29). */
class PressDeliveryTest extends TestCase
{
    use PressSetup;
    use RefreshDatabase;
    use WorkHelp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress(false);
    }

    /** @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return array_replace(['form_key' => $this->key(), 'given_on' => '2026-12-23', 'pieces' => '১০০০', 'way' => 'customer', 'taken_by' => 'রফিক'], $more);
    }

    private function out(PressJob $job, array $more = [], bool $money = false): PressDelivery
    {
        return Deliveries::make($this->press, $job, $this->form($more + ['pieces' => 1000]), $this->pressUserId, $money);
    }

    public function test_in_parts_until_all_is_out(): void
    {
        $job = Jobs::move($this->job(['price_paisa' => null]), 'ready');
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('ডেলিভারি লিখুন')->assertDontSee('কাস্টমারকে দেওয়া হয়েছে');
        $form = $this->form(['pieces' => '৬০০', 'packets' => '৩', 'way' => 'courier', 'courier_no' => 'SC-১২৩', 'place' => 'সাভার']);
        $this->post(route('panel.press_deliveries.store', $job), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.press_deliveries.store', $job), $form)->assertSessionHasNoErrors();
        $one = PressDelivery::query()->sole();
        $this->assertSame([1, 600, 3, 'ready'], [$one->serial, $one->pieces, $one->packets, $job->refresh()->state]);
        $this->assertSame(['given' => 600, 'left' => 400, 'all' => false, 'count' => 1], Deliveries::figures($job));
        // More than is left: a yes first; more are printed as spare.
        $this->post(route('panel.press_deliveries.store', $job), $this->form(['pieces' => '৪৫০']))->assertSessionHasErrors('over_yes');
        $this->followingRedirects()->post(route('panel.press_deliveries.store', $job), $this->form(['pieces' => '৪৫০']))->assertOk()->assertSee('দেওয়া বাকি ছিল ৪০০ টা')->assertSee('অর্ডারের চেয়ে বেশি');
        $this->pressClock('2026-12-26 10:00');
        $this->post(route('panel.press_deliveries.store', $job), $this->form(['pieces' => '৪৫০', 'over_yes' => '1', 'given_on' => '2026-12-24']))->assertSessionHasNoErrors();
        $this->assertSame(['delivered', '2026-12-24', 'delivered'], [$job->refresh()->state, $job->delivered_on->toDateString(), $job->operation->status]);
        $this->refused('state', fn () => $this->out($job));

        // Pieces that are out are taken back as a delivery, not with the plain button.
        $this->post(route('panel.press_jobs.move', $job), ['to' => 'ready'])->assertSessionHas('error');
        $two = PressDelivery::query()->where('serial', 2)->sole();
        $this->post(route('panel.press_deliveries.back', $two), ['back_reason' => ' '])->assertSessionHasErrors('back_reason');
        $this->post(route('panel.press_deliveries.back', $two), ['back_reason' => 'রং ঠিক হয়নি'])->assertSessionHasNoErrors();
        $this->assertSame(['ready', null, 600], [$job->refresh()->state, $job->delivered_on, Deliveries::figures($job)['given']]);
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('ফেরত নেওয়া হয়েছে: রং ঠিক হয়নি');
        // The number of a slip is not used again.
        $this->assertSame(3, $this->out($job, ['pieces' => 100])->serial);
    }

    public function test_the_last_one_with_fewer_and_straight_from_the_work(): void
    {
        $job = Jobs::move($this->job(), 'active');
        $this->out($job, ['pieces' => 980, 'last' => true]);
        $this->assertSame(['delivered', '2026-12-23'], [$job->refresh()->state, $job->ready_on->toDateString()]);
        $spare = $this->job();
        $this->out($spare);
        $this->assertSame('delivered', $spare->refresh()->state);
        $this->refused('day_future', fn () => $this->out($this->job(), ['given_on' => '2026-12-24']));
        $this->refused('day_old', fn () => $this->out($this->job(), ['given_on' => '2026-09-01']));
        $this->refused('pieces', fn () => $this->out($this->job(), ['pieces' => 0]));
    }

    public function test_an_earlier_part_that_comes_back_after_the_last_one_makes_the_job_ready_again(): void
    {
        $job = Jobs::move($this->job(), 'ready');
        $first = $this->out($job, ['pieces' => 500]);
        $this->out($job, ['pieces' => 480, 'last' => true]);
        $this->assertSame('delivered', $job->refresh()->state);
        $this->post(route('panel.press_deliveries.back', $first), ['back_reason' => 'রং ঠিক হয়নি'])->assertSessionHasNoErrors();
        $this->assertSame(['ready', ['given' => 480, 'left' => 520, 'all' => false, 'count' => 1]], [$job->refresh()->state, Deliveries::figures($job)]);
        $this->out($job, ['pieces' => 100]);
        $this->assertSame('ready', $job->refresh()->state);
        $this->out($job, ['pieces' => 420]);
        $this->assertSame('delivered', $job->refresh()->state);
    }

    public function test_a_job_made_smaller_than_what_is_out_can_be_closed(): void
    {
        $job = Jobs::move($this->job(['price_paisa' => null]), 'ready');
        $this->out($job, ['pieces' => 600]);
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertDontSee('name="to" value="delivered"', false);
        Jobs::change($job, ['party_id' => (string) $this->school->getKey(), 'name' => 'ভর্তি লিফলেট', 'kind' => 'leaflet', 'quantity' => 600, 'due_on' => '2026-12-28']);
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('name="to" value="delivered"', false);
        $this->post(route('panel.press_jobs.move', $job), ['to' => 'delivered'])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $job->refresh()->state);
    }

    public function test_money_that_is_still_owed_is_asked_about_and_never_stops_it(): void
    {
        $job = Jobs::move($this->job(), 'ready');
        $this->assertSame(593900, Deliveries::owed($job));
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('এই কাজের দাম ৳৫,৯৩৯.০০')->assertSee('বাকি আছে জেনেই');
        $this->post(route('panel.press_deliveries.store', $job), $this->form(['pieces' => '100']))->assertSessionHasErrors('due_yes');
        JobAdvance::take($this->press, $job, ['voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->pressCash, 'amount' => '3000']]], $this->pressUserId);
        $this->assertSame(293900, Deliveries::owed($job->refresh()));
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('৳২,৯৩৯.০০ এখনো পাওনা');
        $this->post(route('panel.press_deliveries.store', $job), $this->form(['pieces' => '100', 'due_yes' => '1']))->assertSessionHasNoErrors();
        // Off: shown, not asked.
        PressSettings::save($this->press, ['ask_due' => false]);
        $this->post(route('panel.press_deliveries.store', $job), $this->form(['pieces' => '100']))->assertSessionHasNoErrors();
        // All paid: nothing to ask.
        PressSettings::save($this->press, ['ask_due' => true]);
        JobAdvance::take($this->press, $job, ['voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->pressCash, 'amount' => '2939']]], $this->pressUserId);
        $this->post(route('panel.press_deliveries.store', $job), $this->form(['pieces' => '800']))->assertSessionHasNoErrors();
        $this->assertSame('delivered', $job->refresh()->state);
    }

    public function test_the_slip_has_no_price_and_no_mobile(): void
    {
        $job = Jobs::move($this->job(), 'ready');
        $this->out($job, ['pieces' => 600]);
        $slip = $this->out($job, ['pieces' => 300, 'packets' => 2]);
        $html = $this->get(route('panel.press_deliveries.slip', $slip))->assertOk()->assertSee('ডেলিভারি চালান')->assertSee('শাপলা স্কুল')->assertSee('রফিক')->assertSeeInOrder(['১,০০০', '৬০০', '৩০০', '২', '১০০'])->getContent();
        foreach (['৳', '৫,৯৩৯', '1711000461', '১৭১১০০০৪৬১'] as $not) {
            $this->assertStringNotContainsString($not, $html);
        }
        Deliveries::takeBack($this->press, $slip, 'ভুল', $this->pressUserId);
        $this->get(route('panel.press_deliveries.slip', $slip))->assertOk()->assertSee('class="stamp"', false);
    }

    public function test_the_page_of_the_day_and_the_search(): void
    {
        $this->job(['name' => 'আজকেরটা', 'due_on' => '2026-12-23']);
        Jobs::move($this->job(['name' => 'আগাম তৈরি']), 'ready');
        $this->job(['name' => 'পরে লাগবে']);
        $given = Jobs::move($this->job(['name' => 'দেওয়া কাজ']), 'ready');
        $this->out($given, ['courier_no' => 'SC-777']);
        $this->get(route('panel.press_deliveries.index'))->assertOk()->assertSeeInOrder(['আজ দিতে হবে', 'আজকেরটা', 'তৈরি, দেওয়ার অপেক্ষায়', 'আগাম তৈরি', 'গত ৭ দিনে দেওয়া', 'দেওয়া কাজ'])->assertDontSee('পরে লাগবে')->assertDontSee('৳');
        $this->pressClock('2026-12-25 10:00');
        $this->get(route('panel.press_deliveries.index'))->assertSeeInOrder(['সময় পেরিয়েছে', 'আজকেরটা']);
        $this->get(route('panel.press_deliveries.index', ['q' => 'sc-৭৭৭']))->assertOk()->assertSee('দেওয়া কাজ')->assertDontSee('আজকেরটা');
        $this->get(route('panel.press_deliveries.index', ['q' => 'আগাম']))->assertOk()->assertSee('আগাম তৈরি');
        $this->get(route('panel.press_deliveries.index', ['q' => 'কিছু না']))->assertOk()->assertSee('কিছু পাওয়া যায়নি');
    }

    public function test_who_may_and_not_in_another_press_and_english(): void
    {
        $job = Jobs::move($this->job(), 'ready');
        $one = $this->out($job, ['pieces' => 100]);
        $gone = Deliveries::takeBack($this->press, $this->out($job, ['pieces' => 200]), 'Wrong colour', $this->pressUserId);
        $this->withSession(['locale' => 'en']);
        foreach ([route('panel.press_deliveries.index'), route('panel.press_deliveries.index', ['q' => 'x']), route('panel.press_deliveries.slip', $one), route('panel.press_deliveries.slip', $gone), route('panel.press_jobs.show', $job)] as $url) {
            $this->words($url);
        }
        $this->asPressStaff('data_entry');
        $this->withSession(['locale' => 'bn']);
        $this->get(route('panel.press_jobs.show', $job))->assertOk()->assertSee('ডেলিভারি লিখুন')->assertDontSee('এই ডেলিভারি ফেরত নিন');
        $this->post(route('panel.press_deliveries.store', $job), $this->form(['pieces' => '50', 'due_yes' => '1']))->assertSessionHasNoErrors();
        $this->post(route('panel.press_deliveries.back', $one), ['back_reason' => 'x'])->assertForbidden();
        $this->asPressStaff('viewer');
        $this->post(route('panel.press_deliveries.store', $job), $this->form())->assertForbidden();
        $this->signInOwner('printing');
        $this->get(route('panel.press_deliveries.slip', $one))->assertNotFound();
        $this->post(route('panel.press_deliveries.back', $one), ['back_reason' => 'x'])->assertNotFound();
        $this->post(route('panel.press_deliveries.store', $job), $this->form())->assertNotFound();
        $this->get(route('panel.press_deliveries.index'))->assertOk()->assertDontSee('ভর্তি লিফলেট');
    }
}
