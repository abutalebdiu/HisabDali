<?php

namespace App\Modules\TravelReminders\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M44.06 One notice a day at most in the app for an agency: groups that
 * leave in 30, 7 or 1 days (as it chose), each with the number of people
 * whose papers are not in order. Only the number: that a certain paper ends
 * is already told by M34 (Documents\Support\ExpiryReminders), instalments by
 * TravelBookings\Support\DueNews. No name of a traveller in it. Added by
 * hand (batch 28).
 */
final class AheadNews
{
    /** Groups named in one notice; the others are only counted. */
    private const NAMED = 3;

    /** @return int agencies told */
    public static function run(): int
    {
        $most = Ahead::day((int) ReminderSettings::get('days_max'));
        $told = 0;

        foreach (DB::table('travel_groups')->whereIn('state', [TravelGroup::PLANNED, TravelGroup::ACTIVE])->whereBetween('departs_on', [Ahead::day(1), $most])->distinct()->orderBy('business_id')->pluck('business_id') as $id) {
            // One agency that fails does not hold up the others.
            try {
                $told += self::tell((string) $id) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(string $businessId): bool
    {
        $business = Business::query()->where('status', 'active')->find($businessId);
        $set = $business === null ? null : ReminderSettings::of($business);

        if ($set === null || (int) $set['notice'] !== 1 || ($steps = ReminderSettings::steps($set)) === []) {
            return false;
        }

        $groups = TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('state', [TravelGroup::PLANNED, TravelGroup::ACTIVE])
            ->whereIn('departs_on', array_map(Ahead::day(...), $steps))->with('package')->orderBy('departs_on')->orderBy('name')->get();
        $counts = Ahead::counts($business, $groups);
        // A group nobody has booked is no news.
        $rows = $groups->filter(fn (TravelGroup $g) => $counts[(string) $g->getKey()]['people'] > 0)->map(fn (TravelGroup $g) => ['name' => $g->name, 'days' => Ahead::left(CarbonImmutable::parse($g->departs_on))] + $counts[(string) $g->getKey()])->values()->all();

        if ($rows === []) {
            return false;
        }

        $today = ReminderSettings::today();

        return Notify::send($business, null, 'travel.ahead', self::words($rows) + ['_dedupe' => $businessId.':'.$today, '_push_dedupe' => $businessId.':travel.ahead:'.$today], route('panel.travel_reminders.index', absolute: false)) > 0;
    }

    /** Title and text in both languages. @param list<array{name: string, days: int, people: int, lacking: int}> $rows @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(array $rows): array
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $lines = array_map(fn (array $r) => (string) __('travel_reminders.news.'.($r['days'] === 1 ? 'tomorrow' : 'group'), ['name' => $r['name'], 'days' => Display::number($r['days']), 'people' => Display::number($r['people'])])
                    .' '.($r['lacking'] > 0 ? trans_choice('travel_reminders.news.lacking', $r['lacking'], ['n' => Display::number($r['lacking'])]) : __('travel_reminders.news.in_order')), array_slice($rows, 0, self::NAMED));
                $texts['title'][$locale] = (string) __('travel_reminders.news.title');
                $texts['body'][$locale] = implode(' ', array_filter([...$lines, count($rows) > self::NAMED ? (string) __('travel_reminders.news.more', ['n' => Display::number(count($rows) - self::NAMED)]) : null]));
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }
}
