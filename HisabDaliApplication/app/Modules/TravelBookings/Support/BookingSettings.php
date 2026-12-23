<?php

namespace App\Modules\TravelBookings\Support;

use App\Models\Business;
use App\Modules\TravelPackages\Support\TravelSettings;

/**
 * M44.03 The fixed limits of bookings (config hisabdali.travel_bookings) and
 * what an agency sets for itself, which stands with the rest of its travel
 * settings (TravelSettings, businesses.settings "travel"). Added by hand
 * (batch 27).
 */
final class BookingSettings
{
    private const LIMITS = [
        // People in one booking, instalments of one booking, how far ahead an instalment may be.
        'max_people' => 60, 'max_dues' => 36, 'ahead_days' => 1100,
        'per_page' => 25, 'payments_per_page' => 50, 'due_soon_days' => 7, 'months' => 6,
        // The one notice a day (DueNews), in Dhaka.
        'notice_time' => '08:10',
        'paper' => 'a4', 'papers' => ['a4', 'a5'], 'receipt_papers' => ['thermal80', 'a5', 'a4'],
    ];

    /** Keys of the settings of a business that belong to bookings. */
    public const OWN = ['booking_income_auto', 'booking_notice', 'booking_remind_days'];

    public static function get(string $key): mixed
    {
        return config('hisabdali.travel_bookings.'.$key, self::LIMITS[$key] ?? null);
    }

    /** @return array{booking_income_auto: bool, booking_notice: bool, booking_remind_days: int} */
    public static function of(Business $business): array
    {
        $set = TravelSettings::of($business);

        return ['booking_income_auto' => (bool) ($set['booking_income_auto'] ?? true), 'booking_notice' => (bool) ($set['booking_notice'] ?? true), 'booking_remind_days' => (int) ($set['booking_remind_days'] ?? 0)];
    }

    public static function today(): string
    {
        return TravelSettings::today();
    }
}
