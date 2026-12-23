<?php

namespace App\Modules\Appointments\Database\Seeders;

use App\Models\Business;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Support\DayPlan;
use App\Modules\Appointments\Support\Visits;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Support\Services;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local demo for M42.02, called by SalonDemoSeeder: a few bookings of the next days and a queue of today. People are invented. Does nothing when there are visits. Added by hand (batch 26). */
final class AppointmentDemo
{
    public static function fill(Business $business): void
    {
        if (Appointment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $services = Services::active($business)->keyBy(fn (SalonService $s) => $s->name_bn);
        $lines = fn (array $names) => array_map(fn (string $n) => ['service_id' => (string) $services[$n]->getKey(), 'staff_id' => null], $names);

        foreach ([[1, 'নাসরিন আক্তার', '+8801911000621', ['ফেসিয়াল', 'ভ্রু প্লাক'], 0], [1, 'রুবিনা ইয়াসমিন', '+8801911000622', ['চুল কাটা (নারী)'], 6], [3, 'তানিয়া সুলতানা', '+8801911000623', ['পার্টি মেকআপ'], 10]] as [$days, $name, $mobile, $what, $which]) {
            $day = CarbonImmutable::now('Asia/Dhaka')->addDays($days)->toDateString();
            $wishes = array_map(fn (string $n) => ['service' => $services[$n], 'minutes' => $services[$n]->minutes, 'staff' => null], $what);
            $starts = DayPlan::of($business, $day)->starts($wishes);

            if ($starts !== []) {
                $time = CarbonImmutable::createFromTimestamp($starts[min($which, count($starts) - 1)], 'Asia/Dhaka')->format('H:i');
                Visits::book($business, ['day' => $day, 'time' => $time, 'lines' => $lines($what), 'name' => $name, 'mobile' => $mobile, 'note' => 'নমুনা তথ্য', 'key' => (string) Str::uuid()], $by);
            }
        }

        $first = Visits::walkIn($business, ['lines' => $lines(['ভ্রু প্লাক']), 'name' => 'শিল্পী বেগম', 'key' => (string) Str::uuid()], $by);
        Visits::start($first);
        Visits::walkIn($business, ['lines' => $lines(['চুল কাটা (নারী)']), 'name' => 'মরিয়ম খাতুন', 'key' => (string) Str::uuid()], $by);
        Visits::walkIn($business, ['lines' => $lines(['ম্যানিকিউর']), 'key' => (string) Str::uuid()], $by);
    }
}
