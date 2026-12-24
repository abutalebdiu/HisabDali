<?php

namespace App\Modules\CoopSavings\Database\Seeders;

use App\Models\Business;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopSavings\Models\CoopSavingSheet;
use App\Modules\CoopSavings\Support\Collect;
use App\Modules\CoopSavings\Support\Fines;
use App\Modules\CoopSavings\Support\PayBacks;
use App\Modules\CoopSavings\Support\Rates;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\Sales\Support\SalesBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Local demo for M49.02, called by the demo seeder of the association
 * (CoopMembers) once its members are there: ৳200 a week for eight weeks,
 * somebody who came late with a fine, somebody who did not come, a holiday
 * and one paying back. Rate and fine are invented and marked নমুনা. Safe to
 * run again. Added by hand (batch 30).
 */
final class CoopSavingDemo
{
    public static function fill(Business $business, string $by): void
    {
        $people = Members::active($business)->toBase()->values();

        if ($people->isEmpty() || CoopSavingSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || DuePlans::of($business, DuePlans::SAVING)->isNotEmpty()) {
            return;
        }

        $day = fn (int $weeks) => CarbonImmutable::parse(CoopSettings::today())->subWeeks($weeks)->toDateString();
        $id = fn (Party $p) => (string) $p->getKey();
        $cash = (string) SalesBook::cashAccountId($business);
        CoopSettings::save($business, ['saving_usual_paisa' => 200_00, 'saving_freq' => 'weekly', 'fine_kind' => Fines::DAY, 'fine_paisa' => 10_00, 'fine_after' => 3, 'fine_most_paisa' => 50_00]);
        Collect::old($business, $people->mapWithKeys(fn (Party $p, int $i) => [$id($p) => ['main' => (3 + $i) * 1000_00]])->all(), ['day' => $day(8), 'key' => (string) Str::uuid(), 'note' => 'নমুনা: আগের খাতা থেকে'], $by);
        Rates::many($business, $people->map($id)->all(), 200_00, 'weekly', $day(7), $by);
        Rates::letOffAll($business, $day(4), $day(4), 'নমুনা: ছুটির সপ্তাহ');

        foreach ([7, 6, 5, 3, 2, 1] as $ago) {
            $rows = [];

            foreach (SheetList::rows($business, $people, $day($ago)) as $i => $r) {
                // The last one stopped coming, the third comes every other week.
                if (($i === $people->count() - 1 && $ago < 5) || ($i === 2 && $ago % 2 === 1)) {
                    continue;
                }

                $rows[$r->id] = ['main' => $r->ask, 'fine' => $r->fine['paisa']];
            }

            $rows === [] || Collect::take($business, $rows, ['account_id' => $cash, 'day' => $day($ago), 'key' => (string) Str::uuid(), 'note' => 'নমুনা'], $by);
        }

        PayBacks::ask($business, $people->first(), ['series' => Savings::MAIN, 'sum' => 500_00, 'day' => $day(1), 'account_id' => $cash, 'note' => 'নমুনা: চিকিৎসার জন্য', 'key' => (string) Str::uuid()], $by);
    }
}
