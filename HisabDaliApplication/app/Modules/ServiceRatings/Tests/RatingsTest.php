<?php

namespace App\Modules\ServiceRatings\Tests;

use App\Models\User;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Support\RatingException;
use App\Modules\ServiceRatings\Support\RatingJob;
use App\Modules\ServiceRatings\Support\Ratings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M81.12 Stars both ways after a job: who, when, blind until both gave some, changing, the figures on every page, answering. Added by hand (batch 24). */
class RatingsTest extends TestCase
{
    use RatingTestSetup, RefreshDatabase;

    public function test_both_rate_and_neither_sees_the_other_before(): void
    {
        $b = $this->job('done');
        $page = route('services.booking', $b->number);
        $this->asBuyer()->get($page)->assertOk()->assertSee(__('service_rating.buyer.title', ['provider' => 'কুল কেয়ার']))->assertSee('name="stars"', false)->assertSee(__('service_rating.words.buyer.on_time'));
        $this->get(route('account.service_ratings'))->assertOk()->assertSee(__('service_rating.mine.waiting'));
        $this->stars($b)->assertSessionHasNoErrors()->assertRedirect($page.'#rate');
        $row = ServiceRating::query()->sole();
        $this->assertSame(['buyer', 5, ['on_time', 'good_work'], 'ভালো কাজ করেছেন', 'করিম', 'dhaka', null], [$row->side, $row->stars, $row->words, $row->body, $row->shown_name, $row->district, $row->opened_at]);
        $this->get($page)->assertOk()->assertSee('ভালো কাজ করেছেন')->assertSee('এখনো এটা দেখেন না');

        // The provider knows that there is one, not what stands in it: no page, no notice, no log says it.
        $owner = $this->asProvider();
        $this->assertSame(1, $this->title((string) $owner->id, 'ক্রেতা মতামত দিয়েছেন'));
        $panel = route('panel.service_bookings.show', $b->number);
        $this->get($panel)->assertOk()->assertDontSee('ভালো কাজ করেছেন')->assertSee(__('service_rating.provider.write'));
        $this->get(route('panel.service_ratings.index'))->assertOk()->assertDontSee('ভালো কাজ করেছেন')->assertSee(__('service_rating.panel.to_rate'));
        $this->assertStringNotContainsString('ভালো কাজ করেছেন', json_encode([DB::table('audit_logs')->get(), DB::table('notifications')->get()], JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'commerce.service.rating.written')->whereNotNull('business_id')->count());
        $this->assertSame([0, null], [$this->cool->refresh()->rating_count, $this->cool->rating_avg]);

        // It gives one: both are open now.
        $this->starsBack($b)->assertSessionHasNoErrors()->assertRedirect($panel.'#rate');
        $this->assertSame(0, ServiceRating::query()->whereNull('opened_at')->count());
        $this->assertSame([1, 5.0], [$this->cool->refresh()->rating_count, $this->cool->rating_avg]);
        $this->get($panel)->assertOk()->assertSee('ভালো কাজ করেছেন')->assertSee(__('service_rating.provider.about_you'));
        $this->assertSame([1, 1], [$this->title((string) $owner->id, 'নতুন মতামত খুলেছে'), $this->title((string) $this->buyer->id, 'সেবাদাতার মতামত খুলেছে')]);
        $this->asBuyer()->get($page)->assertOk()->assertSee(__('service_rating.words.provider.at_home'));
        $this->get(route('services.provider', $this->cool->slug))->assertOk()->assertSee('ভালো কাজ করেছেন')->assertSee('করিম, ঢাকা')->assertDontSee('উদ্দিন')->assertDontSee('1755667788');
    }

    public function test_the_time_opens_it_when_only_one_gave_some(): void
    {
        $b = $this->job('done');
        $this->stars($b, ['stars' => '2']);
        $this->travel(29)->days();
        $this->assertSame(['opened' => 0, 'ended' => 0], RatingJob::run());
        $this->travel(2)->days();
        // Too late for the other one, also in the hour before the job.
        $this->starsBack($b)->assertSessionHasErrors('rating');
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertDontSee('name="stars"', false);
        $this->assertSame(1, RatingJob::run()['opened']);
        $this->assertSame(0, RatingJob::run()['opened']);
        $this->assertSame([1, 2.0], [$this->cool->refresh()->rating_count, $this->cool->rating_avg]);
        $this->assertSame(1, $this->title((string) $this->cool->business->owner_id, 'নতুন মতামত খুলেছে'));
        $this->stars($b, ['stars' => '1'])->assertSessionHasErrors('rating');
        Artisan::call('schedule:list');
        $this->assertStringContainsString('service-ratings', Artisan::output());
    }

