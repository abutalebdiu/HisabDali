<?php

namespace App\Modules\VehicleIncidents\Support;

use App\Models\Business;
use App\Modules\DriverLedger\Support\DriverViews;
use App\Modules\Notifications\Support\Notify;
use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M37.06 The driver hears in the app that a part of an accident or a fine
 * was put on him, or taken back: only one who may see the own account
 * (M38.06), never by SMS. Called when the step is kept; a notice that fails
 * undoes nothing. Added by hand (batch 24).
 */
final class DriverNews
{
    public static function share(VehicleIncidentMoney $money, bool $put): void
    {
        try {
            $business = Business::query()->find($money->business_id);
            $userId = $business === null ? null : self::userOf($business, (string) $money->party_id);

            if ($userId === null) {
                return;
            }

            $incident = $money->incident()->with('vehicle')->first();
            $texts = [];

            foreach (['bn', 'en'] as $locale) {
                $texts['title'][$locale] = __('vehicle_incidents.news.share_title', [], $locale);
                // No amount on a locked screen; the sender reads {…} as places to fill.
                $texts['body'][$locale] = strtr(self::in($locale, fn () => __('vehicle_incidents.news.'.($put ? 'share' : 'share_back'), ['business' => $business->name, 'what' => Incidents::label($incident)])), '{}', '()');
            }

            Notify::send(null, [$userId], 'transport.driver_share', $texts + ['_dedupe' => ($put ? 'put:' : 'back:').$money->getKey()], route('account.driver_accounts.index', absolute: false));
        } catch (Throwable $e) {
            Log::warning('vehicle_incidents.driver_news failed', ['money_id' => (string) $money->getKey(), 'error' => $e->getMessage()]);
        }
    }

    /** The person who may see this driver's account now, or null. */
    private static function userOf(Business $business, string $partyId): ?string
    {
        return class_exists(DriverViews::class) && method_exists(DriverViews::class, 'userOf') ? DriverViews::userOf((string) $business->getKey(), $partyId) : null;
    }

    /** @param \Closure(): string $do */
    public static function in(string $locale, \Closure $do): string
    {
        $now = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $do();
        } finally {
            app()->setLocale($now);
        }
    }
}
