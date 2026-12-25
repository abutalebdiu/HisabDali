<?php

namespace App\Modules\MyBills\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\MyBills\Support\MyBills;
use App\Modules\MyDays\Models\MyDay;
use App\Modules\MyDays\Support\Days;
use App\Modules\MyPapers\Models\MyPaper;
use App\Modules\MyPapers\Support\Papers;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M56: "নমুনা সহকারী" of রহিম উদ্দিন: four bills, three
 * papers without numbers or pictures, four special days, and the tasks of
 * MyTasksDemo. Every person is invented and marked নমুনা. Safe to run again.
 * Added by hand (batch 34).
 */
class MyDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা সহকারী';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'assistant', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাজার রোড']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            $today = CarbonImmutable::parse(Days::today());
            RecurringBill::query()->exists() || $this->bills($business, $by, $today);
            MyPaper::query()->exists() || $this->papers($business, $by, $today);
            MyDay::query()->exists() || $this->days($business, $by, $today);
            $tasks = 'App\\Modules\\MyTasks\\Database\\Seeders\\MyTasksDemo';
            class_exists($tasks) && $tasks::fill($business, $by);
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo assistant, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private function bills(Business $business, string $by, CarbonImmutable $today): void
    {
        $day = fn (int $ahead) => min(28, $today->addDays($ahead)->day);

        foreach ([['নমুনা: বাসার বিদ্যুৎ', 'electricity', 'variable', 1200_00, $day(2)], ['নমুনা: ইন্টারনেট', 'internet', 'fixed', 800_00, $day(6)], ['নমুনা: রাফির স্কুল', 'school', 'fixed', 1500_00, $day(12)], ['নমুনা: ফ্রিজের কিস্তি', 'instalment', 'fixed', 2500_00, $day(20)]] as [$name, $kind, $how, $paisa, $on]) {
            MyBills::save($business, null, ['name' => $name, 'kind' => $kind, 'amount_kind' => $how, 'paisa' => $paisa, 'day' => $on, 'remind' => 3, 'frequency' => 'monthly', 'ends_on' => $kind === 'instalment' ? $today->addMonths(10)->endOfMonth()->toDateString() : null], $by);
        }
    }

    private function papers(Business $business, string $by, CarbonImmutable $today): void
    {
        foreach ([['passport', 'নমুনা: আব্বা', $today->addDays(70)->toDateString()], ['driving_license', null, $today->addYears(3)->toDateString()], ['nid', null, null]] as [$kind, $whose, $until]) {
            Papers::save($business, null, ['kind' => $kind, 'whose' => $whose, 'expires_on' => $until, 'words' => 'নমুনা তথ্য'], [], [], $by);
        }
    }

    private function days(Business $business, string $by, CarbonImmutable $today): void
    {
        foreach ([['birthday', 'নমুনা: রাফি', $today->addDays(4), 2016], ['wedding', 'নমুনা: আমাদের বিয়ে', $today->addDays(25), 2012], ['birthday', 'নমুনা: আম্মা', $today->addDays(80), null], ['death', 'নমুনা: নানা', $today->addDays(130), 2019]] as [$kind, $name, $on, $year]) {
            Days::add($business, ['kind' => $kind, 'name' => $name, 'day' => $on->day, 'month' => $on->month, 'year' => $on->month === 2 && $on->day === 29 ? null : $year, 'remind' => [0, 1]], $by);
        }
    }
}
