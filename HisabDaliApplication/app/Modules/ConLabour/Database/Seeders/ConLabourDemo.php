<?php

namespace App\Modules\ConLabour\Database\Seeders;

use App\Models\Business;
use App\Modules\ConLabour\Support\GangJobs;
use App\Modules\ConLabour\Support\Sheets;
use App\Modules\ConLabour\Support\WageRuns;
use App\Modules\ConLabour\Support\WorkerAdvances;
use App\Modules\ConLabour\Support\Workers;
use App\Modules\ConProjects\Database\Seeders\ContractorDemoSeeder;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M45.03 Demo rows for "ভরসা কনস্ট্রাকশন": six people, three days of attendance, a gang with a fixed price, one time of paying. Called by ContractorDemoSeeder with the business open; safe to run again. Added by hand (batch 28). */
final class ConLabourDemo
{
    public static function fill(Business $business): void
    {
        $school = ContractorDemoSeeder::project($business, ContractorDemoSeeder::SCHOOL);
        $house = ContractorDemoSeeder::project($business, ContractorDemoSeeder::HOUSE);

        if ($school === null || $house === null || Worker::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $today = CarbonImmutable::now('Asia/Dhaka');
        $day = fn (int $back) => $today->subDays($back)->toDateString();
        $add = fn (string $name, string $trade, ?int $taka = null) => (string) Workers::add($business, ['name' => $name, 'trade' => $trade, 'rate' => $taka === null ? null : $taka * 100, 'note' => 'নমুনা'], $by)->party_id;
        $form = fn () => ['key' => (string) Str::uuid(), 'yes' => true, 'rates' => true];
        [$karim, $salam, $rafiq, $moti, $bashir] = [$add('করিম মিয়া', 'mason', 900), $add('আব্দুস সালাম', 'rod', 950), $add('রফিক উদ্দিন', 'helper', 600), $add('মতিউর রহমান', 'helper', 600), $add('বশির আহমেদ', 'carpenter', 1000)];
        $sardar = $add('জব্বার সর্দার', 'sardar');

        Sheets::save($school, $day(4), [$karim => ['mark' => 'full'], $salam => ['mark' => 'full'], $rafiq => ['mark' => 'full']], [], $form(), $by);
        Sheets::save($school, $day(2), [$karim => ['mark' => 'full', 'overtime' => '2', 'overtime_rate' => 15000], $salam => ['mark' => 'half'], $rafiq => ['mark' => 'full']], [['party_id' => $sardar, 'trade' => 'helper', 'headcount' => 6, 'mark' => 'full', 'rate' => 55000]], $form(), $by);
        Sheets::save($house, $day(1), [$bashir => ['mark' => 'full'], $moti => ['mark' => 'full']], [], $form(), $by);
        $job = GangJobs::create($school, ['party_id' => $sardar, 'what' => 'নমুনা: নিচতলার গাঁথুনি', 'unit' => 'বর্গফুট', 'quantity' => '1200', 'rate' => 3500, 'day' => $day(12), 'key' => (string) Str::uuid()], $by);
        GangJobs::work($job, ['day' => $day(3), 'quantity' => '450', 'key' => (string) Str::uuid()], $by);

        $account = WageBook::defaultPaymentAccount(WageBook::paymentAccounts());
        $account === null || WageRuns::pay($business, [$karim => 90000, $salam => 95000, $rafiq => 60000, $sardar => 1000000], ['account_id' => $account, 'day' => $day(1), 'key' => (string) Str::uuid(), 'note' => 'নমুনা', 'project_id' => (string) $school->getKey()], $by);
        // Batch 29: money before the work, not taken off yet.
        $account === null || WorkerAdvances::give(Worker::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $sardar)->firstOrFail(), ['amount' => 500000, 'account_id' => $account, 'day' => $day(1), 'key' => (string) Str::uuid(), 'project' => $school, 'note' => 'নমুনা'], $by);
    }
}
