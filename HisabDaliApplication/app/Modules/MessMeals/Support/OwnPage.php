<?php

namespace App\Modules\MessMeals\Support;

use App\Models\Business;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\MessMeals\Models\MessMeal;
use Carbon\CarbonImmutable;

/**
 * M54.02, M54.06 What a member sees on his own page: his meals, his account,
 * his next turn, the meals of the whole mess as one number, and two names
 * only, the manager's and who shops. Nothing here may name another member or
 * tell what somebody else eats, gives or owes. Reading only. Added by hand (batch 33).
 */
final class OwnPage
{
    /** @return array<string, mixed> */
    public static function of(Business $business, MessMember $member, string $month): array
    {
        $today = Mess::today();
        $tomorrow = CarbonImmutable::parse($today)->addDay()->toDateString();
        $set = MessSettings::of($business);
        $rows = Meals::of($member, $today, CarbonImmutable::parse($today)->addDays((int) MessSettings::get('back_days'))->toDateString());
        $checked = array_flip(Meals::checkedDays($business, $today, $tomorrow));
        $here = $member->isHere($today);
        $days = [];

        foreach ($here ? [$today, $tomorrow] : [] as $day) {
            if (! $member->isHere($day)) {
                continue;
            }

            $kinds = Counts::kinds($business, substr($day, 0, 7));
            $days[$day] = ['kinds' => $kinds, 'meal' => Meals::proposal($member, $rows[$day] ?? null, $kinds, isset($checked[$day])), 'why' => Meals::whyNot($business, $member, $day),
                'until' => $set['own_until'] === null ? null : Meals::ownUntil($day, (int) $set['own_until'])];
        }

        return [
            'member' => $member, 'here' => $here, 'days' => $days, 'today' => $today, 'tomorrow' => $tomorrow, 'ownMeals' => (bool) $set['own_meals'], 'kinds' => Counts::kinds($business, Mess::thisMonth()), 'usual' => (array) $member->usual,
            'offs' => $here ? self::offs($rows->all()) : [], 'month' => $month, 'own' => MealSheet::ofMember($business, $member, $month), 'all' => $here || $member->left_on->toDateString() >= Mess::days($month)[0] ? Meals::totals($business, $month)['units'] : null,
            'manager' => self::manager($business), 'turn' => $here ? Turns::next($member) : null, 'shops' => $here ? array_map(fn (string $d) => Turns::shopperOn($business, $d), [$today => $today, $tomorrow => $tomorrow]) : [],
            'last' => CarbonImmutable::parse($today)->addDays((int) MessSettings::get('back_days'))->toDateString(),
        ];
    }

    /**
     * Days ahead for which he has stopped all meals, put together: from, until.
     *
     * @param  array<string, MessMeal>  $rows
     * @return list<array{from: string, until: string}>
     */
    private static function offs(array $rows): array
    {
        $out = [];

        foreach ($rows as $day => $row) {
            if (! $row->by_self || array_sum($row->kinds()['own']) + array_sum($row->kinds()['guest']) > 0) {
                continue;
            }

            $last = array_key_last($out);

            if ($last !== null && CarbonImmutable::parse($out[$last]['until'])->addDay()->toDateString() === $day) {
                $out[$last]['until'] = $day;
            } else {
                $out[] = ['from' => $day, 'until' => $day];
            }
        }

        return $out;
    }

    public static function manager(Business $business): string
    {
        return class_exists(\App\Modules\MessPeople\Support\Managers::class) ? \App\Modules\MessPeople\Support\Managers::name($business) : '';
    }
}
