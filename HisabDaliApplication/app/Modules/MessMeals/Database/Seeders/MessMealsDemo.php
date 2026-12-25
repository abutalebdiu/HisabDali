<?php

namespace App\Modules\MessMeals\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessMeals\Support\Meals;
use App\Modules\MessMeals\Support\Turns;
use Carbon\CarbonImmutable;

/**
 * Local demo for M54.02 and M54.03: meals of each day since the members came,
 * until yesterday (today waits to be checked), and bazar turns of two days
 * until the end of this month. Called by Mess\Database\Seeders\MessDemoSeeder.
 * Added by hand (batch 33).
 */
final class MessMealsDemo
{
    /** @param list<MessMember> $members */
    public static function fill(Business $business, User $owner, array $members): void
    {
        $by = (string) $owner->getKey();
        $today = Mess::today();
        $from = max(Meals::firstDay(), $members[0]->joined_on->toDateString());
        $days = [];

        for ($at = CarbonImmutable::parse($from), $n = 0; ($d = $at->toDateString()) < $today; $at = $at->addDay(), $n++) {
            $days[$d] = [];

            // Now and then somebody eats out, has a guest or is away for a few days.
            foreach ($members as $i => $member) {
                $id = (string) $member->getKey();

                if ($i === 3 && $at->day >= 10 && $at->day <= 12) {
                    $days[$d][$id] = ['own' => ['breakfast' => 0, 'lunch' => 0, 'dinner' => 0]];
                } elseif (($n + $i) % 7 === 0) {
                    $days[$d][$id] = ['own' => ['lunch' => 0]];
                } elseif (($n + 2 * $i) % 13 === 0) {
                    $days[$d][$id] = ['guest' => ['dinner' => 100]];
                }
            }
        }

        $days === [] || Meals::checkMany($business, $days, [], $by);

        for ($at = CarbonImmutable::parse($from), $n = 0; $at->toDateString() <= Mess::days(Mess::thisMonth())[1]; $at = $at->addDays(2), $n++) {
            $turn = Turns::add($business, (string) $members[$n % count($members)]->getKey(), $at->toDateString(), $at->addDay()->toDateString(), $by);
            $at->addDay()->toDateString() < $today && Turns::done($business, $turn, true, $by);
        }
    }
}
