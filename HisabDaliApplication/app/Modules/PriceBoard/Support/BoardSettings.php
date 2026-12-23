<?php

namespace App\Modules\PriceBoard\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M29.02 What the admin sets for the pages of prices and their news (/admin/price_board), kept as the settings row "price_board.settings". Added by hand (batch 25). */
final class BoardSettings
{
    public const KEY = 'price_board.settings';

    public const DEFAULTS = [
        // The pages everybody can open without an account; news of followed prices (1 or 0).
        'public_on' => 1,
        'news_on' => 1,
        // The hour (Dhaka) of the news; a price older than so many days is no news.
        'news_hour' => 19,
        'news_age_days' => 3,
        // What the form of a followed price starts with, and how many a person can follow.
        'percent_start' => 10,
        'watches_max' => 20,
        // The line of the picture joins two told prices that are no more than so many days apart (a haat may sit once a week).
        'join_days' => 8,
        // Harvests of so many months count for the own cost of a kg.
        'cost_months' => 12,
        // The public pages are made anew after so many minutes.
        'cache_minutes' => 10,
    ];

    /** [least, most] of the numbers on the form. */
    public const RANGES = [
        'news_hour' => [7, 21], 'news_age_days' => [0, 14], 'percent_start' => [1, 90], 'watches_max' => [1, 200], 'join_days' => [1, 31], 'cost_months' => [1, 36], 'cache_minutes' => [1, 120],
    ];

    public const SWITCHES = ['public_on', 'news_on'];

    /** @return array<string, int> */
    public static function all(): array
    {
        $saved = [];

        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
        }

        return array_map(intval(...), array_replace(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS)));
    }

    public static function get(string $key): int
    {
        return self::all()[$key];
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
                if ($old[$key] !== $value) {
                    $changes[$key] = [(string) $old[$key], (string) $value];
                }
            }

            Audit::record('platform.price_board.settings.updated', $setting, summary: __('price_board.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
