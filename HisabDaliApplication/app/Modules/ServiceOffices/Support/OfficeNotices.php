<?php

namespace App\Modules\ServiceOffices\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M81.16 Who hears of what in an office, in the app, after the commit: never an address or a number. One that fails undoes nothing. Added by hand (batch 48). */
final class OfficeNotices
{
    /** Everybody of the office with this right. @param (callable(): array<string, string>)|null $fill asked in each language */
    public static function people(ServiceOffice $office, string $right, string $key, string $once, ?callable $fill = null, ?string $url = null): void
    {
        self::users(OfficeRules::who((string) $office->getKey(), $right), $office, $key, $once, $fill, $url);
    }

    /** @param list<string> $userIds */
    public static function users(array $userIds, ServiceOffice $office, string $key, string $once, ?callable $fill = null, ?string $url = null): void
    {
        $userIds === [] || self::send(null, $userIds, 'service.for_buyer', $office, $key, $once, $fill, $url ?? route('account.service_offices.show', $office, absolute: false));
    }

    /** The provider's people. */
    public static function provider(string $businessId, ServiceOffice $office, string $key, string $once, ?callable $fill = null): void
    {
        $business = Business::query()->find($businessId);
        $business === null || self::send($business, null, 'service.for_provider', $office, $key, $once, $fill, route('panel.service_offices.show', $office, absolute: false));
    }

    /** A price waits for a yes on a booking of an office: those who approve hear of it; the one who booked does already. Called by Quotes after the commit. */
    public static function quote(ServiceBooking $booking, ServiceQuote $quote): void
    {
        $office = $booking->service_office_id === null ? null : ServiceOffice::query()->find($booking->service_office_id);

        if ($office !== null) {
            self::users(array_values(array_diff(OfficeRules::who((string) $office->getKey(), 'approve'), [(string) $booking->user_id])), $office, 'quote', (string) $quote->getKey(),
                fn () => ['service' => $booking->words(), 'provider' => $booking->provider_name, 'amount' => Money::show($quote->total_paisa)], route('account.service_offices.bookings.show', [$office, $booking->number], absolute: false));
        }
    }

    /** @param list<string>|null $userIds */
    private static function send(?Business $business, ?array $userIds, string $type, ServiceOffice $office, string $key, string $once, ?callable $fill, string $url): void
    {
        DB::afterCommit(function () use ($business, $userIds, $type, $office, $key, $once, $fill, $url) {
            try {
                $texts = [];

                foreach (['bn', 'en'] as $locale) {
                    BookingWords::in($locale, function () use ($office, $key, $fill, $locale, &$texts) {
                        foreach (['title', 'body'] as $part) {
                            $texts[$part][$locale] = strtr((string) __('service_offices.notice.'.$key.'.'.$part, ($fill === null ? [] : $fill()) + ['office' => BookingWords::covered($office->name)]), '{}', '()');
                        }
                    });
                }

                Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr('office.'.$key.':'.$once, 0, 80)], $url);
            } catch (Throwable $e) {
                Log::warning('service_offices.notice failed', ['about' => $key, 'office' => (string) $office->getKey(), 'error' => $e->getMessage()]);
            }
        });
    }
}
