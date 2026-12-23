<?php

namespace App\Modules\TravelBookings\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M44.03 One notice a day in the app for an agency: how many instalments
 * are due today (or in the days the agency chose) and how many are late. No
 * names and no sums in it, and never an SMS: messages to travellers are
 * M44.06. Added by hand (batch 27).
 */
final class DueNews
{
    /** @return int agencies told */
    public static function run(): int
    {
        $today = BookingSettings::today();
        $ahead = CarbonImmutable::parse($today)->addDays(30)->toDateString();
        $told = 0;

        foreach (DB::table('travel_dues as d')->join('travel_bookings as b', 'b.id', '=', 'd.booking_id')->whereIn('b.state', TravelBooking::SEATED)->where('d.due_on', '<=', $ahead)->distinct()->orderBy('d.business_id')->pluck('d.business_id') as $id) {
            // One agency that fails does not hold up the others.
            try {
                $told += self::tell((string) $id, $today) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(string $businessId, string $today): bool
    {
        $business = Business::query()->where('status', 'active')->find($businessId);
        $set = $business === null ? null : BookingSettings::of($business);

        if ($set === null || ! $set['booking_notice']) {
            return false;
        }

        $until = CarbonImmutable::parse($today)->addDays($set['booking_remind_days'])->toDateString();
        $counts = ['late' => 0, 'today' => 0, 'soon' => 0];

        foreach (DueList::open($business) as $row) {
            match (true) {
                $row['due_on'] < $today => $counts['late']++,
                $row['due_on'] === $today => $counts['today']++,
                $row['due_on'] <= $until => $counts['soon']++,
                default => null,
            };
        }

        if (array_sum($counts) === 0) {
            return false;
        }

        return Notify::send($business, null, 'travel.instalment_due', self::words(array_filter($counts)) + ['_dedupe' => $businessId.':'.$today, '_push_dedupe' => $businessId.':travel.instalment_due:'.$today], route('panel.travel_payments.index', absolute: false)) > 0;
    }

    /** Title and text in both languages. @param array<string, int> $counts @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(array $counts): array
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('travel_bookings.news.title');
                $texts['body'][$locale] = implode(' ', array_map(fn (string $k, int $n) => (string) __('travel_bookings.news.'.$k, ['n' => Display::number($n)]), array_keys($counts), array_values($counts)));
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }
}
