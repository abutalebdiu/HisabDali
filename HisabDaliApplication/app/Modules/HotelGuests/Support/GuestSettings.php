<?php

namespace App\Modules\HotelGuests\Support;

use Carbon\CarbonImmutable;

/** M69.03 Limits of the desk and the guest book (config hisabdali.hotel_guests). How long a paper is kept stands in hotel_paper_gates, never here. Added by hand (batch 41). */
final class GuestSettings
{
    private const DEFAULTS = [
        // Hours after which a foreign guest without "form D sent" is pointed out in the app.
        'form_d_hours' => 18,
        // Most days a lawyer's opinion can name (a guard against a slip of the finger).
        'keep_days_max' => 3650,
        // Rows on the check-in form at the start, and guests of one stay at most.
        'rows' => 2,
        'guests_max' => 40,
        // Longest list of who was here, in days.
        'list_days' => 92,
        'per_page' => 50,
        'photo_kb' => 8192,
        'photo_side' => 1600,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.hotel_guests.'.$key) ?? self::DEFAULTS[$key] ?? null;
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
