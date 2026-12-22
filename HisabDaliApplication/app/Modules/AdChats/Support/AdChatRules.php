<?php

namespace App\Modules\AdChats\Support;

use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\ShopChats\Support\ChatSettings;

/**
 * M80.05, M80.06 Where the limits of getting in touch stand. What the admin
 * changes for ads (switches, how many a day, months kept) is in AdSettings;
 * how long a message and how many pictures may be, how many messages a
 * minute and how often a page looks for new ones are the same as for talks
 * with shops (ChatSettings, /admin/shop_chats/settings); the rest is
 * config('hisabdali.ad_chats'). Added by hand (batch 20).
 */
final class AdChatRules
{
    private const FIXED = [
        // Days after an ad is over in which the two can still write in their talk.
        'after_days' => 30,
        // Prices one person may name for one ad in a day.
        'offers_per_day' => 5,
        // A wish to be called that nobody marked as done ends after so many days, and the number is gone from the page.
        'call_days' => 14,
        // Ads one person may keep.
        'saves_max' => 200,
        'per_page' => 25,
        // Presses of the contact buttons a minute before the web server refuses.
        'press_per_minute' => 30,
        'job_time' => '03:50',
    ];

    private const SHARED = ['per_minute', 'poll_seconds', 'messages', 'body', 'note', 'photos', 'photo_side', 'photo_mimes', 'same_seconds', 'send_per_minute', 'poll_per_minute'];

    public static function get(string $key): mixed
    {
        return match (true) {
            in_array($key, self::SHARED, true) => ChatSettings::get($key),
            array_key_exists($key, self::FIXED) => config('hisabdali.ad_chats.'.$key) ?? self::FIXED[$key],
            default => AdSettings::get($key),
        };
    }
}
