<?php

namespace App\Modules\ShopChats\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M20.04 The rules of the chat, set by the admin at
 * /admin/shop_chats/settings and kept as the settings row
 * "shop_chats.settings" over the starting values of
 * config('hisabdali.shop_chats'). Added by hand (batch 17).
 */
final class ChatSettings
{
    public const KEY = 'shop_chats.settings';

    /** Mobile numbers, e-mails and links before there is an order. */
    public const CONTACTS = ['allow', 'warn', 'hide'];

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        'enabled' => true,
        'contacts' => 'warn',
        // Words of the blocked products (/admin/moderation_rules) stop a message.
        'check_words' => true,
        // Messages of one person in a minute, and new talks in a day.
        'per_minute' => 10,
        'new_per_day' => 20,
        // Months after the last message a talk is deleted.
        'keep_months' => 12,
        // Seconds between two looks for new messages on an open page.
        'poll_seconds' => 8,
    ];

    public const RANGES = ['per_minute' => [1, 60], 'new_per_day' => [1, 500], 'keep_months' => [1, 120], 'poll_seconds' => [3, 300]];

    /** Config only. */
    private const FIXED = [
        'per_page' => 25,
        // Messages shown at once; the older ones come with a button.
        'messages' => 50,
        // Letters of a message, of a report's words and of the admin's answer (least, most).
        'body' => [1, 1000],
        'note' => [3, 500],
        'photos' => 3,
        'photo_kb' => 6144,
        'photo_side' => 1600,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        // Presses of the send button a minute before the web server refuses, and looks for new messages.
        'send_per_minute' => 60,
        'poll_per_minute' => 60,
        // The same words again within so many seconds are one message (pressed twice).
        'same_seconds' => 10,
        'job_time' => '03:40',
    ];

    /** @var array<string, mixed>|null */
    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.shop_chats'), self::EDITABLE));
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
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.shop_chats.'.$key, self::FIXED[$key] ?? null);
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

            Audit::record('platform.shop_chat.settings.updated', $setting,
                summary: __('shop_chat.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
