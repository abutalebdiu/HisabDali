<?php

namespace App\Modules\Hr\Database\Seeders;

use App\Models\BusinessModule;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrPost;
use App\Modules\Hr\Models\HrShift;
use App\Modules\Hr\Support\AttendanceWriter;
use App\Modules\Hr\Support\Employees;
use App\Modules\Labour\Database\Seeders\LabourDemoSeeder;
use App\Modules\Labour\Models\Worker;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M79.01 and M79.02 on the demo farm "রহিম খামার": M79 is
 * switched on, one shift, two posts, two new employees, one worker of the
 * wage sheet taken over, and the last six days of attendance. Runs after
 * LabourDemoSeeder; safe to run again: it stops when the farm has employees.
 * Added by hand (batch 18).
 */
class HrDemoSeeder extends Seeder
{
    public function run(): void
    {
        $business = LabourDemoSeeder::farm();

        if ($business === null || Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        BusinessModule::query()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M79'], ['enabled' => true]);
        LabourDemoSeeder::open($business);
        $by = (string) $business->owner_id;

        try {
            $shift = HrShift::query()->create(['name' => 'দিনের শিফট', 'starts_at' => '08:00', 'ends_at' => '17:00', 'grace_minutes' => 15, 'is_default' => true, 'active' => true]);
            $keeper = HrPost::query()->create(['kind' => 'post', 'name' => 'হিসাবরক্ষক', 'active' => true]);
            $guard = HrPost::query()->create(['kind' => 'post', 'name' => 'পাহারাদার', 'active' => true]);
            $joined = Carbon::now('Asia/Dhaka')->subMonths(3)->startOfMonth()->toDateString();
            $rows = [
                Employees::create($business, ['name' => 'সালমা খাতুন', 'mobile' => '+8801911000411', 'post_id' => $keeper->getKey(), 'pay_kind' => 'monthly', 'joined_on' => $joined, 'emergency_name' => 'করিম উদ্দিন', 'emergency_relation' => 'ভাই', 'emergency_mobile' => '+8801911000412'], null, $by),
                Employees::create($business, ['name' => 'হাবিবুর রহমান', 'mobile' => '+8801911000413', 'post_id' => $guard->getKey(), 'pay_kind' => 'monthly', 'joined_on' => $joined, 'shift_id' => $shift->getKey()], null, $by),
            ];

            if ($worker = Worker::query()->active()->with('party')->get()->sortBy(fn (Worker $w) => $w->name())->first()) {
                Employees::takeOver($business, $worker, $by);
            }

            [$salma, $habib] = array_map(fn (Employee $e) => $e->load('business'), $rows);

            foreach (range(6, 1) as $ago) {
                $day = Carbon::now('Asia/Dhaka')->subDays($ago);

                if ($day->isFriday()) {
                    continue;
                }

                AttendanceWriter::day($salma, $day->toDateString(), ['mark' => 'auto', 'in' => $ago === 3 ? '08:40' : '07:55', 'out' => $ago === 2 ? '18:00' : '17:05', 'note' => null], 'নমুনা তথ্য', $by);
                AttendanceWriter::day($habib, $day->toDateString(), ['mark' => $ago === 4 ? 'leave' : 'present', 'in' => null, 'out' => null, 'note' => null], 'নমুনা তথ্য', $by);
            }
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }
}
