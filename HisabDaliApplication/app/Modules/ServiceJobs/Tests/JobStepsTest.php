<?php

namespace App\Modules\ServiceJobs\Tests;

use App\Models\User;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Models\ServiceSms;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceJobs\Support\JobCodes;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceProviders\Models\Provider;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.06 On the way, begun with the buyer's code, done with the second one. Added by hand (batch 23). */
class JobStepsTest extends TestCase
{
    use JobTestSetup, RefreshDatabase;

    private const MOBILE = ['০১৭৫৫৬৬৭৭৮৮', '01755667788', '1755667788'];

    public function test_from_the_first_button_to_the_bill(): void
    {
        $b = $this->job();
        $owner = $this->asProvider();
        $page = route('panel.service_bookings.show', $b->number);
        $this->get($page)->assertOk()->assertSee('২৮-১২-২০২৬, ০৮:০০')->assertDontSee(route('panel.service_work.depart', $b->number));
        $this->work('depart', $b)->assertSessionHasErrors(['job' => __('service_job.errors.early', ['time' => '২৮-১২-২০২৬, ০৮:০০'])]);

        // Two hours before: the button stands in the list too.
        $this->at('2026-12-28 09:00');
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertDontSee(__('service_job.buyer.start_title'));
        $this->asProvider();
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee(__('service_booking.panel.today').' (১)')->assertSee(route('panel.service_work.depart', $b->number));
        $this->work('depart', $b)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->work('depart', $b)->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::ON_THE_WAY, 1, 1], [$b->refresh()->state, $b->steps()->where('action', 'on_the_way')->count(), $this->title((string) $this->buyer->getKey(), 'সেবাদাতা রওনা দিয়েছেন')]);

        // The buyer reads the code; the provider sees it nowhere.
        $code = $this->code($b, JobCode::START);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $code);
        $raw = DB::table('service_job_codes')->sole()->code;
        $this->assertStringNotContainsString($code, base64_decode((string) $raw) ?: (string) $raw);
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(Display::digits($code))->assertSee(__('service_job.buyer.start_note', ['provider' => 'কুল কেয়ার']))->assertSee('tel:'.$owner->localMobile(), false);
        $this->asProvider();
        $html = $this->get($page)->assertOk()->assertSee(__('service_job.panel.start'))->getContent();
        $this->assertStringNotContainsString(Display::digits($code), $html);

        // Bangla digits are fine; a wrong one is not, and one that cannot be a code is no try.
        $wrong = $code === '1111' ? '২২২২' : '১১১১';
        $this->work('start', $b, ['code' => '১২'])->assertSessionHasErrors('code');
        $this->work('start', $b)->assertSessionHasErrors(['code' => __('service_job.errors.code_needed')]);
        $this->assertSame(0, JobCode::query()->sole()->wrong_tries);
        $this->work('start', $b, ['code' => $wrong])->assertSessionHasErrors(['code' => __('service_job.errors.code_wrong')]);
        $this->assertSame([1, ServiceBooking::ON_THE_WAY], [JobCode::query()->sole()->wrong_tries, $b->refresh()->state]);
        $this->at('2026-12-28 11:05');
        $this->work('start', $b, ['code' => Display::digits($code)])->assertSessionHasNoErrors();
        $this->work('start', $b, ['code' => Display::digits($code)])->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::STARTED, null, 1], [$b->refresh()->state, JobCode::query()->sole()->code, $b->steps()->where('action', 'started')->count()]);

        // Both see what the bill will be; the second code is another one.
        $finish = $this->code($b, JobCode::FINISH);
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_job.buyer.finish_title'))->assertSee(Display::digits($finish))->assertSee(__('service_job.buyer.bill_now'))->assertSee('৳৫০০')
            ->assertDontSee(route('services.booking.cancel', $b->number));
        $this->post(route('services.booking.cancel', $b->number))->assertSessionHasErrors('booking');
        $this->asProvider();
        $this->get($page)->assertOk()->assertSee(__('service_job.panel.preview'))->assertSee('৳৫০০')->assertDontSee(Display::digits($finish));
        $this->post(route('panel.service_bookings.call_off', $b->number), ['reason' => 'ill'])->assertSessionHasErrors('booking');
        $this->at('2026-12-28 12:20');
        $this->work('finish', $b, ['code' => $finish])->assertSessionHasNoErrors();
        $this->work('finish', $b, ['code' => $finish])->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame([ServiceBooking::DONE, 'work', BookingAsk::DONE, 1, 1], [$b->state, $b->result, $b->asks()->sole()->result, Provider::query()->find($this->cool->getKey())->jobs_done, ServiceBill::query()->count()]);
        $this->assertSame(50000, ServiceBill::query()->sole()->total_paisa);
        $this->assertSame(['requested', 'confirmed', 'on_the_way', 'started', 'done'], $b->steps()->pluck('action')->intersect(['requested', 'confirmed', 'on_the_way', 'started', 'done'])->values()->all());

        // Its place in the slot is free; the log of the business has no code and no name.
        $log = json_encode(DB::table('audit_logs')->where('event', 'like', 'commerce.service.booking.%')->get(), JSON_UNESCAPED_UNICODE);
        foreach ([...self::MOBILE, 'করিম', $code, $finish] as $private) {
            $this->assertStringNotContainsString($private, str_replace($b->number, '', preg_replace('/"(id|created_at|occurred_at|request_id|subject_id|business_id|actor_user_id|user_agent|ip)":"[^"]*"/', '', (string) $log)));
        }
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_booking.show.now.done'))->assertSee(__('service_job.track.steps.bill'));
        $this->get(route('services.provider', $this->cool->slug))->assertOk()->assertSee(__('service_providers.public.jobs', ['count' => '১']))->assertDontSee('>'.__('service_providers.public.new').'<', false);
    }

    public function test_wrong_codes_lock_it_until_the_buyer_takes_a_new_one(): void
    {
        $this->rules(['code_tries' => 2]);
        $b = $this->job('on_the_way');
        $code = $this->code($b, JobCode::START);
        $wrong = $code === '1111' ? '2222' : '1111';
        $this->asProvider();
        $this->work('start', $b, ['code' => $wrong])->assertSessionHasErrors(['code' => __('service_job.errors.code_wrong')]);
        $this->work('start', $b, ['code' => $wrong])->assertSessionHasErrors(['code' => __('service_job.errors.code_locked')]);
        $this->work('start', $b, ['code' => $code])->assertSessionHasErrors(['code' => __('service_job.errors.code_locked')]);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_job.panel.locked'));

        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_job.buyer.locked'))->assertDontSee(Display::digits($code).'</p>', false);
        $this->mine('code', $b, [], 'finish')->assertSessionHasErrors(['job' => __('service_job.errors.code_gone')]);
        $this->mine('code', $b, [], 'start')->assertSessionHasNoErrors();
        $new = $this->code($b, JobCode::START);
        $this->assertNotSame($code, $new);
        $this->asProvider();
        $this->work('start', $b, ['code' => $new])->assertSessionHasNoErrors();
        $this->assertSame(ServiceBooking::STARTED, $b->refresh()->state);
    }

    public function test_without_a_code_there_is_a_reason_and_the_buyer_hears_it(): void
    {
        $this->rules(['sms_started' => 1, 'sms_done' => 1, 'sms_on_the_way' => 1]);
        $b = $this->job('on_the_way');
        $this->asProvider();
        $this->work('start', $b, ['why' => 'nonsense'])->assertSessionHasErrors('why');
        $this->work('start', $b, ['why' => 'other'])->assertSessionHasErrors('words');
        $this->work('start', $b, ['why' => 'someone_else', 'words' => 'ভাই দরজা খুলেছেন'])->assertSessionHasNoErrors();
        $row = JobCode::query()->where('kind', JobCode::START)->sole();
        $this->assertSame([ServiceBooking::STARTED, 'someone_else', 'ভাই দরজা খুলেছেন', null, null], [$b->refresh()->state, $row->skipped_key, $row->skipped_why, $row->code, $row->used_at]);
        $this->assertSame([1, 1], [$this->title((string) $this->buyer->getKey(), 'কোড ছাড়া কাজ শুরু লেখা হয়েছে'), $b->steps()->where('action', 'started_no_code')->count()]);
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_job.track.without_code', ['why' => 'ক্রেতা নিজে নেই, বাড়ির অন্য কেউ আছেন (ভাই দরজা খুলেছেন)']));
        $this->asProvider();
        $this->work('finish', $b, ['why' => 'no_phone'])->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::DONE, 1], [$b->refresh()->state, $this->title((string) $this->buyer->getKey(), 'কোড ছাড়া কাজ শেষ লেখা হয়েছে')]);
        $this->assertSame(['done', 'on_the_way', 'started'], ServiceSms::query()->orderBy('event')->pluck('event')->all());
        $this->assertLessThanOrEqual(3, ServiceSms::query()->max('segments'));
    }

    public function test_codes_can_be_off(): void
    {
        $this->rules(['codes_on' => 0]);
        $b = $this->job('on_the_way');
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertDontSee(__('service_job.buyer.start_title'));
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_job.panel.start_plain'))->assertDontSee('name="code"', false);
        $this->work('start', $b)->assertSessionHasNoErrors();
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_job.buyer.bill_now'));
        $this->asProvider();
        $this->work('finish', $b)->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::DONE, 0], [$b->refresh()->state, JobCode::query()->count()]);
    }

    public function test_the_first_button_may_be_forgotten(): void
    {
        $b = $this->job();
        $this->asProvider();
        $this->at('2026-12-28 09:55');
        $this->assertNull(JobCodes::forBuyer($b, JobCode::START));
        $this->work('start', $b, ['why' => 'no_code'])->assertSessionHasErrors(['job' => __('service_job.errors.start_early')]);
        $this->at('2026-12-28 10:05');
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_job.buyer.start_title'));
        $code = $this->code($b, JobCode::START);
        $this->asProvider();
        $this->work('start', $b, ['code' => $code])->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::STARTED, null], [$b->refresh()->state, $b->on_the_way_at]);
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk();
    }

    public function test_others_are_kept_out_and_a_viewer_only_looks(): void
    {
        $b = $this->job('on_the_way');
        $code = $this->code($b, JobCode::START);
        $this->asProvider($this->cold);
        foreach (['depart', 'start', 'finish', 'absent', 'quote'] as $step) {
            $this->work($step, $b, ['why' => 'no_code', 'absent' => 'other', 'do' => 'send', 'form_key' => (string) Str::uuid(), 'lines' => [['name' => 'ক', 'price' => '5']]])->assertNotFound();
        }
        $this->asBuyer(User::factory()->create())->get(route('services.booking', $b->number))->assertNotFound();
        $this->mine('code', $b, [], 'start')->assertNotFound();
        $this->mine('no_show', $b)->assertNotFound();
        $this->signInStaff($this->cool->business, 'viewer');
        $this->work('start', $b, ['code' => $code])->assertForbidden();
        $this->signInStaff($this->cool->business, 'data_entry');
        $this->work('start', $b, ['code' => $code])->assertSessionHasNoErrors();
        $this->assertSame(ServiceBooking::STARTED, $b->refresh()->state);
    }

    public function test_one_who_was_asked_before_cannot_use_up_the_tries(): void
    {
        $b = $this->booking();
        Bookings::decline((string) $this->cool->business_id, $b->number, $this->cool->business->owner, 'busy');
        Bookings::pick($this->buyer, $b->number, $this->cold->slug, '2026-12-28', '11-13');
        Bookings::confirm((string) $this->cold->business_id, $b->number, $this->cold->business->owner);
        $this->at('2026-12-28 10:00');
        Jobs::depart((string) $this->cold->business_id, $b->number, $this->cold->business->owner);
        $this->asProvider();
        $this->work('start', $b, ['code' => '1234'])->assertSessionHasErrors(['booking' => __('service_booking.errors.moved_on')]);
        $this->assertSame(0, JobCode::query()->sole()->wrong_tries);
    }

    public function test_the_two_lose_each_others_number_some_days_after_the_work(): void
    {
        $b = $this->job('done');
        $this->asProvider();
        $page = route('panel.service_bookings.show', $b->number);
        $this->get($page)->assertOk()->assertSee('মো. করিম উদ্দিন')->assertSee(self::MOBILE[0])->assertSee(__('service_booking.panel.contact_until', ['time' => '০৪-০১-২০২৭, ১২:০০']));
        $this->at('2027-01-04 12:01');
        $html = $this->get($page)->assertOk()->assertSee(__('service_booking.panel.closed'))->getContent();
        foreach ([...self::MOBILE, 'করিম', 'কলেজ রোড', 'ঠান্ডা হয় না'] as $private) {
            $this->assertStringNotContainsString($private, $html);
        }
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertDontSee('tel:', false);
        // A longer warranty keeps it open.
        $b->forceFill(['warranty_days' => 30])->save();
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee('tel:', false);
    }

    public function test_a_provider_paused_by_an_admin_can_finish_and_a_begun_job_is_not_pulled_away(): void
    {
        $b = $this->job();
        $this->at('2026-12-28 10:10');
        $code = $this->code($b, JobCode::START);
        $id = (string) $this->cool->business_id;
        $by = $this->cool->business->owner;
        Jobs::start($id, $b->number, $by, ['code' => $code]);
        $this->cool->forceFill(['state' => Provider::PAUSED])->save();
        $this->cool->business->forceFill(['status' => 'closed'])->save();
        $this->assertSame(0, Bookings::run()['gone']);
        $this->assertSame(ServiceBooking::STARTED, $b->refresh()->state);
        $this->cool->business->forceFill(['status' => 'active'])->save();
        $this->asProvider();
        $this->work('finish', $b, ['code' => $this->code($b, JobCode::FINISH)])->assertSessionHasNoErrors();
        $this->assertSame(ServiceBooking::DONE, $b->refresh()->state);
    }

    public function test_the_pages_in_english_have_all_their_words(): void
    {
        $seen = [];
        foreach (['confirmed', 'on_the_way', 'started', 'done'] as $i => $state) {
            $b = $this->job($state, ['slot' => '11-13', 'form_key' => (string) Str::uuid()]);
            foreach ([[fn () => $this->asBuyer(), route('services.booking', $b->number)], [fn () => $this->asProvider(), route('panel.service_bookings.show', $b->number)], [fn () => $this->asProvider(), route('panel.service_bookings.index')]] as [$as, $url]) {
                $as();
                $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
                foreach (['service_job.', 'service_booking.'] as $missing) {
                    $this->assertDoesNotMatchRegularExpression('/(?<![\w\/.])'.preg_quote($missing, '/').'[a-z_]+\.[a-z_]/', $html, $state.' '.$url);
                }
            }
            $seen[] = $b->state;
            $b->forceFill(['state' => ServiceBooking::CANCELLED])->save();
            $b->asks()->update(['result' => 'left']);
            $this->at('2026-12-27 08:00');
        }
        $this->assertSame(['confirmed', 'on_the_way', 'started', 'done'], $seen);
    }
}
