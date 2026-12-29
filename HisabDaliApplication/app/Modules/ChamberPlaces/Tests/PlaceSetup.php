<?php

namespace App\Modules\ChamberPlaces\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Schedule;
use App\Modules\ChamberFees\Tests\ChamberSetup;
use App\Modules\ChamberPlaces\Models\ChamberPlace;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Support\Hours;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * M76.04 A doctor with two chambers for the tests: $this->split() after
 * setUpChamber() of ChamberFees\Tests\ChamberSetup. It is Tuesday 12 January
 * 2027, 18:00 in Dhaka. Added by hand (batch 45).
 */
trait PlaceSetup
{
    use ChamberSetup;

    protected ChamberPlace $bazar;

    protected ChamberPlace $road;

    /** The chamber he has becomes "বাজার", the new one is "রোড". */
    protected function split(): void
    {
        $this->road = Places::add($this->chamber, ['now' => 'বাজার', 'name' => 'রোড', 'form_key' => (string) Str::uuid()], $this->by());
        $this->bazar = Places::all($this->chamber)->first();
    }

    /** @param list<string> $days @param array<string, mixed> $more */
    protected function sits(?ChamberPlace $place, array $days, string $from, string $until, array $more = []): Schedule
    {
        return Hours::write($this->chamber, $more + ['weekdays' => $days, 'from' => $from, 'until' => $until, 'starts_on' => '2027-01-01', 'place' => $place?->getKey()], $this->by());
    }

    /** For PagesOpenTest: the next doctor whose modules are switched on gets two chambers. */
    public static function splitNextDoctor(): void
    {
        $done = false;
        Event::listen('eloquent.saved: '.BusinessModule::class, function (BusinessModule $row) use (&$done) {
            if ($done || $row->module !== 'M76') {
                return;
            }

            $done = true;
            $business = Business::query()->findOrFail($row->business_id);
            Places::add($business, ['now' => 'প্রথম', 'name' => 'দ্বিতীয়'], (string) $business->owner_id);
        });
    }
}
