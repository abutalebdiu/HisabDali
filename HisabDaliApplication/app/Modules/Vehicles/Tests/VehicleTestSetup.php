<?php

namespace App\Modules\Vehicles\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/** M37 A transport business with vehicles, drivers and duties for the tests. Numbers of NID and licences are invented. Added by hand (batch 21). */
trait VehicleTestSetup
{
    /** @return array{0: User, 1: Business} */
    protected function owner(string $type = 'transport'): array
    {
        $this->withoutVite();
        ['user' => $user, 'business' => $business] = $this->signInOwner($type);

        return [$user, $business];
    }

    /** Back to somebody who is in the business already. */
    protected function asMember(User $user, Business $business): void
    {
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($user, $business);
    }

    protected function clockAt(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    protected function vehicle(Business $business, ?string $reg = 'ঢাকা থ ১১-২৩৪৫', string $kind = 'cng', array $data = []): Asset
    {
        return Vehicles::save($business, null, $data + ['vehicle_kind' => $kind, 'reg_no' => $reg, 'name' => trim($kind.' '.$reg), 'ownership' => 'own']);
    }

    protected function driver(Business $business, string $name = 'রহিম মিয়া', array $data = []): Driver
    {
        return Drivers::create($business, $data + ['name' => $name, 'mobile' => null, 'joined_on' => '2026-01-01', 'licence' => null, 'licence_ends_on' => null, 'agreed' => true], [], (string) $business->owner_id);
    }

    /** A driver whose licence runs for years. */
    protected function licensed(Business $business, string $name = 'রহিম মিয়া', array $data = []): Driver
    {
        return $this->driver($business, $name, $data + ['licence_class' => 'three_wheeler', 'licence_pro' => true, 'licence_ends_on' => '2030-01-01']);
    }

    protected function duty(Asset $vehicle, Driver $driver, string $shift = 'full', string $from = '2026-12-01', array $data = []): VehicleDuty
    {
        return Duties::give(Business::query()->findOrFail($vehicle->business_id), $data + ['asset_id' => (string) $vehicle->getKey(), 'driver_id' => (string) $driver->getKey(), 'shift' => $shift, 'from_on' => $from], (string) $driver->created_by);
    }

    /** "vehicle code: driver (shift)" of a day. @return list<string> */
    protected function onDay(Business $business, string $day): array
    {
        return Duties::on((string) $business->getKey(), $day)->map(fn (VehicleDuty $d) => $d->vehicle->code.': '.$d->driver->displayName().' ('.$d->shift.')')->all();
    }

    protected function picture(string $name = 'paper.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 1800, 1200);
    }
}
