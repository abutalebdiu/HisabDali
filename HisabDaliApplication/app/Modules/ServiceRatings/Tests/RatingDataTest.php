<?php

namespace App\Modules\ServiceRatings\Tests;

use App\Models\Membership;
use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceRatings\Models\ServiceMark;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Support\Marks;
use App\Modules\ServiceRatings\Support\RatingDesk;
use App\Modules\ServiceRatings\Support\Ratings;
use App\Modules\ServiceRatings\Support\Standing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M81.12 What is kept and for whom, every page in English, and the tables on a database with rows. Added by hand (batch 24). */
class RatingDataTest extends TestCase
{
    use RatingTestSetup, RefreshDatabase;

    /** An open rating with an answer and a report, a mark of each side with an objection, and a pause. */
    private function everything(): ServiceRating
    {
        $row = $this->openRating();
        $owner = $this->cool->business->owner;
        RatingDesk::answer($row, 'ধন্যবাদ আপনাকে', $owner);
        RatingDesk::report($row->refresh(), 'private', 'নাম লেখা আছে', $owner);
        $this->rules(['calloff_free' => 0, 'buyer_marks_max' => 1, 'rating_shown_from' => 1]);
        $this->fallen('buyer_asked', '2026-12-31', $this->buyer);
        $mark = $this->fallen('ill', '2026-12-30', $this->buyer);
        Marks::object($mark, 'রাস্তা বন্ধ ছিল', $owner);
        $late = $this->booking(['day' => '2026-12-29', 'provider' => $this->cold->slug]);
        Bookings::confirm((string) $this->cold->business_id, $late->number, $this->cold->business->owner);
        $this->at('2026-12-29 10:00');
        Bookings::cancel($this->buyer, $late->number, 'plans');
        Marks::object(ServiceMark::query()->where('side', 'buyer')->sole(), 'হাসপাতালে ছিলাম', $this->buyer);
        Standing::put($this->cool, 'pause', 4, 'দেখা হচ্ছে সব', $this->admin());

        return $row->refresh();
    }

    public function test_every_page_in_english_without_a_missing_word_or_a_number(): void
    {
        $row = $this->everything();
        $ahead = $this->booking(['day' => '2027-01-04', 'provider' => $this->cold->slug]);
        Bookings::confirm((string) $this->cold->business_id, $ahead->number, $this->cold->business->owner);
        app()->setLocale('en');
        $pages = [];
        $this->asBuyer();
        foreach ([route('account.service_ratings'), route('account.bookings'), route('services.booking', $row->booking->number), route('services.booking', ServiceMark::query()->where('state', 'excused')->sole()->booking->number), route('services.booking', $ahead->number)] as $url) {
            $pages[] = $this->wordsOf($url);
        }
        // As somebody who is not signed in: no page carries the reader's own name.
        auth('web')->logout();
        foreach ([route('services.provider', $this->cool->slug), route('services.provider.ratings', $this->cool->slug), route('services.show', $this->item->slug).'?district=dhaka', route('services.policy')] as $url) {
            $pages[] = $this->wordsOf($url);
        }
        $this->asProvider($this->cold);
        $this->assertStringContainsString('cancelled late 1 times', $this->wordsOf(route('panel.service_bookings.show', $ahead->number)));
        $this->asProvider();
        foreach ([route('panel.service_ratings.index'), route('panel.service_ratings.index', ['status' => 'reported']), route('panel.service_bookings.index')] as $url) {
            $pages[] = $this->wordsOf($url);
        }
        $this->wordsOf(route('panel.service_bookings.show', $row->booking->number));
        $this->admin();
        foreach (['asked', 'objections', 'standing', 'hidden', 'all'] as $tab) {
            $pages[] = $this->wordsOf(route('admin.service_ratings.index', ['status' => $tab]));
        }
        foreach ([route('admin.service_ratings.show', $row->id), route('admin.service_ratings.show', ServiceRating::query()->where('side', 'provider')->sole()->id), route('admin.service_ratings.provider', $this->cool->id), route('admin.service_providers.show', $this->cool->id), route('admin.services.settings')] as $url) {
            $pages[] = $this->wordsOf($url);
        }
        // The mobile of the buyer is on none of the pages about stars.
        foreach (array_slice($pages, 5) as $html) {
            $this->assertStringNotContainsString('1755667788', $html);
            $this->assertStringNotContainsString('করিম উদ্দিন', $html);
        }
    }

