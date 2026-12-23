<?php

namespace App\Modules\ServiceBookings\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.04, M81.05 Who hears of a booking in the app: the provider's people who
 * see bookings, and the buyer. Never a name, a number or an address: a notice
 * may show on a locked phone. Called after the transaction; one that fails
 * undoes nothing. Added by hand (batch 22).
 */
final class BookingNotices
{
    /** @param string $key new, cancelled, missed */
    public static function provider(ServiceBooking $booking, string $key, ?string $businessId, string $dedupe): void
    {
        $business = $businessId === null ? null : Business::query()->find($businessId);

        if ($business !== null) {
            self::send($booking, $business, null, 'service.for_provider', 'provider.'.$key, $dedupe, route('panel.service_bookings.show', $booking->number, absolute: false));
        }
    }

    /** @param string $key confirmed, declined, late, called_off, gone, lapsed */
    public static function buyer(ServiceBooking $booking, string $key, string $dedupe): void
    {
        if ($booking->user_id !== null) {
            self::send($booking, null, [(string) $booking->user_id], 'service.for_buyer', 'buyer.'.$key, $dedupe, route('services.booking', $booking->number, absolute: false));
        }
    }

    /** @param list<string>|null $userIds */
    private static function send(ServiceBooking $booking, ?Business $business, ?array $userIds, string $type, string $key, string $dedupe, string $url): void
    {
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            BookingWords::in($locale, function () use ($booking, $key, $locale, &$texts) {
                $fill = ['number' => $booking->number, 'service' => $booking->words(), 'when' => BookingWords::when($booking->day, $booking->slot), 'provider' => $booking->provider_name, 'time' => BookingWords::time($booking->answer_by)];

                foreach (['title', 'body'] as $part) {
                    $texts[$part][$locale] = strtr((string) __('service_booking.notice.'.$key.'.'.$part, $fill), '{}', '()');
                }
            });
        }

        try {
            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($key.':'.$dedupe, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('service_bookings.notice failed', ['about' => $key, 'booking' => $booking->number, 'error' => $e->getMessage()]);
        }
    }
}
