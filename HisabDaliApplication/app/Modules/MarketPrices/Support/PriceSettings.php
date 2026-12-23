<?php

namespace App\Modules\MarketPrices\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M29.01 The rules of collecting prices, set by the admin at
 * /admin/market_prices/settings and kept as the settings row
 * "market_prices.settings". Added by hand (batch 25).
 */
final class PriceSettings
{
    public const KEY = 'market_prices.settings';

    public const DEFAULTS = [
        // People can tell prices and propose markets (1 or 0).
        'reports_on' => 1,
        // Prices a person can tell a day, and how many days back.
        'daily_max' => 10,
        'back_days' => 3,
        // New markets a person can propose in 30 days.
        'markets_max' => 3,
        // Under or over so many percent of the middle of the last days a report waits.
        'far_low' => 50,
        'far_high' => 200,
        'far_days' => 14,
        // So many people within so many percent of each other, in so many days, make a price checked.
        'agree_people' => 3,
        'agree_percent' => 15,
        'agree_days' => 2,
        // Somebody whose reports were refused so often in so many days waits always.
        'refused_max' => 5,
        'refused_days' => 30,
        // A price older than this is no longer shown as the price now; markets of one area are taken together when so many days apart at most.
        'lookback_days' => 30,
        'window_days' => 7,
        // After so many months the name of who told a price is taken off.
        'forget_months' => 12,
        // A service outside that gives prices (none is built in yet; see Support\Sources\PriceSource).
        'service_on' => 0,
    ];

    /** [least, most] of the numbers on the form. */
    public const RANGES = [
        'daily_max' => [1, 200], 'back_days' => [0, 30], 'markets_max' => [0, 50], 'far_low' => [1, 99], 'far_high' => [101, 1000], 'far_days' => [1, 90],
        'agree_people' => [2, 20], 'agree_percent' => [1, 50], 'agree_days' => [0, 14], 'refused_max' => [1, 100], 'refused_days' => [1, 365],
        'lookback_days' => [1, 120], 'window_days' => [0, 30], 'forget_months' => [1, 60],
    ];

    public const SWITCHES = ['reports_on', 'service_on'];

    private static ?array $current = null;

    /** @return array<string, int> */
    public static function all(): array
    {
        if (self::$current !== null) {
            return self::$current;
        }

        $saved = [];
        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
        }

        return self::$current = array_replace(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS));
    }

    public static function get(string $key): int
    {
        return (int) self::all()[$key];
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::DEFAULTS, array_intersect_key($values, self::DEFAULTS));
    }

    /** @param array<string, int> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_map(intval(...), array_intersect_key($values, self::DEFAULTS)));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            $changes = [];

            foreach ($new as $key => $value) {
                if ((int) $old[$key] !== $value) {
                    $changes[$key] = [(string) $old[$key], (string) $value];
                }
            }

            Audit::record('platform.market_price.settings.updated', $setting, summary: __('market_prices.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
            self::$current = $new;
        });
    }
}