    public function test_the_account_goes_and_the_stars_for_the_provider_stay(): void
    {
        $row = $this->everything();
        $request = AccountDeletion::request($this->buyer, 'web', null);
        $request->forceFill(['effective_at' => now()->subMinute()])->save();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $row->refresh();
        $this->assertSame(['', null, 5, []], [$row->shown_name, $row->district, $row->stars, $row->earlier]);
        $this->assertSame([0, 0, 2], [ServiceRating::query()->where('side', 'provider')->count(), ServiceMark::query()->where('side', 'buyer')->count(), ServiceMark::query()->where('side', 'provider')->whereNull('user_id')->count()]);
        $this->assertSame(1, $this->cool->refresh()->rating_count);
        $this->get(route('services.provider.ratings', $this->cool->slug))->assertOk()->assertSee('একজন ক্রেতা')->assertDontSee('করিম');
    }

    public function test_each_side_gets_its_own_part_of_the_copy(): void
    {
        $this->everything();
        $c = $this->booking(['day' => '2027-01-02', 'provider' => $this->cold->slug]);
        $c->forceFill(['state' => 'done', 'done_at' => now()])->save();
        Ratings::write($c, 'provider', 2, ['rude'], null, $this->cold->business->owner);
        $read = fn ($set) => json_encode($set['query']->get(), JSON_UNESCAPED_UNICODE);
        $mine = collect(ExportSets::personal($this->buyer))->keyBy('key');
        // Two of the own job; the one that is not open yet does not come out this way either.
        $this->assertSame([2, 1], [$mine['service_ratings']['query']->count(), $mine['service_marks']['query']->count()]);
        $this->assertStringNotContainsString('rude', $read($mine['service_ratings']));
        $shop = collect(ExportSets::business($this->cool->business)['sets'])->keyBy('key');
        $this->assertSame([2, 2, 3], [$shop['service_ratings']['query']->count(), $shop['service_marks']['query']->count(), $shop['service_standing_steps']['query']->count() + 1]);
        foreach (['service_ratings', 'service_marks', 'service_standing_steps'] as $key) {
            $this->assertSame([], array_diff($shop[$key]['columns'], array_keys((array) $shop[$key]['query']->first())), $key);
            $this->assertStringNotContainsString('করিম', $read($shop[$key]));
        }
        $this->assertStringNotContainsString('হাসপাতালে', $read($shop['service_marks']));
        $this->assertSame(1, collect(ExportSets::business($this->cold->business)['sets'])->firstWhere('key', 'service_ratings')['query']->count());
        $this->assertSame(0, collect(ExportSets::personal(User::factory()->create()))->keyBy('key')['service_ratings']['query']->count());
    }

    public function test_who_works_there_without_the_right_reads_only(): void
    {
        $row = $this->openRating();
        $this->asProvider();
        $worker = User::factory()->create();
        $this->assertGreaterThan(0, Membership::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->count());
        $this->freshAccess();
        $this->actingAs($worker);
        $this->assertNotSame(200, $this->get(route('panel.service_ratings.index'))->status());
        $this->post(route('panel.service_ratings.answer', $row->id), ['answer' => 'আমি কে']);
        $this->assertNull($row->refresh()->answer);
    }

    public function test_the_tables_go_and_come_back_with_rows_in_place(): void
    {
        $this->everything();
        $migration = require base_path('app/Modules/ServiceRatings/Database/Migrations/2026_12_29_109000_create_service_rating_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('service_ratings'));
        $this->assertSame(0, (int) DB::table('service_providers')->sum('rating_count'));
        $migration->up();
        $this->assertSame([0, true], [ServiceRating::query()->count(), $this->cool->refresh()->isBookable()]);
    }

    public function test_the_database_refuses_what_must_not_be(): void
    {
        $row = $this->openRating();
        $this->expectExceptionMessage('service_ratings_hidden_check');
        DB::table('service_ratings')->where('id', $row->id)->update(['hidden_at' => now()]);
    }
}
