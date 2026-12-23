<?php

namespace App\Modules\ServiceBoard\Tests;

use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Tests\BookingTestSetup;
use App\Modules\ServiceProviders\Models\Provider;

/** The two providers and the buyer of BookingTestSetup, and short ways to a booking in any state and to a complaint. Added by hand (batch 23). */
trait BoardTestSetup
{
    use BookingTestSetup {
        setUp as setUpBookings;
        tearDown as tearDownBookings;
    }

    protected function setUp(): void
    {
        $this->setUpBookings();
        ComplaintSettings::fake();
    }

    protected function tearDown(): void
    {
        ComplaintSettings::fake(null);
        $this->tearDownBookings();
    }

    /** Confirmed by its provider. @param array<string, mixed> $over */
    private function confirmed(array $over = [], ?Provider $p = null): ServiceBooking
    {
        $p ??= $this->cool;
        $b = $this->booking(['provider' => $p->slug] + $over);

        return Bookings::confirm((string) $p->business_id, $b->number, $p->business->owner)->refresh();
    }

    /** Put into a later state by hand; how it gets there is tested in ServiceJobs. */
    private function bringTo(ServiceBooking $b, string $state): ServiceBooking
    {
        $at = ['on_the_way' => ['on_the_way_at'], 'started' => ['started_at'], 'done' => ['started_at', 'done_at']][$state] ?? [];
        $b->forceFill(['state' => $state] + array_fill_keys($at, now()))->save();
        $state === ServiceBooking::DONE && BookingAsk::query()->where('service_booking_id', $b->getKey())->where('result', BookingAsk::CONFIRMED)->update(['result' => BookingAsk::DONE]);

        return $b->refresh();
    }

    /** @param array<string, mixed> $over */
    private function complain(ServiceBooking $b, array $over = [])
    {
        return $this->post(route('services.booking.complaint', $b->number), array_replace(['kind' => 'bad_work', 'body' => 'পানি এখনো পড়ছে'], $over));
    }

    /** @param array<string, mixed> $over */
    private function complaint(ServiceBooking $b, array $over = []): Complaint
    {
        $this->asBuyer();
        $this->complain($b, $over)->assertSessionHasNoErrors()->assertRedirect();

        return Complaint::query()->orderByDesc('number')->firstOrFail();
    }
}
