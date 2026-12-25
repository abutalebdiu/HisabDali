<?php

namespace App\Modules\RentTerms\Database\Seeders;

use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentTerms\Support\Agreements;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;

/**
 * Local demo for M55.02 and M55.05: agreements of the five tenants of "নমুনা
 * বাড়িওয়ালা", one that ends in three weeks and one with a rise that is due,
 * and what is held as an advance. Every sum is invented. Called by
 * RentDemoSeeder; safe to run again. Added by hand (batch 34).
 */
final class RentTermsDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (Agreements::query($business)->exists()) {
            return;
        }

        $today = CarbonImmutable::parse(RentSettings::today());
        $month = $today->startOfMonth();
        $cash = WageBook::defaultPaymentAccount(MoneyAccounts::options());
        // Unit => terms of the ones who live there, in the order of their names.
        $terms = [
            'A1' => [['rent' => 9000_00, 'advance' => 18000_00, 'rise_kind' => 'percent', 'rise' => 10.0, 'rise_every' => 12, 'rise_on' => $month->addMonth()->format('Y-m'), 'pays' => 'নমুনা: বিদ্যুৎ ও গ্যাস ভাড়াটিয়া, পানি বাড়িওয়ালা', 'held' => 18000_00]],
            'B1' => [['rent' => 10000_00, 'advance' => 10000_00, 'ends_on' => $today->addDays(21)->toDateString(), 'notice' => 2, 'held' => 10000_00]],
            'দোকান 1' => [['rent' => 6000_00, 'advance' => 50000_00, 'set_off' => 2000_00, 'rise_kind' => 'taka', 'rise' => 500_00, 'rise_every' => 24, 'held' => 40000_00]],
            'রুম 2' => [['rent' => 1800_00, 'advance' => 1800_00, 'held' => 1800_00], ['rent' => 1700_00]],
        ];

        foreach (Tenancies::now($business)->groupBy(fn (RentTenancy $t) => (string) BanglaInput::digits((string) $t->unit->number)) as $number => $here) {
            foreach ($here->values() as $i => $tenancy) {
                $data = $terms[$number][$i] ?? null;

                if ($data === null) {
                    continue;
                }

                Agreements::write($tenancy, array_diff_key($data, ['held' => 1]) + ['starts_on' => $tenancy->from_on->toDateString(), 'due_day' => 10, 'words' => 'নমুনা তথ্য'], $userId);
                // The shop's advance stood before HisabDali; the others gave theirs since.
                match (true) {
                    ! isset($data['held']) => null,
                    isset($data['set_off']) => RentEntries::start($tenancy, $data['held'], 0, ['day' => $month->subMonths(3)->toDateString()], $userId),
                    default => RentEntries::advance($tenancy, $data['held'], ['account_id' => $cash, 'day' => $month->subMonths(3)->toDateString(), 'words' => 'নমুনা'], $userId),
                };
            }
        }
    }
}
