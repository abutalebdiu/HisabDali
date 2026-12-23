<?php

namespace App\Modules\ServiceWarranty\Tests;

use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceJobs\Tests\JobTestSetup;
use App\Modules\ServiceWarranty\Models\WarrantyClaim;
use App\Modules\ServiceWarranty\Support\Claims;
use Illuminate\Support\Str;

/** JobTestSetup with short ways to a job that is done, a claim under its warranty and a free visit. The work ends on 28 December at 12:00, so its warranty runs to 4 January at 12:00. Added by hand (batch 24). */
trait WarrantyTestSetup
{
    use JobTestSetup {
        setUp as setUpJobs;
        tearDown as tearDownJobs;
    }

    protected function setUp(): void
    {
        $this->setUpJobs();
        ComplaintSettings::fake();
    }

    protected function tearDown(): void
    {
        ComplaintSettings::fake(null);
        CommissionSettings::fake(null);
        $this->tearDownJobs();
    }

    private function claim(ServiceBooking $b, string $words = 'আবার পানি পড়ছে', array $files = []): WarrantyClaim
    {
        return Claims::ask($this->buyer, $b->number, $words, $files, (string) Str::uuid())->refresh();
    }

    private function accept(WarrantyClaim $claim, string $day = '2026-12-30', string $slot = '09-11'): ServiceBooking
    {
        return Claims::accept((string) $this->cool->business_id, (string) $claim->getKey(), $this->cool->business->owner, $day, $slot)->refresh();
    }

    /** The visit from its yes to its end, with both codes. */
    private function visited(ServiceBooking $visit): ServiceBooking
    {
        [$id, $by, $day] = [(string) $this->cool->business_id, $this->cool->business->owner, $visit->day->toDateString()];
        $this->at($day.' 08:30');
        Jobs::depart($id, $visit->number, $by);
        $this->at($day.' 09:10');
        Jobs::start($id, $visit->number, $by, ['code' => $this->code($visit, JobCode::START)]);
        $this->at($day.' 10:00');
        Jobs::finish($id, $visit->number, $by, ['code' => $this->code($visit, JobCode::FINISH)]);

        return $visit->refresh();
    }
}
