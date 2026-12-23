<?php

namespace App\Modules\QrMessages\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M35.04 The limits of writing from a QR page, set by the admin at
 * /admin/qr_messages/settings and kept as the settings row
 * "qr_messages.settings" over the starting values of
 * config('hisabdali.qr_messages'). Added by hand (batch 23).
 */
final class QrMessageSettings
{
    public const KEY = 'qr_messages.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // HisabDali's own switch over all of it.
        'enabled' => true,
        // New messages in a day to one code, from one network, and from one account; a mobile network is shared by many people.
        'per_code' => 30,
        'per_network' => 20,
        'per_account' => 10,
        // What a sender may write after each other without an answer.
        'per_talk' => 5,
        // Nobody wrote for so many days: closed by itself. So many months after closing: deleted.
        'close_days' => 90,
        'keep_months' => 12,
    ];

    public const RANGES = ['per_code' => [1, 1000], 'per_network' => [1, 1000], 'per_account' => [1, 1000], 'per_talk' => [1, 50], 'close_days' => [7, 730], 'keep_months' => [1, 60]];

    /** Config only. */
    private const FIXED = [
        // May people write, before the owner decided for a kind of code?
        'start_on' => false,
        // Letters of a message, of an answer, and of a report's words (least, most).
        'body' => [5, 500],
        'answer' => [2, 500],
        'note' => [3, 500],
        'photo_kb' => 6144,
        'photo_side' => 1600,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        // How many days back the day of a complaint may be.
        'happened_days' => 30,
        // Presses of "send" and openings of a page, from one network address in a minute.
        'send_per_minute' => 10,
        'web_per_minute' => 60,
        'per_page' => 25,
        // Days the server's own log of all pages keeps a network address (M26.03): said on the form.
        'server_log_days' => 90,
        'job_time' => '04:20',
    ];

    /** @var array<string, mixed>|null */
    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.qr_messages'), self::EDITABLE));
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
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.qr_messages.'.$key, self::FIXED[$key] ?? null);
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
            $changes = Audit::compare($old, $new);
            Audit::record('platform.qr_message.settings.updated', $setting,
                summary: __('qr_messages.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
