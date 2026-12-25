<?php

namespace App\Modules\MyTasks\Database\Seeders;

use App\Models\Business;
use App\Modules\MyTasks\Models\MyTask;
use App\Modules\MyTasks\Support\Tasks;
use App\Modules\MyTasks\Support\TaskSettings;
use Carbon\CarbonImmutable;

/** M56.03 Tasks for the assistant of the demo (called by MyDemoSeeder); does nothing when there are some already. Invented. Added by hand (batch 34). */
final class MyTasksDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (MyTask::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $today = CarbonImmutable::parse(TaskSettings::today());
        $on = fn (int $days) => $today->addDays($days)->toDateString();

        foreach ([
            ['title' => 'ব্যাংক থেকে চেক বই আনা', 'day' => $on(-2)],
            ['title' => 'ছোট মামাকে ফোন', 'day' => $on(0), 'time' => '20:30', 'remind' => 'at', 'list' => 'বাসা'],
            ['title' => 'ছাদের পানির ট্যাংক পরিষ্কার', 'day' => $on(1), 'time' => '09:00', 'remind' => 'evening', 'priority' => 'important', 'list' => 'বাসা', 'steps' => ['মিস্ত্রিকে বলা', 'ট্যাংক খালি করা', 'ব্লিচিং পাউডার কেনা']],
            ['title' => 'অফিসের ছুটির দরখাস্ত', 'day' => $on(4), 'list' => 'অফিস', 'words' => 'দুই দিনের ছুটি লাগবে'],
            ['title' => 'বারান্দার জন্য ফুলের টব দেখা'],
            ['title' => 'সকালে হাঁটা', 'time' => '06:30', 'remind' => 'at', 'rule' => ['freq' => 'daily', 'interval' => 1]],
            ['title' => 'গাছে পানি ও সার', 'rule' => ['freq' => 'weekly', 'interval' => 1, 'by_weekday' => ['fri', 'mon']], 'list' => 'বাসা'],
            ['title' => 'গ্যাসের চুলা দেখানো', 'day' => $on(20), 'rule' => ['freq' => 'monthly', 'interval' => 3], 'remind' => 'evening'],
        ] as $row) {
            Tasks::add($business, $row, $userId);
        }
    }
}
