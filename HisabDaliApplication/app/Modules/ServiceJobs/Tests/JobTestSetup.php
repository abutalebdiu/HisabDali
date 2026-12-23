<?php

namespace App\Modules\ServiceJobs\Tests;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Tests\BookingTestSetup;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceJobs\Support\JobCodes;
use App\Modules\ServiceJobs\Support\Jobs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** A booking of কুল কেয়ার for Monday 28 December, 11 to 13, taken as far as a test needs it. Added by hand (batch 23). */
trait JobTestSetup
{
    use BookingTestSetup;

    /** @param string $clock "2026-12-28 11:10", in Bangladesh */
    private function at(string $clock): void
    {
        $this->travelTo(Carbon::parse($clock, 'Asia/Dhaka'));
    }

    /** @param string $to confirmed, on_the_way, started or done; the clock moves to 28 December on the way */
    private function job(string $to = 'confirmed', array $over = []): ServiceBooking
    {
        $b = $this->booking($over);
        [$id, $by] = [(string) $this->cool->business_id, $this->cool->business->owner];
        Bookings::confirm($id, $b->number, $by);

        if ($to !== 'confirmed') {
            $this->at('2026-12-28 10:30');
            Jobs::depart($id, $b->number, $by);
        }
        if (in_array($to, ['started', 'done'], true)) {
            $this->at('2026-12-28 11:10');
            Jobs::start($id, $b->number, $by, ['code' => $this->code($b, JobCode::START)]);
        }
        if ($to === 'done') {
            $this->at('2026-12-28 12:00');
            Jobs::finish($id, $b->number, $by, ['code' => $this->code($b, JobCode::FINISH)]);
        }

        return $b->refresh();
    }

    private function code(ServiceBooking $b, string $kind): string
    {
        return (string) JobCodes::forBuyer($b->refresh(), $kind);
    }

    /** @param array<string, mixed> $data */
    private function work(string $what, ServiceBooking $b, array $data = [], ?string $quote = null): TestResponse
    {
        return $this->post(route('panel.service_work.'.$what, array_filter([$b->number, $quote])), $data);
    }

    /** @param array<string, mixed> $data */
    private function mine(string $what, ServiceBooking $b, array $data = [], ?string $more = null): TestResponse
    {
        return $this->post(route('services.job.'.$what, array_filter([$b->number, $more])), $data);
    }

    /** A service whose price is named after a look, at ৳300 for the visit, offered by কুল কেয়ার. */
    private function quoted(int $visit = 300): void
    {
        $this->item = $this->serviceItem('test-ac-fix', ServiceItem::VISIT_QUOTE, [], 'test-ac-fix');
        $this->cool = $this->provider([[$this->item, $visit]], ['name' => 'মেরামত ঘর']);
    }

    private function title(string $userId, string $title): int
    {
        return DB::table('notifications')->where('user_id', $userId)->where('channel', 'in_app')->where('title', $title)->count();
    }
}