    public function test_changing_it_until_it_is_open(): void
    {
        $b = $this->job('done');
        $this->stars($b);
        $this->stars($b);
        $this->assertSame([1, []], [ServiceRating::query()->count(), ServiceRating::query()->sole()->earlier]);
        $this->stars($b, ['stars' => '৩', 'words' => ['late'], 'body' => ''])->assertSessionHasNoErrors();
        $row = ServiceRating::query()->sole();
        $this->assertSame([3, ['late'], null, 5, 'ভালো কাজ করেছেন'], [$row->stars, $row->words, $row->body, $row->earlier[0]['stars'], $row->earlier[0]['body']]);
        $this->travel(8)->days();
        $this->stars($b)->assertSessionHasErrors('rating');
        $this->assertSame(3, $row->refresh()->stars);
    }

    public function test_an_open_one_is_not_changed_any_more(): void
    {
        $row = $this->openRating();
        $this->stars($row->booking, ['stars' => '1'])->assertSessionHasErrors('rating');
        $this->starsBack($row->booking, ['stars' => '1'])->assertSessionHasErrors('rating');
        $this->assertSame([5, 4], [ServiceRating::query()->where('side', 'buyer')->sole()->stars, ServiceRating::query()->where('side', 'provider')->sole()->stars]);
    }

    public function test_what_is_refused(): void
    {
        $b = $this->job('started');
        $this->stars($b)->assertSessionHasErrors('rating');
        $this->starsBack($b)->assertSessionHasErrors('rating');
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertDontSee('name="stars"', false);
        $b->forceFill(['state' => 'done', 'done_at' => now(), 'result' => 'visit_only'])->save();
        foreach ([['stars' => ''], ['stars' => '6'], ['stars' => 'পাঁচ'], ['words' => ['free_tea']], ['body' => str_repeat('ক', 301)], ['body' => 'ফোন দিন ০১৭১২৩৪৫৬৭৮'], ['body' => 'দেখুন www.example.com']] as $wrong) {
            $this->stars($b, $wrong)->assertSessionHasErrors();
        }
        // Words of the other side, and free words about a buyer, do not get in.
        $this->starsBack($b, ['words' => ['good_work']])->assertSessionHasErrors('words.0');
        $this->starsBack($b, ['body' => 'খারাপ লোক'])->assertSessionHasNoErrors();
        $this->assertNull(ServiceRating::query()->sole()->body);
        // Somebody else's booking, another provider, a visitor.
        $other = User::factory()->create();
        $this->stars($b, [], $other)->assertNotFound();
        $this->asBuyer($other)->get(route('account.service_ratings'))->assertOk()->assertDontSee($b->number);
        $this->asProvider($this->cold);
        $this->post(route('panel.service_ratings.rate', $b->number), ['stars' => 1])->assertNotFound();
        auth('web')->logout();
        $this->post(route('services.booking.rate', $b->number), ['stars' => 1])->assertRedirect(route('login'));
        $this->get(route('account.service_ratings'))->assertRedirect(route('login'));
        // A look alone is rated like work.
        $this->stars($b)->assertSessionHasNoErrors();
    }

    public function test_a_free_visit_and_the_own_business_are_not_rated(): void
    {
        $b = $this->job('done');
        $free = $this->booking(['day' => '2026-12-30']);
        $free->forceFill(['parent_id' => $b->id, 'state' => 'done', 'done_at' => now()])->save();
        $this->stars($free)->assertSessionHasErrors('rating');
        $this->asBuyer()->get(route('account.service_ratings'))->assertOk()->assertSee('#rate')->assertDontSee(route('services.booking', $free->number));
        $b->forceFill(['user_id' => $this->cool->business->owner_id])->save();
        $this->expectExceptionObject(new RatingException('own_business', ['days' => '৩০']));
        Ratings::write($b, ServiceRating::BUYER, 5, [], null, $this->cool->business->owner);
    }

    public function test_the_figures_on_cards_pages_and_in_the_order(): void
    {
        $url = route('services.show', $this->item->slug).'?district=dhaka&upazila='.urlencode('সাভার');
        $this->many([5, 4]);
        $this->assertSame([(string) $this->cool->id => ['avg' => null, 'count' => 2], (string) $this->cold->id => ['avg' => null, 'count' => 0]], Ratings::ofProviders([(string) $this->cool->id, (string) $this->cold->id]));
        $this->get($url)->assertOk()->assertSee('>নতুন<', false)->assertDontSee('টা মতামত)');
        $this->many([4, 4, 5], $this->cold);
        $this->many([5]);
        $this->assertSame([['avg' => 4.7, 'count' => 3], ['avg' => 4.3, 'count' => 3]], array_values(Ratings::ofProviders([(string) $this->cool->id, (string) $this->cold->id])));
        $html = (string) $this->get($url)->assertOk()->assertSee('৪.৭ (৩ টা মতামত)')->assertSee('৪.৩ (৩ টা মতামত)')->assertSee('৪.৫ (৬ টা মতামত)')->getContent();
        $this->assertStringNotContainsString('>নতুন<', $html);
        $names = fn (string $sort) => Offers::cards($this->item, 'dhaka', 'সাভার', sort: $sort)->map(fn ($c) => $c->provider->name)->all();
        $this->assertSame(['কুল কেয়ার', 'ঠান্ডা ঘর'], $names('rating'));
        $this->many([5, 5, 5, 5, 5, 5], $this->cold);
        $this->assertSame(['ঠান্ডা ঘর', 'কুল কেয়ার'], $names('rating'));
        // One question for all providers, whatever their number.
        DB::enableQueryLog();
        Ratings::ofProviders([(string) $this->cool->id, (string) $this->cold->id]);
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();

        $all = route('services.provider.ratings', $this->cool->slug);
        $this->get(route('services.provider', $this->cool->slug))->assertOk()->assertSee('৪.৭')->assertSee($all.'?stars=5', false);
        $this->get($all.'?stars=৪')->assertOk()->assertSee(__('service_rating.public.only', ['stars' => '৪']));
        $this->get($all.'?stars=9')->assertOk()->assertDontSee('তারা দেখাচ্ছে');
        $this->get(route('services.provider.ratings', 'nobody'))->assertNotFound();
        $this->rules(['rating_shown_from' => 10]);
        $this->assertNull(Ratings::of($this->cool)['avg']);
    }

