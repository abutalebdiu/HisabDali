<?php

namespace App\Modules\FlatNotices\Database\Seeders;

use App\Models\Business;
use App\Modules\FlatNotices\Models\FlatNotice;
use App\Modules\FlatNotices\Support\MonthAccounts;
use App\Modules\FlatNotices\Support\Notices;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M50.05 Local demo, called by BuildingDemoSeeder after the costs: two notices and the published account of last month, marked নমুনা. No SMS. Safe to run again. Added by hand (batch 31). */
final class FlatNoticeDemo
{
    public static function fill(Business $business, string $by): void
    {
        if (FlatNotice::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        Notices::save($business, null, ['title' => 'নমুনা: ট্যাংক পরিষ্কারের জন্য পানি থাকবে না', 'body' => "সকাল ৯টা থেকে দুপুর ১টা পর্যন্ত পানি থাকবে না।\nআগে থেকে কিছু পানি ধরে রাখুন। কষ্টের জন্য দুঃখিত।", 'audience' => FlatNotice::ALL, 'from_on' => $today->addDays(3)->toDateString(), 'form_key' => (string) Str::uuid()], $by);
        Notices::save($business, null, ['title' => 'নমুনা: মালিকদের সভা', 'body' => 'আগামী মাসের প্রথম শুক্রবার মাগরিবের পর নিচতলায় সভা হবে। সবাই আসবেন।', 'audience' => FlatNotice::OWNERS, 'from_on' => $today->toDateString(), 'form_key' => (string) Str::uuid()], $by);
        $last = $today->startOfMonth()->subDay()->format('Y-m');
        MonthAccounts::publish($business, $last, ['words' => 'নমুনা হিসাব', 'seen' => MonthAccounts::seal(MonthAccounts::read($business, $last))], $by);
    }
}
