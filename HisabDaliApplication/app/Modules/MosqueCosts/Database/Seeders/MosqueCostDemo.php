<?php

namespace App\Modules\MosqueCosts\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Funds\Support\Funds;
use App\Modules\MosqueCosts\Models\MosqueProject;
use App\Modules\MosqueCosts\Support\Costs;
use App\Modules\MosqueCosts\Support\Projects;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * M48.04 Local demo, called by MosqueDemoSeeder after the funds and the
 * donations: the usual costs of the last months, help out of zakat, and a
 * building project. Sums are invented and marked নমুনা. Safe to run again.
 * Added by hand (batch 30).
 */
final class MosqueCostDemo
{
    public static function fill(Business $business, string $by): void
    {
        if (MosqueProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $first = $today->startOfMonth()->subMonths(3);
        $cash = (string) Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
        $funds = Funds::active($business);
        $building = $funds->firstWhere('kind', 'building')?->getKey();
        $write = fn (string $kind, int $taka, CarbonImmutable $day, string $words, array $more = []) => $day->lte($today) ? Costs::record($business, $more + ['kind' => $kind, 'paisa' => $taka * 100, 'day' => $day->toDateString(), 'account_id' => $cash, 'fund_id' => null, 'words' => 'নমুনা: '.$words, 'form_key' => (string) Str::uuid()], $by) : null;

        for ($m = 0; $m < 4; $m++) {
            $month = $first->addMonths($m);
            $write('electricity', [2150, 1980, 1740, 1620][$m], $month->addDays(9), 'মাসের বিদ্যুৎ বিল');
            $write('cleaning', 600, $month->addDays(4), 'ঝাড়ু, ফিনাইল');
        }

        $write('repair', 1800, $first->addMonth()->addDays(14), 'অজুখানার কল বদল');
        $write('gathering', 5500, $first->addMonths(2)->addDays(17), 'মাহফিলের প্যান্ডেল ও মাইক');

        if (($zakat = $funds->firstWhere('kind', 'zakat')?->getKey()) !== null && Funds::money((string) $business->getKey(), (string) $zakat) >= 3000_00) {
            $write('help', 3000, $today->startOfMonth()->subDay(), 'চিকিৎসার জন্য', ['fund_id' => (string) $zakat, 'people' => 2]);
        }

        $project = Projects::save($business, null, ['name' => 'নমুনা: দোতলার ছাদ ঢালাই', 'fund_id' => $building, 'budget_paisa' => 350000_00, 'starts_on' => $first->addMonth()->toDateString(), 'ends_on' => $today->addMonths(4)->toDateString(), 'notes' => 'নমুনা তথ্য', 'started' => true, 'form_key' => (string) Str::uuid()], $by);

        foreach ([[38000, 35, 'রড ৮০০ কেজি'], [21500, 28, 'সিমেন্ট ৪০ বস্তা'], [12000, 20, 'মিস্ত্রির মজুরি']] as [$taka, $ago, $words]) {
            $write('building', $taka, $today->subDays($ago), $words, ['project_id' => (string) $project->getKey(), 'fund_id' => $building]);
        }
    }
}
