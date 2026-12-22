<?php

namespace App\Modules\QrCodes\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M35.01 The sticker sheets and their limits, set by the admin at
 * /admin/qr_codes/settings and kept as the settings row "qr_codes.settings"
 * over the starting values of config('hisabdali.qr_codes'). Added by hand
 * (batch 18).
 */
final class QrSettings
{
    public const KEY = 'qr_codes.settings';

    /** Stickers side by side and below each other on an A4 page, by size; the most stickers in one print. */
    public const EDITABLE = [
        'small_cols' => 5, 'small_rows' => 7,
        'medium_cols' => 3, 'medium_rows' => 5,
        'large_cols' => 2, 'large_rows' => 3,
        'max_stickers' => 300,
    ];

    public const RANGES = [
        'small_cols' => [1, 6], 'small_rows' => [1, 9], 'medium_cols' => [1, 6], 'medium_rows' => [1, 9],
        'large_cols' => [1, 6], 'large_rows' => [1, 9], 'max_stickers' => [1, 2000],
    ];

    /** Config only. */
    private const FIXED = [
        // The module that opens the pages (M31).
        'module' => 'M35',
        'token_length' => 16,
        // Millimetres: the empty edge of the page, between stickers, and the smallest picture a phone reads easily.
        'page_margin' => 8,
        'gap' => 2,
        'min_side' => 18,
        'per_page' => 25,
        // Records that can get a code in one press.
        'make_max' => 100,
        // Letters of an admin's reason (least, most).
        'reason' => [3, 300],
        // Kinds of papers (document_types.group_key) whose "in time" may be shown; never deeds, agreements or a person's papers.
        'paper_groups' => ['licence', 'tax', 'vehicle'],
        'papers_max' => 10,
        // Steps from lot to lot that are followed back.
        'trail_steps' => 12,
        // Categories of goods that count as a pesticide.
        'pesticide_categories' => ['pesticide'],
        'chart_days' => 30,
        // Openings of public pages, and typed numbers, one network address may do in a minute.
        'web_per_minute' => 120,
        'find_per_minute' => 20,
        // What a page shows before the owner decides, by kind (QrFields).
        'starts' => [],
    ];

    /** @var array<string, int>|null */
    private static ?array $current = null;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return array_map(intval(...), array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.qr_codes'), self::EDITABLE)));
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

        return self::$current = array_replace(self::defaults(), array_map(intval(...), array_intersect_key($saved, self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.qr_codes.'.$key, self::FIXED[$key] ?? null);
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

            Audit::record('platform.qr_code.settings.updated', $setting,
                summary: __('qr_codes.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
