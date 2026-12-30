<?php

namespace App\Modules\ServicePlans\Tests;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBooks\Tests\BooksTestSetup;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Models\ServicePlan;
use App\Modules\ServicePlans\Support\Contracts;
use App\Modules\ServicePlans\Support\ContractVisits;
use App\Modules\ServicePlans\Support\Plans;
use Illuminate\Support\Str;

/**
 * M81.16 A yearly package of কুল কেয়ার: 4 visits in 12 months, ৳2,000 for one AC and ৳1,800 each from 3 on. The clock stands at Sunday
 * 27 December 2026, 8 in the morning (BookingTestSetup). Added by hand (batch 48).
 */
trait ContractTestSetup
{
    use BooksTestSetup;

    /** @param array<string, mixed> $over */
    private function package(array $over = []): ServicePlan
    {
        return Plans::save($this->shop(), null, $over + [
            'service_item_id' => (string) $this->item->getKey(), 'service_option_id' => (string) $this->item->options[0]->getKey(), 'name' => 'এসির সারা বছরের দেখাশোনা', 'work' => "ফিল্টার ধোয়া\nপানির লাইন পরিষ্কার", 'not_included' => 'গ্যাস, পার্টস',
            'months' => 12, 'visits' => 4, 'price_paisa' => 200000, 'tier_from' => 3, 'tier_paisa' => 180000, 'pay_parts' => 2, 'callouts' => 1, 'labour_bp' => 1000, 'parts_bp' => 0, 'state' => ServicePlan::ON,
        ], (string) $this->shop()->owner_id);
    }

    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function wish(array $over = []): array
    {
        return $over + ['units' => ['বসার ঘর, দেড় টন'], 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'বাড়ি ১২, কলেজ রোড, ৩ তলা', 'wish_month' => '2026-12-01', 'seen' => 200000, 'form_key' => (string) Str::uuid()];
    }

    /** @param array<string, mixed> $over */
    private function wanted(?ServicePlan $plan = null, array $over = []): ServiceContract
    {
        return Contracts::ask($this->buyer, $plan ?? $this->package(), $this->wish($over));
    }

    /** Asked for and confirmed. @param array<string, mixed> $over */
    private function running(?ServicePlan $plan = null, array $over = []): ServiceContract
    {
        $c = $this->wanted($plan, $over);

        return Contracts::accept((string) $c->business_id, $c->number, $this->asProvider())->refresh();
    }

    /** A visit booked by the buyer; the next one that is due. */
    private function visitOf(ServiceContract $c, string $day = '2026-12-28', string $slot = '11-13'): ServiceBooking
    {
        $visit = $c->visits()->whereIn('state', ['due', 'missed'])->where('kind', 'visit')->firstOrFail();

        return ContractVisits::book($this->buyer, $c->number, (string) $visit->getKey(), ['day' => $day, 'slot' => $slot, 'form_key' => (string) Str::uuid()]);
    }

    /** The provider says yes to it and does it, told by a step as in Jobs. */
    private function doneVisit(ServiceBooking $booking): ServiceBooking
    {
        $owner = $this->asProvider();
        $booking = Bookings::confirm((string) $this->cool->business_id, $booking->number, $owner);
        $booking->forceFill(['state' => ServiceBooking::DONE, 'started_at' => now(), 'done_at' => now(), 'result' => 'work'])->save();
        Bookings::step($booking, 'done', 'provider', $booking->provider_name, (string) $owner->getKey());

        return $booking->refresh();
    }
}
