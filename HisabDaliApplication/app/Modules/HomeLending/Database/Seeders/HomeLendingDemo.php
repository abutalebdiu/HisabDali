<?php

namespace App\Modules\HomeLending\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\HomeLending\Support\Lending;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local demo for M52.04: money lent and borrowed in "নমুনা নিজের হিসাব", called by HomeDemoSeeder. People and sums are invented. Runs once. Added by hand (batch 32). */
final class HomeLendingDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (Lending::query($business)->exists()) {
            return;
        }

        $today = CarbonImmutable::parse(Lending::today());
        $cash = (string) Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
        $bank = (string) Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1020')->value('id');
        $add = fn (array $data) => Lending::add($business, $data + ['form_key' => (string) Str::uuid()], $userId);

        $lent = $add(['side' => 'lent', 'new_name' => 'নমুনা রফিক', 'amount_paisa' => 3000_00, 'day' => $today->subDays(20)->toDateString(), 'account_id' => $bank, 'back' => 'once', 'return_on' => $today->addDays(10)->toDateString(), 'words' => 'নমুনা: দরকারে নিয়েছে']);
        Lending::back($lent, ['amount_paisa' => 1000_00, 'day' => $today->subDays(5)->toDateString(), 'account_id' => $cash, 'form_key' => (string) Str::uuid()], $userId);
        $add(['side' => 'borrowed', 'new_name' => 'নমুনা খালা', 'amount_paisa' => 6000_00, 'day' => $today->subMonths(3)->toDateString(), 'opening' => true, 'back' => 'parts', 'parts' => 3, 'every' => 'monthly', 'first_on' => $today->addDays(12)->toDateString()]);
    }
}
