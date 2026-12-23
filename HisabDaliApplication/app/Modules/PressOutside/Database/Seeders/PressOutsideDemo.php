<?php

namespace App\Modules\PressOutside\Database\Seeders;

use App\Models\Business;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressOutside\Support\Outside;
use App\Modules\PressOutside\Support\OutsideBills;
use App\Modules\PressRates\Support\PressSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local demo for M46.05, called by PressDemoSeeder: work given to two suppliers, one is late, one is back and billed. People, quantities and prices are invented. Safe to run again. Added by hand (batch 29). */
final class PressOutsideDemo
{
    public static function fill(Business $business): void
    {
        if (Outside::query($business)->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $day = fn (int $n) => CarbonImmutable::parse(PressSettings::today())->addDays($n)->toDateString();
        $job = fn (string $name) => Jobs::query($business)->where('name', $name)->value('id');
        $give = fn (string $supplier, int $given, int $due, array $rows) => Outside::give($business, ['form_key' => (string) Str::uuid(), 'supplier_name' => $supplier, 'day' => $day($given), 'due_on' => $day($due), 'note' => 'নমুনা তথ্য', 'rows' => $rows], $by);

        $give('নমুনা: রহমান ল্যামিনেশন', -3, -1, [['job_id' => $job('নমুনা: ভিজিটিং কার্ড'), 'kind' => 'k:lamination', 'what' => 'ম্যাট', 'sent' => 1000, 'basis' => 'each', 'price_paisa' => 50]]);
        $memo = $give('নমুনা: সেলিম বাইন্ডিং', -4, -2, [['job_id' => $job('নমুনা: ক্যাশ মেমো'), 'kind' => 'k:binding', 'sent' => 50, 'basis' => 'each', 'price_paisa' => 1500]]);
        $row = (string) $memo->rows[0]->getKey();
        Outside::back($memo, ['form_key' => (string) Str::uuid(), 'day' => $day(-2), 'rows' => [$row => ['good' => 49, 'spoilt' => 1]]], $by);
        OutsideBills::write($business, $memo->party()->firstOrFail(), ['form_key' => (string) Str::uuid(), 'day' => $day(-1), 'bill_no' => 'নমুনা-১২', 'rows' => [$row => 73500]], $by);
    }
}
