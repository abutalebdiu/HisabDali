<?php

namespace App\Modules\MosqueAssets\Database\Seeders;

use App\Models\Business;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\Assets\Support\AssetTypes;
use App\Modules\Labour\Support\WageBook;
use App\Modules\MosqueAssets\Models\MosqueAsset;
use App\Modules\MosqueAssets\Support\Register;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M48.07 Demo rows for the demo mosque: its ground, a graveyard, a shop let out and some things, all invented and marked নমুনা; the numbers of deeds are no real ones. Called by the demo seeder of the mosque with the business open; safe to run again. Added by hand (batch 30). */
final class MosqueAssetsDemo
{
    public static function fill(Business $business, string $by): void
    {
        if (! AssetTypes::exists('equipment') || MosqueAsset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Dhaka');
        $year = $today->subYears(1)->endOfYear()->subDays(10)->toDateString();
        $area = fn (float $value) => AreaUnits::factor(AreaUnits::base(), $business) === null ? [] : ['area_value' => $value, 'area_unit' => AreaUnits::base()];
        $add = fn (string $type, string $name, array $own, array $core = []) => Register::save($business, null, $type, $core + ['name' => $name, 'notes' => 'নমুনা তথ্য'], $own, $by);
        $waqf = ['came' => 'waqf', 'came_by' => 'নমুনা: মরহুম কলিমুদ্দিন সরকার', 'came_on' => '1984-03-01', 'mouza' => 'নমুনা মৌজা', 'khatian' => '000', 'mutawalli' => 'নমুনা: হাজী আব্দুল মালেক'];
        $add('land', 'নমুনা: মসজিদের জায়গা', $waqf + ['dag' => '0001', 'deed_no' => '0000', 'deed_on' => '1984-03-05', 'used_for' => 'mosque'], $area(8));
        $add('land', 'নমুনা: কবরস্থান', $waqf + ['dag' => '0002, 0003', 'used_for' => 'graveyard'], $area(20.5));
        $shop = $add('building', 'নমুনা: ১ নম্বর দোকান', ['came' => 'gift', 'came_on' => '2015-01-01', 'used_for' => 'rent', 'used_by' => 'নমুনা: করিম স্টোর', 'rent_paisa' => 2000_00, 'rent_per' => 'month', 'rent_from' => $today->startOfYear()->toDateString(), 'rent_words' => 'মাসের ১০ তারিখের মধ্যে']);

        foreach ([['নমুনা: সিলিং ফ্যান', 12, 'নিচতলা', 'good'], ['নমুনা: মাইক ও সাউন্ড', 1, 'মিম্বরের পাশে', 'repair'], ['নমুনা: জায়নামাজ ও মাদুর', 25, 'নিচতলা', 'good']] as [$name, $pieces, $at, $state]) {
            $add('equipment', $name, ['came' => 'gift', 'pieces' => $pieces, 'kept_at' => $at, 'condition' => $state, 'looked_on' => $year]);
        }

        $account = WageBook::defaultPaymentAccount(WageBook::paymentAccounts());

        foreach ($account === null ? [] : [2, 1] as $back) {
            Register::income($business, $shop, ['day' => $today->startOfMonth()->subMonths($back)->addDays(9)->toDateString(), 'paisa' => 2000_00, 'account_id' => $account, 'words' => 'নমুনা: দোকানের ভাড়া', 'key' => (string) Str::uuid()], $by);
        }
    }
}
