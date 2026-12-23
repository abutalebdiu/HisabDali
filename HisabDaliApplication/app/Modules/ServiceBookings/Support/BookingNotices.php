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
    /** @param string $key new, cancelled, missed; or the whole name of the words in another lang file, "service_job.notice.provider.quote_yes" @param array<string, string|callable(): string> $fill more words to fill in; a function is asked in each language */
    public static function provider(ServiceBooking $booking, string $key, ?string $businessId, string $dedupe, array $fill = []): void
    {
        $business = $businessId === null ? null : Business::query()->find($businessId);

        if ($business !== null) {
            self::send($booking, $business, null, 'service.for_provider', str_contains($key, '.') ? $key : 'service_booking.notice.provider.'.$key, $dedupe, route('panel.service_bookings.show', $booking->number, absolute: false), $fill);
        }
    }

    /** @param string $key confirmed, declined, late, called_off, gone, lapsed; or the whole name of the words @param array<string, string|callable(): string> $fill */
    public static function buyer(ServiceBooking $booking, string $key, string $dedupe, array $fill = []): void
    {
        if ($booking->user_id !== null) {
            self::send($booking, null, [(string) $booking->user_id], 'service.for_buyer', str_contains($key, '.') ? $key : 'service_booking.notice.buyer.'.$key, $dedupe, route('services.booking', $booking->number, absolute: false), $fill);
        }
    }

    /** @param list<string>|null $userIds */
    private static function send(ServiceBooking $booking, ?Business $business, ?array $userIds, string $type, string $key, string $dedupe, string $url, array $more = []): void
    {
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            BookingWords::in($locale, function () use ($booking, $key, $locale, $more, &$texts) {
                $fill = array_map(fn ($v) => is_string($v) ? $v : (string) $v(), $more) + ['number' => $booking->number, 'service' => $booking->words(), 'when' => BookingWords::when($booking->day, $booking->slot), 'provider' => $booking->provider_name, 'time' => BookingWords::time($booking->answer_by)];

                foreach (['title', 'body'] as $part) {
                    $texts[$part][$locale] = strtr((string) __($key.'.'.$part, $fill), '{}', '()');
                }
            });
        }

        try {
            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr(preg_replace('/^.*?notice\./', '', $key).':'.$dedupe, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('service_bookings.notice failed', ['about' => $key, 'booking' => $booking->number, 'error' => $e->getMessage()]);
        }
    }
}
