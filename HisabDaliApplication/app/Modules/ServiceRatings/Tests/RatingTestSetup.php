<?php

namespace App\Modules\ServiceRatings\Tests;

use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Tests\JobTestSetup;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceRatings\Models\ServiceMark;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Support\Ratings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Jobs of JobTestSetup, stars for them, and many ratings of invented buyers written straight into the tables. Added by hand (batch 24). */
trait RatingTestSetup
{
    use JobTestSetup;

    /** The buyer's form. @param array<string, mixed> $data */
    private function stars(ServiceBooking $b, array $data = [], ?User $user = null): TestResponse
    {
        return $this->asBuyer($user)->post(route('services.booking.rate', $b->number), array_replace(['stars' => '৫', 'words' => ['on_time', 'good_work'], 'body' => 'ভালো কাজ করেছেন'], $data));
    }

    /** The provider's form. @param array<string, mixed> $data */
    private function starsBack(ServiceBooking $b, array $data = []): TestResponse
    {
        $this->asProvider();

        return $this->post(route('panel.service_ratings.rate', $b->number), array_replace(['stars' => '4', 'words' => ['at_home', 'paid']], $data));
    }

    /** Both gave one: it is open. */
    private function openRating(?ServiceBooking $b = null, int $stars = 5): ServiceRating
    {
        $b ??= $this->job('done');
        $this->stars($b, ['stars' => (string) $stars])->assertSessionHasNoErrors();
        $this->starsBack($b)->assertSessionHasNoErrors();

        return ServiceRating::query()->where('service_booking_id', $b->getKey())->where('side', 'buyer')->sole();
    }

    /** Open ratings of so many stars each, for jobs that are copies of one, and the sums once more. @param list<int> $stars */
    private function many(array $stars, ?Provider $p = null, ?string $at = null): void
    {
        $p ??= $this->cool;
        $like = (array) DB::table('service_bookings')->where('service_provider_id', $p->getKey())->first() ?: (array) DB::table('service_bookings')->where('id', $this->booking(['provider' => $p->slug])->getKey())->first();

        foreach ($stars as $one) {
            DB::table('service_bookings')->insert(['id' => $id = (string) Str::uuid(), 'number' => 'SB-250101-'.random_int(100000, 999999), 'form_key' => (string) Str::uuid(), 'state' => 'done', 'done_at' => $at ?? now(), 'user_id' => $this->buyer->getKey()] + $like);
            (new ServiceRating)->forceFill(['service_booking_id' => $id, 'side' => 'buyer', 'service_provider_id' => $p->getKey(), 'business_id' => $p->business_id, 'service_item_id' => $like['service_item_id'], 'user_id' => $this->buyer->getKey(), 'stars' => $one,
                'shown_name' => 'রহিম', 'district' => 'dhaka', 'written_at' => $at ?? now(), 'opened_at' => $at ?? now()])->save();
        }

        DB::transaction(function () use ($p) {
            Ratings::lockProvider((string) $p->getKey());
            Ratings::work((string) $p->getKey());
        });
        $p->refresh();
    }

    /** Booked by another person each time, confirmed, and called off by কুল কেয়ার. */
    private function fallen(string $reason = 'ill', string $day = '2026-12-30', ?User $user = null): ServiceMark
    {
        $user ??= User::factory()->create();
        $b = $this->booking(['day' => $day], $user);
        [$id, $by] = [(string) $this->cool->business_id, $this->cool->business->owner];
        Bookings::confirm($id, $b->number, $by);
        Bookings::callOff($id, $b->number, $by, $reason);

        return ServiceMark::query()->where('service_booking_id', $b->getKey())->sole();
    }

    private function admin(): User
    {
        return $this->signInAdmin(['super']);
    }

    /** Every word of a page is there: nothing that looks like the name of one. */
    private function wordsOf(string $url): string
    {
        $html = (string) $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/service_(rating|settings|booking|policy)\.[a-z_]+/', (string) preg_replace('/(name|href|action|id|for|class|value)="[^"]*"/', '', $html), $url);

        return $html;
    }
}
