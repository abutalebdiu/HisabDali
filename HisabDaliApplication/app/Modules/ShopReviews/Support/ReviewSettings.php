<?php

namespace App\Modules\ShopReviews\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M20.03 The limits of reviews, set by the admin at /admin/reviews/settings
 * and kept as the settings row "shop_reviews.settings" over the starting
 * values of config('hisabdali.shop_reviews'). Added by hand (batch 17).
 */
final class ReviewSettings
{
    public const KEY = 'shop_reviews.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // Days after getting the goods in which one can review, and after writing in which one can change it.
        'write_days' => 60,
        'edit_days' => 7,
        // The average is shown from this many reviews.
        'shown_from' => 3,
        // Days after getting the goods when the buyer is reminded once, in the app; 0 = never.
        'remind_days' => 3,
    ];

    public const RANGES = ['write_days' => [1, 365], 'edit_days' => [0, 60], 'shown_from' => [1, 50], 'remind_days' => [0, 60]];

    /** Config only. */
    private const FIXED = [
        'per_page' => 20,
        // Reviews on the product's own page before "see all".
        'on_page' => 5,
        // Most letters of a review and an answer; an admin's and a reporter's words (least, most).
        'body' => 1000,
        'note' => [5, 500],
        'photos' => 3,
        'photo_kb' => 6144,
        'photo_side' => 1600,
        'thumb_side' => 320,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'send_per_minute' => 10,
        'job_time' => '10:15',
        // Goods got longer ago than this many days after the day of the reminder are not reminded of any more.
        'remind_window' => 7,
    ];

    private static ?array $current = null;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.shop_reviews'), self::EDITABLE));
    }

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
            // No settings table yet: the starting values.
        }

        return self::$current = array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.shop_reviews.'.$key, self::FIXED[$key] ?? null);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** @param array<string, int> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = [];

            foreach ($new as $key => $value) {
                if ((int) $old[$key] !== (int) $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.shop_review.settings.updated', $setting,
                summary: __('shop_review.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
