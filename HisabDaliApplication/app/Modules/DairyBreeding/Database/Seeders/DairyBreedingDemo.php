<?php

namespace App\Modules\DairyBreeding\Database\Seeders;

use App\Models\Business;
use App\Modules\DairyBreeding\Models\DairyBreeding;
use App\Modules\DairyBreeding\Support\Breeding;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockUnit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M58.03 Part of the demo of a dairy farm (DairyDemoSeeder): one dry and pregnant, one pregnant, one served, a heifer in heat. Everything is invented. Added by hand (batch 35). */
final class DairyBreedingDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (DairyBreeding::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $cows = Cows::all($business)->filter(fn (LivestockUnit $c) => Breeding::fits($c))->groupBy(fn (LivestockUnit $c) => Cows::group($c));
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $key = fn (int $ago) => ['form_key' => (string) Str::uuid(), 'on' => $day($ago), 'note' => 'নমুনা'];

        DB::transaction(function () use ($cows, $day, $key, $userId) {
            foreach ($cows->get('dry', collect())->take(1) as $cow) {
                Breeding::known($cow, $key(22) + ['expected_on' => $day(-38)], $userId);
            }

            // The one longest in milk was served first.
            foreach ($cows->get('milking', collect())->sortBy(fn (LivestockUnit $c) => $c->dairy?->in_milk_since)->values()->take(2) as $i => $cow) {
                Breeding::serve($cow, $key($i === 0 ? 62 : 19) + ['way' => 'ai', 'semen' => 'ফ্রিজিয়ান (নমুনা)', 'by_whom' => 'এআই কর্মী (নমুনা)'], $userId);
                $i === 0 && Breeding::check($cow, $key(24) + ['yes' => true], $userId);
            }

            foreach ($cows->get('heifer', collect())->take(1) as $cow) {
                Breeding::heat($cow, $key(2), $userId);
            }
        });
    }
}
