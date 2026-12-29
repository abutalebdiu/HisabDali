<?php

namespace App\Modules\HotelRooms\Support;

use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M69.01, M69.02 Limits of rooms and bookings (config hisabdali.hotel). No
 * price, hour or percent is proposed here: those are typed by the business.
 * Added by hand (batch 41).
 */
final class HotelSettings
{
    private const FIXED = [
        'types_max' => 100,
        'rooms_max' => 1000,
        // At one press.
        'many_max' => 100,
        'rates_max' => 300,
        // Above it is a slip of the finger, in taka for one night.
        'price_max' => 10000000,
        // Days ahead a room can be booked, and back a stay can still be written.
        'ahead_days' => 730,
        'back_days' => 60,
        'nights_max' => 365,
        'rooms_per_stay' => 50,
        'people_max' => 1000,
        // Days on a page of the calendar.
        'calendar_days' => 14,
        'per_page' => 30,
        // Between these hours the notice of the morning goes.
        'news_hours' => [7, 11],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.hotel.'.$key) ?? self::FIXED[$key] ?? null;
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Rooms and bookings of a business are written one at a time: no room is given twice, or shut while it is given. First lock of all in M69. */
    public static function lock(Business|string $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['hotel:'.($business instanceof Business ? $business->getKey() : $business)]);
    }
}
