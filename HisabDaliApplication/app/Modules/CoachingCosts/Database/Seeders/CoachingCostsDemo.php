<?php

namespace App\Modules\CoachingCosts\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CoachingCosts\Support\Costs;
use App\Modules\EduBatches\Models\EduBatch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * M74.05 Demo costs of "নমুনা কোচিং সেন্টার": rent and power of the last two
 * months, sheets for one batch, a leaflet, and this month's power bill still
 * owed. Everything is invented and marked নমুনা; nothing is written when a
 * cost is there already. Called by CoachingDemoSeeder. Added by hand (batch 44).
 */
final class CoachingCostsDemo
{
    public static function fill(Business $b, string $userId): void
    {
        $cash = Account::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('code', '1010')->value('id');

        if ($cash === null || Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'expense')->whereNotNull('meta->coaching_cost')->exists()) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Dhaka');
        $first = $today->startOfMonth();
        $batches = Costs::batches($b)->values();
        $write = fn (string $kind, int $taka, CarbonImmutable $day, string $words, ?EduBatch $batch = null, ?string $owed = null) => Costs::write($b, [
            'kind' => $kind, 'paisa' => $taka * 100, 'day' => min($day->toDateString(), $today->toDateString()), 'words' => $words, 'batch' => $batch?->getKey(), 'form_key' => (string) Str::uuid(),
        ] + ($owed === null ? ['pay' => 'now', 'account_id' => (string) $cash] : ['pay' => 'owed', 'who' => $owed]), $userId);

        foreach ([1, 0] as $back) {
            $month = $first->subMonths($back);
            $write('rent', 1500, $month->addDays(4), 'নমুনা: দুই রুমের ভাড়া');
            $back === 1 ? $write('power', 300, $month->addDays(9), 'নমুনা: বিদ্যুৎ বিল') : $write('power', 320, $month->addDays(9), 'নমুনা: বিদ্যুৎ বিল', null, 'নমুনা বিদ্যুৎ অফিস');
        }

        $write('sheet', 250, $first->subMonth()->addDays(14), 'নমুনা: মডেল টেস্টের শিট', $batches->first());
        $write('promo', 200, $first->subMonth()->addDays(2), 'নমুনা: লিফলেট ছাপা');
    }
}
