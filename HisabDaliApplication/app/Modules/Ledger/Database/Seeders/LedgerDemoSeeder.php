<?php

namespace App\Modules\Ledger\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\OwnAccounts;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Local demo books (M13.01, M13.11, M04.06). Sets up the chart of
 * accounts for every business that has none (BusinessBooks::setUp, by
 * business type), then posts two weeks of a small shop's money for
 * "রহিম ট্রেডার্স" (PortalDemoSeeder): opening cash and bKash, cash and
 * bKash sales, a credit sale to a party, rent, electricity, a bKash
 * charge, tea for customers, an owner withdrawal and an own expense
 * heading "পাহারাদার খরচ" (5300).
 *
 * Run after AccountHeadsSeeder and PortalDemoSeeder. Safe to run again:
 * each demo entry has a fixed source, so posting it again returns the
 * first entry (FR-M13.11-04).
 */
class LedgerDemoSeeder extends Seeder
{
    public function run(): void
    {
        Business::query()->orderBy('created_at')->each(function (Business $business) {
            if (! Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
                BusinessBooks::setUp($business);
            }
        });

        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();

        if ($shop?->status === 'active') {
            $this->shop($shop);
        } elseif ($shop) {
            $this->command?->warn('LedgerDemoSeeder: রহিম ট্রেডার্স is not active; no demo entries posted.');
        }
    }

    private function shop(Business $shop): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->value('id');
        $today = Carbon::parse(LedgerReport::today());
        $day = fn (int $ago) => $today->copy()->subDays($ago)->toDateString();
        $tk = fn (int|float $taka) => (int) round($taka * 100);

        $guard = Account::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('name_bn', 'পাহারাদার খরচ')->first()
            ?? OwnAccounts::create($shop, 'expense', 'পাহারাদার খরচ', 'Night guard', $owner);

        $nasir = Party::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('name', 'নাসির পাইকার')->value('id');

        $entries = [
            ['opening', 14, 'শুরুর ক্যাশ ও বিকাশ', ['1010' => ['debit' => $tk(50000)], '1030' => ['debit' => $tk(15000)], '3030' => ['credit' => $tk(65000)]]],
            ['sale-cash-1', 13, 'দিনের নগদ বিক্রি', ['1010' => ['debit' => $tk(12500)], '4010' => ['credit' => $tk(12500)]]],
            ['sale-bkash-1', 12, 'বিকাশে বিক্রি', ['1030' => ['debit' => $tk(3200)], '4010' => ['credit' => $tk(3200)]]],
            ['rent', 10, 'দোকান ভাড়া, এই মাস', ['5100' => ['debit' => $tk(8000)], '1010' => ['credit' => $tk(8000)]]],
            ['electricity', 9, 'বিদ্যুৎ বিল বিকাশে', ['5110' => ['debit' => $tk(1450)], '5220' => ['debit' => $tk(25)], '1030' => ['credit' => $tk(1475)]]],
            ['delivery', 7, 'হোম ডেলিভারি চার্জ', ['1010' => ['debit' => $tk(600)], '4030' => ['credit' => $tk(600)]]],
            ['tea', 6, 'ক্রেতাদের চা-নাস্তা', ['5170' => ['debit' => $tk(350)], '1010' => ['credit' => $tk(350)]]],
            ['sale-cash-2', 4, 'দিনের নগদ বিক্রি', ['1010' => ['debit' => $tk(9875.50)], '4010' => ['credit' => $tk(9875.50)]]],
            ['drawings', 3, 'মালিকের সংসার খরচ', ['3020' => ['debit' => $tk(5000)], '1010' => ['credit' => $tk(5000)]]],
        ];

        if ($guard) {
            $entries[] = ['guard', 2, 'রাতের পাহারাদারের বেতন', [$guard->code => ['debit' => $tk(1500)], '1010' => ['credit' => $tk(1500)]]];
        }

        if ($nasir) {
            $entries[] = ['sale-credit-1', 1, 'নাসির পাইকারকে বাকিতে বিক্রি', [
                '1100' => ['debit' => $tk(2400), 'party_id' => $nasir],
                '4010' => ['credit' => $tk(2400)],
            ]];
        }

        foreach ($entries as [$id, $ago, $memo, $lines]) {
            Posting::post(
                business: $shop,
                date: $day($ago),
                lines: $lines,
                source: ['type' => 'demo_seed', 'id' => 'rahim-'.$id],
                memo: $memo,
                channel: Posting::SYSTEM,
                rule: 'demo.v1',
                userId: $owner,
            );
        }
    }
}
