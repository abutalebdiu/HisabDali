<?php

namespace App\Modules\HomeSavings\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\HomeSavings\Models\HomeSaving;
use App\Modules\HomeSavings\Support\Savings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local demo for M52.03: a DPS, an FDR that ends soon and a goal in "নমুনা নিজের হিসাব", called by HomeDemoSeeder. Banks and sums are invented. Runs once. Added by hand (batch 32). */
final class HomeSavingsDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (HomeSaving::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $today = CarbonImmutable::parse(Savings::today());
        $before = $today->startOfMonth()->subMonth()->subDay();
        $id = fn (string $code) => (string) Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');
        $save = fn (array $data) => Savings::save($business, null, $data + ['form_key' => (string) Str::uuid(), 'already_on' => $before->toDateString()], $userId);

        $first = $today->startOfMonth()->subMonth()->addDays(4);
        $dps = $save(['kind' => 'dps', 'name' => 'নমুনা: বেতন হিসাবের DPS', 'place' => 'নমুনা ব্যাংক', 'number' => 'DPS-000012345', 'instalment_paisa' => 2000_00, 'from_on' => $before->subYear()->toDateString(), 'until_on' => $before->addYears(4)->toDateString(),
            'pay_freq' => 'monthly', 'pay_from' => $first->toDateString(), 'already_paisa' => 24000_00]);
        // Last month's instalment is written; the one of this month waits for its press.
        Savings::pay($dps, ['amount_paisa' => 2000_00, 'day' => $first->toDateString(), 'for_day' => $first->toDateString(), 'account_id' => $id('1020'), 'form_key' => (string) Str::uuid()], $userId);

        $save(['kind' => 'fdr', 'name' => 'নমুনা: এক বছরের FDR', 'place' => 'নমুনা ব্যাংক', 'number' => 'FDR-000067890', 'expected_paisa' => 54000_00, 'from_on' => $today->addDays(20)->subYear()->toDateString(), 'until_on' => $today->addDays(20)->toDateString(), 'already_paisa' => 50000_00]);
        $save(['kind' => 'goal', 'name' => 'নমুনা: মেয়ের বিয়ে', 'target_paisa' => 300000_00, 'from_on' => $before->toDateString(), 'until_on' => $today->addYears(2)->toDateString(), 'already_paisa' => 35000_00, 'first_paisa' => 1000_00, 'account_id' => $id('1020')]);
    }
}
