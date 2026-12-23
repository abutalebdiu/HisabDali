<?php

namespace App\Modules\ServiceRatings\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\Notifications\Support\Notify;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceRatings\Models\ServiceMark;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Models\StandingStep;
use App\Support\Access\PlatformRoles;
use App\Support\Display;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.12 Who hears of ratings, marks and steps, in the app only: the
 * provider's people who see bookings (service.rating) or change its page
 * (service.provider_state), the buyer (service.my_rating), the admins who
 * decide (service.for_support). Never the stars or the words themselves.
 * Called after the commit; one that fails undoes nothing. Added by hand
 * (batch 24).
 */
final class RatingNotices
{
    /** One side has given a rating and the other has not: nothing of what stands in it. */
    public static function waits(ServiceRating $row, ServiceBooking $booking): void
    {
        $row->side === ServiceRating::BUYER ? self::provider($row, 'waits') : self::buyer($row, 'waits');
    }

    /** The other's rating can be read now. */
    public static function opened(ServiceRating $row, ServiceBooking $booking): void
    {
        $row->side === ServiceRating::BUYER ? self::provider($row, 'opened') : self::buyer($row, 'opened');
    }

    public static function provider(ServiceRating $row, string $key, string $once = ''): void
    {
        $url = $key === 'waits' ? route('panel.service_bookings.show', (string) $row->booking?->number, absolute: false).'#rate' : route('panel.service_ratings.index', ['status' => 'all'], absolute: false).'#r-'.$row->getKey();
        self::send(self::business($row->business_id), null, 'service.rating', 'provider.'.$key, self::ofBooking($row->booking), $row->getKey().':'.$once, $url);
    }

    public static function buyer(ServiceRating $row, string $key, string $once = ''): void
    {
        $row->user_id === null || $row->booking === null || self::send(null, [(string) $row->user_id], 'service.my_rating', 'buyer.'.$key, self::ofBooking($row->booking), $row->getKey().':'.$once, route('services.booking', $row->booking->number, absolute: false).'#rate');
    }

    /** The buyer says that they had not asked to call it off. */
    public static function denied(ServiceMark $mark): void
    {
        self::send(self::business($mark->business_id), null, 'service.rating', 'provider.denied', self::ofBooking($mark->booking), (string) $mark->getKey(), route('panel.service_ratings.index', absolute: false).'#marks');
    }

    /** HisabDali looked at an objection, or took a mark away. */
    public static function decided(ServiceMark $mark): void
    {
        $key = 'mark_'.($mark->counts() ? 'kept' : 'taken');
        $once = $mark->getKey().':'.$mark->decided_at?->timestamp;

        $mark->side === ServiceMark::PROVIDER
            ? self::send(self::business($mark->business_id), null, 'service.rating', 'provider.'.$key, self::ofBooking($mark->booking), $once, route('panel.service_ratings.index', absolute: false).'#marks')
            : ($mark->user_id === null || self::send(null, [(string) $mark->user_id], 'service.my_rating', 'buyer.'.$key, self::ofBooking($mark->booking), $once, route('account.service_ratings', absolute: false).'#marks'));
    }

    /** A buyer who is often not at home or cancels late: a word, and nothing else. @param array{absent: int, late: int} $marks */
    public static function buyerOften(ServiceMark $mark, array $marks): void
    {
        self::send(null, [(string) $mark->user_id], 'service.my_rating', 'buyer.often', fn () => ['words' => Marks::words($marks), 'days' => Display::number((int) ServiceSettings::get('buyer_marks_days'))], (string) $mark->getKey(), route('account.service_ratings', absolute: false).'#marks');
    }

    /** @param string $key warning, pause, stop, training, admin_pause, admin_stop, admin_training, trained, ended, over */
    public static function standing(Provider $provider, StandingStep $step, string $key): void
    {
        self::send(self::business($provider->business_id), null, 'service.provider_state', 'standing.'.$key, fn () => ['until' => BookingWords::time($step->until), 'stars' => $step->rating_avg === null ? '' : Display::number(number_format($step->rating_avg, 1)), 'free' => Display::number((int) ServiceSettings::get('calloff_free'))],
            $step->getKey().':'.$key, route('panel.service_ratings.index', absolute: false));
    }

    /** @param array<string, string> $fill */
    public static function support(string $key, string $once, array $fill, string $url): void
    {
        $roles = PlatformRoles::rolesFor('admin.service_rating.moderate');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
        self::send(null, $admins, 'service.for_support', 'support.'.$key, fn () => $fill, $once, $url);
    }

    private static function business(?string $id): ?Business
    {
        return $id === null ? null : Business::query()->find($id);
    }

    private static function ofBooking(?ServiceBooking $booking): Closure
    {
        return fn () => ['number' => (string) $booking?->number, 'service' => (string) $booking?->words(), 'provider' => (string) $booking?->provider_name, 'days' => Display::number((int) ServiceSettings::get('rating_days'))];
    }

    /** @param list<string>|null $userIds @param Closure(): array<string, string> $fill asked in each language */
    private static function send(?Business $business, ?array $userIds, string $type, string $key, Closure $fill, string $once, string $url): void
    {
        if ($business === null && ($userIds ?? []) === []) {
            return;
        }

        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            BookingWords::in($locale, function () use ($key, $fill, $locale, &$texts) {
                foreach (['title', 'body'] as $part) {
                    $texts[$part][$locale] = strtr((string) __('service_rating.notice.'.$key.'.'.$part, $fill()), '{}', '()');
                }
            });
        }

        try {
            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($key.':'.$once, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('service_ratings.notice failed', ['about' => $key, 'error' => $e->getMessage()]);
        }
    }
}
