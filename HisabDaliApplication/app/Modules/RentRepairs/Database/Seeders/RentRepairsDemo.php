<?php

namespace App\Modules\RentRepairs\Database\Seeders;

use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Properties\Models\RentHouse;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentRepairs\Models\RentRepair;
use App\Modules\RentRepairs\Support\Costs;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\RentTaxes\Support\Taxes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local demo for M55.06, called by RentDemoSeeder: three repairs (one the tenant pays), costs of a house, a holding tax with two parts paid. Every name is invented. Safe to run again. Added by hand (batch 34). */
final class RentRepairsDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $house = RentHouse::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', 'building')->first();

        if ($house === null || RentRepair::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $today = CarbonImmutable::parse(RentSettings::today());
        $ago = fn (int $days) => $today->subDays($days)->toDateString();
        $unit = fn (string $number) => (string) RentUnit::query()->withoutGlobalScope('business')->where('house_id', $house->getKey())->where('number', $number)->value('asset_id');
        $account = WageBook::defaultPaymentAccount(MoneyAccounts::options());
        $paid = fn (int $taka, int $days, string $words, ?string $who = null) => ['paisa' => $taka * 100, 'day' => $ago($days), 'account_id' => $account, 'words' => 'নমুনা: '.$words, 'who' => $who === null ? null : 'নমুনা: '.$who, 'form_key' => (string) Str::uuid()];

        $tap = Repairs::add($business, ['place' => $unit('A1'), 'kind' => 'water', 'words' => 'নমুনা: রান্নাঘরের কল দিয়ে পানি পড়ে', 'asked_on' => $ago(40), 'state' => 'done', 'done_on' => $ago(38), 'payer' => 'owner'], $userId);
        Costs::write($business, $paid(850, 38, 'নতুন কল', 'মিস্ত্রি বাবুল'), $userId, null, $tap);
        Costs::write($business, $paid(400, 38, 'মজুরি', 'মিস্ত্রি বাবুল'), $userId, null, $tap);
        $glass = Repairs::add($business, ['place' => $unit('B1'), 'kind' => 'door', 'words' => 'নমুনা: জানালার কাচ ভেঙেছে', 'asked_on' => $ago(9), 'state' => 'done', 'done_on' => $ago(6), 'payer' => 'tenant'], $userId);
        Costs::write($business, $paid(1200, 6, 'কাচ ও লাগানো', 'থাই গ্লাস ঘর'), $userId, null, $glass);
        Repairs::add($business, ['place' => (string) $house->getKey(), 'kind' => 'roof', 'words' => 'নমুনা: ছাদের এক কোণে পানি জমে', 'asked_on' => $ago(3), 'state' => 'open', 'payer' => 'owner'], $userId);

        foreach ([['guard', 3500, 24, 'গার্ডের এক মাসের বেতন'], ['cleaning', 1000, 23, 'সিঁড়ি পরিষ্কার'], ['power', 1450, 14, 'সিঁড়ি ও পাম্পের বিদ্যুৎ']] as [$kind, $taka, $days, $words]) {
            Costs::write($business, ['kind' => $kind, 'place' => (string) $house->getKey()] + $paid($taka, $days, $words), $userId);
        }

        // The year of the city runs from July; what is on the paper is invented.
        $july = $today->month >= 7 ? $today->year : $today->year - 1;
        $parts = [];

        foreach ([[$july, 9], [$july, 12], [$july + 1, 3], [$july + 1, 6]] as $i => [$year, $month]) {
            $parts[$i + 1] = ['due_on' => CarbonImmutable::create($year, $month)->endOfMonth()->toDateString(), 'paisa' => 1800_00];
        }

        $tax = Taxes::add($business, ['house_id' => (string) $house->getKey(), 'kind' => 'holding', 'year' => $july.'-'.substr((string) ($july + 1), 2), 'office' => 'নমুনা পৌরসভা', 'words' => 'নমুনা তথ্য, আসল হার বা তারিখ নয়', 'parts' => $parts], $userId);

        foreach ($tax->parts()->with('tax')->limit(2)->get() as $i => $part) {
            Taxes::pay($part, ['paisa' => 1800_00, 'day' => $ago($i === 0 ? 60 : 5), 'account_id' => $account, 'form_key' => (string) Str::uuid()], $userId);
        }
    }
}