    public function test_the_stars_of_a_buyer_are_for_the_one_who_is_asked(): void
    {
        $this->rules(['rating_shown_from' => 1]);
        $this->openRating();
        $b = $this->booking(['day' => '2026-12-30']);
        $owner = $this->asProvider();
        $url = route('panel.service_bookings.show', $b->number);
        $this->get($url)->assertOk()->assertSee(__('service_rating.provider.buyer_stars', ['stars' => '৪.০', 'count' => '১']));
        $this->rules(['rating_shown_from' => 3]);
        $this->get($url)->assertOk()->assertDontSee(__('service_rating.provider.buyer_title'));
        $this->rules(['rating_shown_from' => 1]);
        $this->asBuyer()->get(route('account.service_ratings'))->assertOk()->assertSee('৪.০ (১ টা মতামত)')->assertSee(__('service_rating.words.provider.paid'));
        // Asked no more: it sees nothing of the buyer.
        Bookings::decline((string) $this->cool->business_id, $b->number, $owner, 'busy');
        $this->asProvider();
        $this->get($url)->assertOk()->assertDontSee(__('service_rating.provider.buyer_title'));
    }

    public function test_the_provider_answers_once_and_asks_to_look_once(): void
    {
        $row = $this->openRating();
        $owner = $this->asProvider();
        $list = route('panel.service_ratings.index');
        $this->get($list)->assertOk()->assertSee('ভালো কাজ করেছেন')->assertSee(__('service_rating.panel.answer'));
        $answer = route('panel.service_ratings.answer', $row->id);
        $this->from($list)->post($answer, ['answer' => 'আমার নম্বর 01712345678'])->assertSessionHasErrors('answer');
        $this->post($answer, ['answer' => ''])->assertSessionHasErrors('answer');
        $this->post($answer, ['answer' => 'ধন্যবাদ, আবার ডাকবেন'])->assertSessionHasNoErrors();
        $this->post($answer, ['answer' => 'আরেকটা'])->assertSessionHasErrors('answer');
        $this->assertSame([1, 'ধন্যবাদ, আবার ডাকবেন'], [$this->title((string) $this->buyer->id, 'আপনার মতামতের উত্তর এসেছে'), $row->refresh()->answer]);
        $this->get(route('services.provider', $this->cool->slug))->assertOk()->assertSee('ধন্যবাদ, আবার ডাকবেন');
        $report = route('panel.service_ratings.report', $row->id);
        $this->post($report, ['reason' => 'few_stars', 'note' => 'কম তারা'])->assertSessionHasErrors('reason');
        $this->post($report, ['reason' => 'abuse', 'note' => 'গালি আছে'])->assertSessionHasNoErrors();
        $this->post($report, ['reason' => 'abuse', 'note' => 'গালি আছে'])->assertSessionHasErrors('reason');
        $this->get($list.'?status=reported')->assertOk()->assertSee(__('service_rating.report_states.open'));

        // Another business finds none of it; whoever only looks cannot write.
        $this->asProvider($this->cold);
        $this->post($answer, ['answer' => 'না'])->assertNotFound();
        $this->get($list)->assertOk()->assertDontSee('ভালো কাজ করেছেন');
        // The provider's own stars for the buyer are nothing to answer.
        $this->asProvider();
        $this->post(route('panel.service_ratings.answer', ServiceRating::query()->where('side', 'provider')->sole()->id), ['answer' => 'ঠিক'])->assertNotFound();
        $this->assertNotNull($owner);
    }

    public function test_a_page_without_a_provider_and_without_the_part(): void
    {
        $owner = User::factory()->create();
        $business = $this->repairBusiness($owner);
        $this->freshAccess();
        $this->actingAs($owner)->withSession([CurrentBusiness::SESSION_KEY => $business->id]);
        $this->get(route('panel.service_ratings.index'))->assertOk()->assertSee(__('service_providers.profile_first'));
        $business->modules()->where('module', 'M81')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.service_ratings.index'))->status());
        $this->assertSame(30, ServiceSettings::get('rating_days'));
    }
}
