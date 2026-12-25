<?php

namespace App\Modules\MessMeals\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessMeals\Models\MessTurn;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M54.03 The evening before a turn begins, one notice in the app to who has
 * it and holds a login. It names nobody and no sum, and there is no SMS. The
 * job looks several times in the evening; a turn is told of once. Added by
 * hand (batch 33).
 */
final class TurnNews
{
    /** @return int people told */
    public static function run(): int
    {
        $told = 0;
        $day = CarbonImmutable::parse(Mess::today())->addDay()->toDateString();

        MessTurn::query()->withoutGlobalScope('business')->where('from_on', $day)->whereNull('done_at')->whereNull('told_at')->with('member.membership')
            ->chunkById(200, function ($turns) use (&$told, $day) {
                $businesses = Business::query()->whereIn('id', $turns->pluck('business_id')->unique())->get()->keyBy(fn (Business $b) => (string) $b->getKey());

                foreach ($turns as $turn) {
                    $business = $businesses[(string) $turn->business_id] ?? null;
                    $login = $turn->member?->membership;

                    if ($business === null || ! Mess::on($business) || in_array($business->status, ['suspended', 'closed'], true) || $login?->user_id === null || $login->status !== Membership::ACTIVE || ! $turn->member->isHere($day)) {
                        continue;
                    }

                    try {
                        // First the mark, so that two jobs at once tell of it once.
                        DB::table('mess_turns')->where('id', $turn->getKey())->whereNull('told_at')->update(['told_at' => now()]) === 1 && self::tell($business, $turn, (string) $login->user_id) && $told++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    private static function tell(Business $business, MessTurn $turn, string $userId): bool
    {
        $texts = [];
        $now = app()->getLocale();
        $one = $turn->from_on->equalTo($turn->until_on);

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = __('mess_turns.notice.title');
                $texts['body'][$locale] = __('mess_turns.notice.'.($one ? 'body' : 'body_days'), ['from' => MealWords::day($turn->from_on->toDateString()), 'until' => MealWords::day($turn->until_on->toDateString())]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, $userId, 'mess.turn', $texts + ['_dedupe' => $turn->getKey().':'.$turn->from_on->toDateString().':'.$turn->member_id], route('panel.my_mess.index', absolute: false)) > 0;
    }
}
