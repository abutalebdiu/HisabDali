<?php

namespace App\Modules\ServiceBookings\Support;

/** M81.04 Fixed numbers of bookings; config('hisabdali.services.booking.<key>') may say something else. What the admin changes is in ServiceSettings. Added by hand (batch 22). */
final class BookingRules
{
    private const FIXED = [
        // Bookings of one person that are still ahead, and new ones in a day.
        'open_per_person' => 5,
        'per_day' => 10,
        // The minutes a provider has to answer count only between these hours (Dhaka).
        'answer_from' => '08:00',
        'answer_to' => '22:00',
        // Pictures: file size, longest side, and months after the day of the work until they go.
        'photo_kb' => 6144,
        'photo_side' => 1600,
        'photos_months' => 6,
        // What a signed-out visitor filled in waits so many hours for them to log in.
        'kept_hours' => 3,
        'per_page' => 20,
        'purge_time' => '04:25',
    ];

    /** Why a provider says no, why it calls off, why a buyer cancels: words in lang service_booking.reasons. */
    public const DECLINE = ['busy', 'far', 'not_ours', 'parts', 'closed_day', 'other'];

    public const CALL_OFF = ['ill', 'running_late', 'transport', 'parts', 'other'];

    public const CANCEL = ['plans', 'other_place', 'mistake', 'solved', 'other'];

    public static function get(string $key): mixed
    {
        return config('hisabdali.services.booking.'.$key, self::FIXED[$key] ?? null);
    }
}
