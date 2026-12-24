<?php

namespace App\Modules\Home\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Budgets\Support\Budgets;
use App\Modules\HomeMoney\Support\Entries;
use App\Modules\HomeMoney\Support\Places;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Local demo for M52: "নমুনা নিজের হিসাব" of রহিম উদ্দিন: two months of
 * expenses and income, cash, a bank, bKash and Rocket, and a budget. Every
 * sum is invented. The parts savings, lending and tax lists add theirs by a
 * class with fill(Business, string $userId), which looks itself whether it
 * ran already. Safe to run again. Added by hand (batch 32).
 */
class HomeDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা নিজের হিসাব';

    /** Rows of other parts; one that is not there is left out. */
    private const PARTS = [
        'App\\Modules\\HomeSavings\\Database\\Seeders\\HomeSavingsDemo',
        'App\\Modules\\HomeLending\\Database\\Seeders\\HomeLendingDemo',
        'App\\Modules\\HomeTax\\Database\\Seeders\\HomeTaxDemo',
    ];

    /** kind, heading, taka, days after the first of the month, account, words */
    private const MONTH = [
        ['income', '4030', 42000, 1, '1020', 'নমুনা: বেতন'], ['expense', '5100', 12000, 3, '1020', 'নমুনা: বাসাভাড়া'], ['expense', '5130', 2150, 3, '1010', 'নমুনা: চাল, ডাল, তেল'],
        ['expense', '5110', 1480, 6, '1030', 'নমুনা: বিদ্যুৎ বিল'], ['expense', '5130', 640, 7, '1010', 'নমুনা: মাছ ও সবজি'], ['expense', '5120', 500, 8, '1010', null], ['expense', '5150', 499, 9, '1030', 'নমুনা: ইন্টারনেট'],
        ['income', '4040', 3500, 11, '1030', 'নমুনা: টিউশনি'], ['expense', '5130', 1820, 12, '1010', null], ['expense', '5190', 2500, 14, '1010', 'নমুনা: স্কুলের বেতন'], ['expense', '5170', 850, 16, '1010', 'নমুনা: ওষুধ'],
        ['expense', '5130', 1390, 18, '1010', null], ['expense', '5120', 420, 20, '1010', null], ['expense', '5270', 1000, 22, '1010', 'নমুনা: দান'],
    ];

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'personal', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            Voucher::query()->exists() || $this->fill($business, (string) $owner->getKey());

            foreach (self::PARTS as $part) {
                class_exists($part) && method_exists($part, 'fill') && $part::fill($business, (string) $owner->getKey());
            }
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo book, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private function fill(Business $business, string $by): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $first = $today->startOfMonth()->subMonth();
        $id = fn (string $code) => (string) Account::query()->where('code', $code)->value('id');

        Places::start($business, [$id('1010') => 6500_00, $id('1020') => 38000_00, $id('1030') => 2400_00], $first->subDay()->toDateString(), $by);
        $rocket = Places::add($business, 'mobile_wallet', 'Rocket', null, 1200_00, $first->toDateString(), $by);

        foreach ([$first, $first->addMonth()] as $month) {
            $move = fn (string $from, string $to, int $taka, int $charge, int $after, string $words) => $month->addDays($after)->lte($today)
                ? Places::move($business, ['from' => $from, 'to' => $to, 'paisa' => $taka * 100, 'charge' => $charge * 100, 'day' => $month->addDays($after)->toDateString(), 'words' => $words, 'form_key' => (string) Str::uuid()], $by) : null;
            $move($id('1020'), $id('1010'), 15000, 0, 2, 'নমুনা: ব্যাংক থেকে তোলা');
            $move($id('1030'), $id('1010'), 1000, 15, 15, 'নমুনা: ক্যাশ আউট');

            foreach (self::MONTH as [$kind, $code, $taka, $after, $money, $words]) {
                if ($month->addDays($after)->lte($today)) {
                    Entries::record($business, $kind, ['day' => $month->addDays($after)->toDateString(), 'account_id' => $id($money), 'words' => $words, 'form_key' => (string) Str::uuid(), 'lines' => [['heading' => $id($code), 'paisa' => $taka * 100]]], $by);
                }
            }
        }

        Entries::record($business, Entries::EXPENSE, ['day' => $today->toDateString(), 'account_id' => (string) $rocket->getKey(), 'words' => 'নমুনা: মোবাইল রিচার্জ', 'form_key' => (string) Str::uuid(), 'lines' => [['heading' => $id('5150'), 'paisa' => 100_00]]], $by);
        Budgets::save($business, $today->format('Y-m'), null, ['whole' => 30000_00, $id('5130') => 7000_00, $id('5120') => 1500_00, $id('5170') => 1500_00], null, $by);
    }
}
