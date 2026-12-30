<?php

namespace App\Modules\ServicePlans\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Models\ServicePlan;
use App\Support\Display;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.16 Who hears of a yearly contract in the app: the buyer, and the
 * provider's people who see bookings. Never a name of a buyer, a number, an
 * address or a sum: a notice may show on a locked phone. Called after the
 * transaction; one that fails undoes nothing. No SMS of its own: a visit that
 * was booked sends those of every booking. Added by hand (batch 48).
 */
final class ContractNotices
{
    /** @param string $key of lang service_contracts.notice.buyer @param array<string, string|callable(): string> $more */
    public static function buyer(ServiceContract $c, string $key, string $once = '', array $more = []): void
    {
        if ($c->user_id !== null) {
            self::send(null, [(string) $c->user_id], 'service.for_buyer', 'buyer.'.$key, $c->number.$once, route('account.service_contracts.show', $c->number, absolute: false), $more + self::fill($c));
        }
    }

    /** @param string $key of lang service_contracts.notice.provider @param array<string, string|callable(): string> $more */
    public static function provider(ServiceContract $c, string $key, string $once = '', array $more = []): void
    {
        $business = $c->business_id === null ? null : Business::query()->find($c->business_id);
        $business === null || self::send($business, null, 'service.for_provider', 'provider.'.$key, $c->number.$once, route('panel.service_contracts.show', $c->number, absolute: false), $more + self::fill($c));
    }

    /** An admin took a package down, or let it go again. */
    public static function plan(ServicePlan $plan, string $key): void
    {
        $business = Business::query()->find($plan->business_id);
        $business === null || self::send($business, null, 'service.for_provider', 'provider.plan_'.$key, $plan->getKey().'.'.now()->timestamp, route('panel.service_plans.index', absolute: false), ['plan' => (string) $plan->name, 'why' => (string) $plan->stopped_why]);
    }

    /** @return array<string, string|callable(): string> */
    private static function fill(ServiceContract $c): array
    {
        return ['number' => (string) $c->number, 'plan' => $c->planName(), 'provider' => (string) $c->provider_name, 'service' => fn () => $c->serviceLabel(), 'units' => fn () => Display::number($c->units_count), 'until' => fn () => $c->ends_on === null ? '' : Display::date($c->ends_on), 'time' => fn () => BookingWords::time($c->answer_by)];
    }

    /** @param list<string>|null $userIds @param array<string, string|callable(): string> $fill */
    private static function send(?Business $business, ?array $userIds, string $type, string $key, string $once, string $url, array $fill): void
    {
        try {
            $texts = [];

            foreach (['bn', 'en'] as $locale) {
                BookingWords::in($locale, function () use ($key, $locale, $fill, &$texts) {
                    $words = array_map(fn ($v) => is_string($v) ? $v : (string) $v(), $fill);

                    foreach (['title', 'body'] as $part) {
                        $texts[$part][$locale] = strtr((string) __('service_contracts.notice.'.$key.'.'.$part, $words), '{}', '()');
                    }
                });
            }

            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr('contract.'.$key.':'.$once, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('service_contracts.notice failed', ['about' => $key, 'error' => $e->getMessage()]);
        }
    }
}
