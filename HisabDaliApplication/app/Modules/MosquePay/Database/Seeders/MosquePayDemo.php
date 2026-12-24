<?php

namespace App\Modules\MosquePay\Database\Seeders;

use App\Models\Business;
use App\Modules\Labour\Support\WageBook;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M48.03 Demo rows for the demo mosque: an imam, a muazzin and a khadem, two months written, one paid. Everybody is invented and marked নমুনা. Called by the demo seeder of the mosque with the business open; safe to run again. Added by hand (batch 30). */
final class MosquePayDemo
{
    public static function fill(Business $business, string $by): void
    {
        $account = WageBook::defaultPaymentAccount(WageBook::paymentAccounts());

        if ($account === null || ! MosquePay::own($business) || MosqueStaff::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $today = CarbonImmutable::parse(MosquePay::today());
        $start = $today->startOfMonth()->subMonths(6)->toDateString();
        $people = [];

        foreach ([['নমুনা: মাওলানা আব্দুল হক', 'imam', 7000], ['নমুনা: হাফেজ মোঃ ইব্রাহিম', 'muazzin', 4500], ['নমুনা: জয়নাল আবেদীন', 'khadem', 2500]] as [$name, $post, $taka]) {
            $people[$post] = Staff::add($business, ['name' => $name, 'post' => $post, 'from' => $today->subYears(3)->startOfYear()->toDateString(), 'monthly' => $taka * 100, 'rate_from' => $start, 'pay_day' => 5, 'note' => 'নমুনা তথ্য'], $by);
        }

        foreach ([2, 1] as $back) {
            $month = $today->startOfMonth()->subMonths($back);
            $rows = collect($people)->mapWithKeys(fn (MosqueStaff $s) => [(string) $s->getKey() => ['seen' => (int) Wages::reckon($s->load('rates'), $month->format('Y-m'))['pay']]])->all();
            Wages::write($business, $month->format('Y-m'), $rows, ['day' => $month->endOfMonth()->toDateString(), 'key' => (string) Str::uuid()], $by);
        }

        $first = collect($people)->mapWithKeys(fn (MosqueStaff $s) => [(string) $s->getKey() => (int) Wages::reckon($s, $today->startOfMonth()->subMonths(2)->format('Y-m'))['pay']])->all();
        Pays::pay($business, $first, ['account_id' => $account, 'day' => $today->startOfMonth()->subMonth()->addDays(4)->toDateString(), 'key' => (string) Str::uuid(), 'note' => 'নমুনা'], $by);
        $later = $today->startOfMonth()->addDays(4);
        Pays::pay($business, [(string) $people['imam']->getKey() => 5000_00], ['account_id' => $account, 'day' => ($later->lte($today) ? $later : $today)->toDateString(), 'key' => (string) Str::uuid(), 'note' => 'নমুনা'], $by);
    }
}
