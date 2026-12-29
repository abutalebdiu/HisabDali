<?php

namespace App\Modules\EventBookings\Support;

use App\Models\Business;
use App\Modules\EventBookings\Models\EventBooking;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M68.01, M68.03 Settings of who books events: kept as businesses.settings
 * "event_bookings", and limits that are config only (config
 * hisabdali.event_bookings). The rules on advance, dues and calling off start
 * empty: nothing is proposed. Added by hand (batch 40).
 */
final class EventSettings
{
    /** What a business may change itself. */
    private const OWN = [
        // Events at a customer's place on one day and shift; null = as many as come, only pointed out.
        'outside_most' => null,
        // Told in the app so many days before.
        'remind_days' => 2,
        // Days it is shut: day => words.
        'shut' => [],
        // Services in the list of products, made with the first bill: kind => item id.
        'items' => [],
        // App\Modules\EventMoney\Support\EventRules.
        'rules' => [],
    ];

    private const FIXED = [
        'guests_max' => 100000,
        'outside_most_max' => 500,
        'remind_days_max' => 30,
        'shut_max' => 200,
        'packages_max' => 12,
        'extras_max' => 20,
        // Days ahead a booking can be taken, and back an event can still be written.
        'ahead_days' => 1100,
        'back_days' => 60,
        // Above it is a slip of the finger, in taka.
        'rate_max' => 100000000,
        // The Guest Control Order speaks of more guests than this.
        'control_guests' => 100,
        'per_page' => 30,
        'news_hours' => [7, 11],
        'rules_rows' => 6,
    ];

    /** @return array{outside_most: ?int, remind_days: int, shut: array<string, string>, items: array<string, string>, rules: array<string, mixed>} */
    public static function of(Business $business): array
    {
        $saved = is_array($business->settings) ? (array) ($business->settings['event_bookings'] ?? []) : [];

        return array_replace(self::OWN, ['remind_days' => (int) self::get('remind_days')], array_intersect_key($saved, self::OWN));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.event_bookings.'.$key) ?? self::FIXED[$key] ?? self::OWN[$key] ?? null;
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['event_bookings'] = array_intersect_key($values, self::OWN) + (array) ($settings['event_bookings'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** The business is shut that day: its words, or null when it is open. Days that are long over are forgotten with the next one written. */
    public static function shut(Business $business, string $day): ?string
    {
        return self::of($business)['shut'][$day] ?? null;
    }

    /** @throws EventException shut_many */
    public static function setShut(Business $business, string $day, ?string $words): void
    {
        $shut = array_filter(self::of($business)['shut'], fn ($w, $d) => $d >= CarbonImmutable::parse(EventBooking::today())->subYear()->toDateString(), ARRAY_FILTER_USE_BOTH);
        unset($shut[$day]);

        if ($words !== null) {
            count($shut) >= (int) self::get('shut_max') && throw new EventException('event_bookings.shut_many', [], 'day');
            $shut[$day] = mb_substr(trim($words), 0, 80);
        }

        ksort($shut);
        self::save($business, ['shut' => $shut]);
    }
}
