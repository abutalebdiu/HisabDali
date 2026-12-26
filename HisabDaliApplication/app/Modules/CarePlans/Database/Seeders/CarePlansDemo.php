<?php

namespace App\Modules\CarePlans\Database\Seeders;

use App\Models\Business;
use App\Modules\CarePlans\Models\CarePlan;
use App\Modules\CarePlans\Models\CareTask;
use App\Modules\CarePlans\Support\CareDrafts;
use App\Modules\CarePlans\Support\CarePlans;
use App\Modules\CarePlans\Support\CareSettings;
use App\Modules\CarePlans\Support\CareTasks;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\PoultryFlocks\Support\Flocks;
use Illuminate\Support\Str;

/**
 * M57.03, M58.04 Local demo only: the sample plans on the flocks and cows of
 * the two demo farms, some days given already. Called by PoultryDemoSeeder
 * and DairyDemoSeeder with the business open. Twice does nothing. Added by
 * hand (batch 35).
 */
final class CarePlansDemo
{
    public static function poultry(Business $business, string $userId): void
    {
        if (CarePlan::query()->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $plans = collect(['broiler', 'layer'])->mapWithKeys(fn (string $k) => [$k => CarePlans::save($business, null, ['is_usual' => true] + CareDrafts::get($k), $userId)]);

        foreach (Flocks::running($business) as $flock) {
            $use = Flocks::use($flock);

            // Of the young flock the days that are over were given on their day; an old one begins now.
            isset($plans[$use]) && CarePlans::start($flock, (string) $plans[$use]->getKey(), $userId, $use === 'broiler' ? $flock->operation->starts_on->toDateString() : null);
            self::given($flock, $userId);
        }
    }

    public static function dairy(Business $business, string $userId): void
    {
        if (CarePlan::query()->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $plan = CarePlans::save($business, null, ['is_usual' => true] + CareDrafts::get('cow'), $userId);
        $steps = $plan->steps->keyBy('name');
        $day = fn (int $n) => now('Asia/Dhaka')->addDays($n)->toDateString();
        $cows = Cows::all($business)->filter(fn (LivestockUnit $u) => CarePlans::kindOf($u) === 'cow');

        // One is due today for all of them, the others later.
        foreach ($cows as $cow) {
            CarePlans::start($cow, (string) $plan->getKey(), $userId, null, $steps->values()->mapWithKeys(fn ($s, int $i) => [(string) $s->getKey() => $day([0, 12, 40, 75][$i] ?? 90)])->all());
        }

        $cows->isEmpty() || CareTasks::add(collect([$cows->first()]), null, ['form_key' => (string) Str::uuid(), 'kind' => 'worming', 'name' => 'কৃমির ওষুধ (নমুনা)', 'due_on' => $day(3)], $userId);
    }

    private static function given(LivestockBatch $flock, string $userId): void
    {
        foreach (CareTask::query()->where('livestock_batch_id', $flock->getKey())->where('state', CareTask::OPEN)->where('due_on', '<', CareSettings::today())->with(['unit.asset', 'batch.operation'])->orderBy('due_on')->get() as $task) {
            CareTasks::give(collect([$task]), collect([$flock->unit]), $flock, ['form_key' => (string) Str::uuid(), 'kind' => $task->kind, 'name' => $task->name, 'done_on' => $task->due_on->toDateString(), 'source' => 'none', 'by_whom' => 'নমুনা'], $userId);
        }
    }
}
