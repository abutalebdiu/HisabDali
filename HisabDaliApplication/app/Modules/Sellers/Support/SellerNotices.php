<?php

namespace App\Modules\Sellers\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Sellers\Models\SellerLicence;
use App\Modules\Sellers\Models\SellerProfile;
use App\Support\BanglaInput;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Notices of the Seller Center (M22.02 Notify): the decision on an
 * application or licence, and a licence that ends soon or has ended.
 * Types seller.decision, seller.licence_decision, seller.licence_expiring
 * and seller.licence_expired are in config hisabdali.notifications.types.
 * A notice that fails never undoes the decision. Added by hand (batch 10).
 */
final class SellerNotices
{
    public static function decided(SellerProfile $profile, string $action, ?string $reason): void
    {
        self::send($profile->business, 'seller.decision', 'decision.'.$action,
            ['reason' => (string) $reason], [], 'panel.seller.show');
    }

    public static function licenceDecided(SellerLicence $licence, string $action, ?string $reason): void
    {
        self::send(self::business($licence), 'seller.licence_decision', 'licence.'.$action,
            ['reason' => (string) $reason, 'number' => (string) $licence->number], ['licence' => $licence], 'panel.seller_licences.index');
    }

    /** $days before the last day; 0 = it has ended. */
    public static function licenceEnding(SellerLicence $licence, int $days): void
    {
        self::send(self::business($licence), $days > 0 ? 'seller.licence_expiring' : 'seller.licence_expired', $days > 0 ? 'licence.expiring' : 'licence.expired',
            ['days' => (string) $days, 'number' => (string) $licence->number, 'date' => $licence->expires_on->format('d-m-Y')],
            ['licence' => $licence], 'panel.seller_licences.index', $licence->getKey().':'.$licence->expires_on->toDateString().':'.$days);
    }

    /**
     * The text in both languages (Render picks the person's own).
     *
     * @param  array<string, string>  $values
     * @param  array{licence?: SellerLicence}  $labels  values that differ per language
     */
    private static function send(?Business $business, string $type, string $key, array $values, array $labels, string $route, ?string $dedupe = null): void
    {
        if ($business === null) {
            return;
        }

        $title = [];
        $body = [];

        foreach (['bn', 'en'] as $locale) {
            $v = array_map(fn (string $x) => $locale === 'bn' ? self::bangla($x) : (string) BanglaInput::digits($x), $values);
            // The reason and the number stay exactly as written.
            foreach (['reason', 'number'] as $asIs) {
                if (isset($values[$asIs])) {
                    $v[$asIs] = $values[$asIs];
                }
            }
            if (isset($labels['licence'])) {
                $v['type'] = $labels['licence']->typeLabel($locale);
            }
            // Render::fill reads {word} as a placeholder; typed braces must not become one.
            $title[$locale] = strtr((string) __('sellers.notice.'.$key.'.title', $v, $locale), '{}', '()');
            $body[$locale] = strtr((string) __('sellers.notice.'.$key.'.body', $v, $locale), '{}', '()');
        }

        try {
            Notify::send($business, null, $type,
                ['title' => $title, 'body' => $body] + ($dedupe !== null ? ['_dedupe' => $dedupe] : []),
                route($route, absolute: false));
        } catch (Throwable $e) {
            Log::warning('sellers.notice failed', ['type' => $type, 'business_id' => $business->getKey(), 'error' => $e->getMessage()]);
        }
    }

    private static function business(SellerLicence $licence): ?Business
    {
        return Business::query()->find($licence->business_id);
    }

    private static function bangla(string $value): string
    {
        return strtr($value, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }
}
