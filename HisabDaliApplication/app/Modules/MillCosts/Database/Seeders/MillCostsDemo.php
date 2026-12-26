<?php

namespace App\Modules\MillCosts\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\MillCosts\Support\Costs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local demo for M61.05: six costs of last month and this one, invented and marked নমুনা. Called by the demo of the rice mill, with its owner signed in. Safe to run again. Added by hand (batch 37). */
final class MillCostsDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');

        if ($cash === '' || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('meta->mill_cost->kind')->exists()) {
            return;
        }

        $today = CarbonImmutable::parse(Costs::today());
        $last = $today->startOfMonth()->subDays(12)->toDateString();
        $parts = Costs::parts($business);

        // day, button, for which, taka, to whom (null: paid at once), words
        foreach ([[$last, 'power', 'mill', 18500, 'পল্লী বিদ্যুৎ অফিস (নমুনা)', 'গত মাসের বিল (নমুনা)'], [$last, 'power', 'storage', 42000, 'পল্লী বিদ্যুৎ অফিস (নমুনা)', 'গত মাসের বিল (নমুনা)'], [$last, 'labour', 'both', 24000, null, 'চাতাল ও লোডিং (নমুনা)'],
            [$today->toDateString(), 'fuel', 'mill', 3600, null, 'ডিজেল ৩০ লিটার (নমুনা)'], [$today->toDateString(), 'sacks', 'mill', 5200, null, 'বস্তা ও সুতা (নমুনা)'], [$today->toDateString(), 'repair', 'storage', 2800, 'হাসান মিস্ত্রি (নমুনা)', 'কুলিং ফ্যান (নমুনা)']] as [$day, $kind, $part, $taka, $who, $words]) {
            Costs::write($business, [
                'form_key' => (string) Str::uuid(), 'kind' => $kind, 'part' => in_array($part, $parts, true) ? $part : $parts[0], 'paisa' => $taka * 100, 'day' => $day, 'pay' => $kind === 'repair' ? 'owed' : 'now', 'account_id' => $cash, 'who' => $who, 'words' => $words,
            ], $userId);
        }
    }
}
