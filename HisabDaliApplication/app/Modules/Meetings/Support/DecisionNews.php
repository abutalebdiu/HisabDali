<?php

namespace App\Modules\Meetings\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\Meetings\Models\MeetingDecision;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M49.06 In the morning of the last day of a decision, one notice in the app
 * for whoever may write meetings: how many decisions, never their words or a
 * name, and never an SMS. The job looks every hour of the morning. Added by
 * hand (batch 31).
 */
final class DecisionNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) MeetingSettings::get('news_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        if ($hour < $from || $hour >= $before) {
            return 0;
        }

        $today = MeetingSettings::today();
        $since = CarbonImmutable::parse($today)->subDays((int) MeetingSettings::get('news_back_days'))->toDateString();
        $told = 0;

        MeetingDecision::query()->withoutGlobalScope('business')->where('state', MeetingDecision::OPEN)->whereBetween('until_on', [$since, $today])->whereRaw('told_until is distinct from until_on')
            ->orderBy('business_id')->get(['id', 'business_id', 'until_on'])->groupBy('business_id')->each(function (Collection $rows, string $business) use ($today, &$told) {
                // One business that fails does not hold up the others.
                try {
                    $told += self::tell($business, $rows, $today) ? 1 : 0;
                } catch (Throwable $e) {
                    report($e);
                }
            });

        return $told;
    }

    private static function tell(string $id, Collection $rows, string $today): bool
    {
        $business = Business::query()->whereNotIn('status', ['suspended', 'closed'])->find($id);

        if ($business === null || ! CommunityAccess::on($business) || ! MeetingSettings::of($business)['decision_news']) {
            return false;
        }

        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('meetings.news.title');
                $texts['body'][$locale] = (string) trans_choice('meetings.news.body', $rows->count(), ['n' => Display::number($rows->count())]);
            }
        } finally {
            app()->setLocale($now);
        }

        $sent = Notify::send($business, null, CommunityAccess::start($business).'.decision_due', $texts + ['_dedupe' => $id.':'.$today, '_push_dedupe' => $id.':decision_due:'.$today], route('panel.meetings.decisions.index', ['show' => 'open'], false)) > 0;
        // Only this mark, not the day of the last change.
        $sent && MeetingDecision::query()->withoutGlobalScope('business')->whereIn('id', $rows->pluck('id'))->toBase()->update(['told_until' => DB::raw('until_on')]);

        return $sent;
    }
}
