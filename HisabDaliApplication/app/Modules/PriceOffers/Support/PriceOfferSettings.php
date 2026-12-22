<?php

namespace App\Modules\PriceOffers\Support;

use App\Models\Business;
use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M16.05 The rules of bargaining, set by the admin at
 * /admin/price_offers/settings and kept as the settings row
 * "price_offers.settings" over the starting values of
 * config('hisabdali.price_offers'). Whether a shop takes requests for
 * several goods is its own choice (businesses.settings, takes_quotes), off
 * until it says so. Added by hand (batch 17).
 */
final class PriceOfferSettings
{
    public const KEY = 'price_offers.settings';

    public const QUOTES = 'takes_price_quotes';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        'enabled' => true,
        // How often a buyer may name a price in one talk.
        'max_rounds' => 3,
        // Hours the other side has to answer, and in which an agreed price can be ordered.
        'offer_hours' => 48,
        'buy_hours' => 48,
        // One buyer: open at a time, new ones in a day.
        'max_open' => 10,
        'per_day' => 20,
    ];

    public const RANGES = ['max_rounds' => [1, 10], 'offer_hours' => [1, 720], 'buy_hours' => [1, 720], 'max_open' => [1, 100], 'per_day' => [1, 500]];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'OF',
        'number_pad' => 6,
        'per_page' => 25,
        // Goods of a request, rows for things not in the list, and products to pick from.
        'quote_lines' => 8,
        'quote_words' => 3,
        'pick_products' => 300,
        // Letters (least, most).
        'note' => [3, 500],
        'send_per_minute' => 20,
        'batch' => 500,
    ];

    /** @var array<string, mixed>|null */
    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.price_offers'), self::EDITABLE));
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$current !== null) {
            return self::$current;
        }

        $saved = [];
        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No settings table yet: the starting values.
        }

        return self::$current = array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.price_offers.'.$key, self::FIXED[$key] ?? null);
    }

    public static function enabled(): bool
    {
        return (bool) self::get('enabled');
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = array_filter(array_map(fn ($key) => $old[$key] === $new[$key] ? null : [$old[$key], $new[$key]], array_combine(array_keys($new), array_keys($new))));

            Audit::record('platform.price_offer.settings.updated', $setting,
                summary: __('price_offer.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }

    /** Does this shop take requests for the price of several goods? */
    public static function takesQuotes(Business $business): bool
    {
        return self::enabled() && (bool) (($business->settings ?? [])[self::QUOTES] ?? false);
    }

    public static function saveQuotes(Business $business, bool $on): void
    {
        DB::transaction(function () use ($business, $on) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $was = (bool) (((array) $row->settings)[self::QUOTES] ?? false);

            if ($was === $on) {
                return;
            }

            $row->forceFill(['settings' => [...(array) $row->settings, self::QUOTES => $on]])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            Audit::record('commerce.seller.offer.quotes', $row, summary: __('price_offer.audit.quotes_'.($on ? 'on' : 'off'), [], 'bn'), changes: [self::QUOTES => [$was, $on]], business: $row);
        });
    }
}
