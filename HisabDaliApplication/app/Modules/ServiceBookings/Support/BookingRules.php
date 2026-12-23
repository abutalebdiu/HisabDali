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
        // M81.06 (batch 23). "On my way" so many hours before the slot at the earliest; the start code shows so many minutes before it when nobody pressed that.
        'depart_hours' => 3,
        'code_minutes' => 60,
        // The buyer may say "nobody came" so many minutes after the slot began, and then has so many days to pick another time.
        'no_show_minutes' => 60,
        'pick_days' => 3,
        // Nobody wrote anything: both are reminded so many hours after the slot's end, and it is closed after so many days.
        'remind_hours' => 2,
        'close_days' => 3,
        // Name, mobile and address after the work, in days; the warranty counts when it is longer.
        'contact_days' => 7,
        // M81.07 Lines of a quote, quotes of a job.
        'quote_lines' => 30,
        'quotes_max' => 20,
        // The most a quote can come to, in paisa (one crore taka): a slip of the finger stops here.
        'quote_most' => 1000000000,
    ];

    /** Why a provider says no, why it calls off, why a buyer cancels: words in lang service_booking.reasons. */
    public const DECLINE = ['busy', 'far', 'not_ours', 'parts', 'closed_day', 'other'];

    public const CALL_OFF = ['ill', 'running_late', 'transport', 'parts', 'other'];

    /** M81.12 (batch 24): and when the buyer had asked for it, which does not count against the provider unless the buyer says otherwise. */
    public const CALL_OFF_ALL = ['ill', 'running_late', 'transport', 'parts', 'buyer_asked', 'other'];

    public const CANCEL = ['plans', 'other_place', 'mistake', 'solved', 'other'];

    public static function get(string $key): mixed
    {
        return config('hisabdali.services.booking.'.$key, self::FIXED[$key] ?? null);
    }
}
