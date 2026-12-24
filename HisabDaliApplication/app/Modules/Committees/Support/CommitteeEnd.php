<?php

namespace App\Modules\Committees\Support;

use App\Models\Business;
use App\Modules\Committees\Models\Committee;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * M48.01 One notice in the app some days before the planned end of a
 * committee, for whoever may see committees: how many days are left, no name
 * of anybody and none of the committee, never an SMS. An end that is changed
 * is told again. The job looks every hour of the morning. Added by hand
 * (batch 29).
 */
final class CommitteeEnd
{
    /** @return int committees told */
    public static function run(): int
    {
        [$from, $before] = (array) CommunitySettings::get('news_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        if ($hour < $from || $hour >= $before) {
            return 0;
        }

        $today = CommunitySettings::today();
        $far = CarbonImmutable::parse($today)->addDays((int) CommunitySettings::get('end_days_max'))->toDateString();
        $told = 0;

        foreach (Committee::query()->withoutGlobalScope('business')->whereNull('ended_on')->whereBetween('until_on', [$today, $far])->whereRaw('told_until is distinct from until_on')->orderBy('id')->lazyById(200) as $committee) {
            // One business that fails does not hold up the others.
            try {
                $told += self::tell($committee, $today) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(Committee $committee, string $today): bool
    {
        $business = Business::query()->whereNotIn('status', ['suspended', 'closed'])->find($committee->business_id);
        $left = (int) $committee->daysLeft($today);

        if ($business === null || ! CommunityAccess::on($business)) {
            return false;
        }

        $set = CommunitySettings::of($business);

        if (! $set['end_notice'] || $left > (int) $set['end_days']) {
            return false;
        }

        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('committees.news.title');
                $texts['body'][$locale] = (string) __('committees.news.'.($left === 0 ? 'today' : 'days'), ['kind' => __('committees.options.kind_short.'.$committee->kind), 'n' => Display::number($left)]);
            }
        } finally {
            app()->setLocale($now);
        }

        $until = $committee->until_on->toDateString();
        $sent = Notify::send($business, null, Committees::mosque($business) ? 'community.committee_end' : CommunityAccess::start($business).'.committee_end', $texts + ['_dedupe' => $committee->getKey().':'.$until, '_push_dedupe' => $committee->getKey().':committee_end:'.$until], route('panel.committees.index', absolute: false)) > 0;
        // Only this mark, not the day of the last change.
        $sent && Committee::query()->withoutGlobalScope('business')->whereKey($committee->getKey())->toBase()->update(['told_until' => $until]);

        return $sent;
    }
}
