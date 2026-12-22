<?php

namespace App\Modules\OrderMessages\Support;

use App\Models\Business;
use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M22.04 What the admin sets at /admin/order_messages: for each event the
 * app, the push and the SMS HisabDali pays, the limits of SMS, and other
 * words than the starting ones. Kept as the settings row
 * "order_messages.settings"; every SMS starts off. The seller's own choice
 * (SMS from their own balance) is in businesses.settings. Added by hand
 * (batch 15).
 */
final class OrderMessageSettings
{
    public const KEY = 'order_messages.settings';

    /** businesses.settings key: list of events the seller pays an SMS for. */
    public const SELLER_KEY = 'order_sms_events';

    /** Starting values of config('hisabdali.order_messages'). */
    public const DEFAULTS = [
        // SMS about one seller's order at most, whoever pays, and SMS HisabDali pays in one day (0 = no limit).
        'max_per_order' => 5,
        'daily_max' => 500,
        // Config only: messages one run sends, minutes after which a message that was being sent counts as failed, rows a page.
        'batch' => 100,
        'stuck_minutes' => 10,
        'per_page' => 25,
        // Letters of a title, of the words in the app and of an SMS; the admin's reason.
        'title_max' => 100,
        'body_max' => 400,
        'sms_max' => 300,
        'reason' => [3, 200],
    ];

    private const LIMITS = ['max_per_order', 'daily_max'];

    private static ?array $current = null;

    /** @return array{switches: array<string, array<string, array<string, bool>>>, texts: array<string, mixed>, limits: array<string, int>} */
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

        return self::$current = self::merge($saved);
    }

    public static function get(string $key): mixed
    {
        return in_array($key, self::LIMITS, true) ? self::all()['limits'][$key] : config('hisabdali.order_messages.'.$key, self::DEFAULTS[$key] ?? null);
    }

    /** @param string $channel app, push or sms */
    public static function on(string $side, string $event, string $channel): bool
    {
        return (bool) (self::all()['switches'][$side][$event][$channel] ?? false);
    }

    /** The admin's own words, or null for the starting ones. */
    public static function text(string $side, string $key, string $part, string $locale): ?string
    {
        $text = self::all()['texts'][$side.'.'.str_replace('.', '-', $key)][$part][$locale] ?? null;

        return is_string($text) && $text !== '' ? $text : null;
    }

    /**
     * @param  array<string, array<string, array<string, bool>>>  $switches
     * @param  array<string, int>  $limits
     */
    public static function saveSwitches(array $switches, array $limits, string $reason): void
    {
        $old = self::all();
        $new = self::merge(['switches' => $switches, 'limits' => $limits, 'texts' => $old['texts']]);
        $changes = [];

        foreach ($new['switches'] as $side => $events) {
            foreach ($events as $event => $channels) {
                foreach ($channels as $channel => $on) {
                    if ($old['switches'][$side][$event][$channel] !== $on) {
                        $changes[$side.'.'.$event.'.'.$channel] = [! $on, $on];
                    }
                }
            }
        }

        foreach ($new['limits'] as $key => $value) {
            if ($old['limits'][$key] !== $value) {
                $changes[$key] = [$old['limits'][$key], $value];
            }
        }

        self::write($new, 'updated', ['count' => Display::number(count($changes))], $changes, ['reason' => $reason]);
    }

    /** Other words for one notice; null or the starting words = back to the start. @param array<string, array<string, ?string>>|null $words part => locale => text */
    public static function saveWords(string $side, string $key, ?array $words): void
    {
        $all = self::all();
        $name = $side.'.'.str_replace('.', '-', $key);
        $old = $all['texts'][$name] ?? [];
        unset($all['texts'][$name]);
        $own = [];

        foreach ($words ?? [] as $part => $texts) {
            foreach ($texts as $locale => $text) {
                if (filled($text) && $text !== OrderTexts::start($side, $key, $part, $locale)) {
                    $own[$part][$locale] = (string) $text;
                }
            }
        }

        if ($own !== []) {
            $all['texts'][$name] = $own;
        }

        self::write($all, $own === [] ? 'words_reset' : 'words', ['event' => OrderEvents::label($side, (string) OrderEvents::eventOf($side, $key))], ['words' => [$old, $own]], ['notice' => $side.'.'.$key]);
    }

    /** Use these values without the database (tests). Null goes back to the database. @param array<string, mixed>|null $values */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : self::merge($values);
    }

    // ------------------------------------------------------- the seller's own

    /** Events this seller pays an SMS for. @return list<string> */
    public static function ofSeller(Business $business): array
    {
        return array_values(array_intersect(array_keys(OrderEvents::OF_BUYER), (array) (((array) $business->settings)[self::SELLER_KEY] ?? [])));
    }

    /** @param list<string> $events */
    public static function saveSeller(Business $business, array $events): void
    {
        DB::transaction(function () use ($business, $events) {
            $row = Business::query()->lockForUpdate()->findOrFail($business->getKey());
            $was = self::ofSeller($row);
            $now = array_values(array_intersect(array_keys(OrderEvents::OF_BUYER), $events));

            if ($was === $now) {
                return;
            }

            $row->forceFill(['settings' => [...(array) $row->settings, self::SELLER_KEY => $now]])->save();
            Audit::record('commerce.seller.order.sms_events', $row,
                summary: __('order_messages.audit.seller', ['count' => Display::number(count($now))], 'bn'), changes: ['events' => [$was, $now]], business: $row);
        });
    }

    // -------------------------------------------------------------- inside

    /** @param array<string, mixed> $changes @param array<string, mixed> $meta @param array<string, string> $fill */
    private static function write(array $new, string $action, array $fill, array $changes, array $meta): void
    {
        DB::transaction(function () use ($new, $action, $fill, $changes, $meta) {
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            Audit::record('platform.order_messages.'.$action, $setting, summary: __('order_messages.audit.'.$action, $fill, 'bn'), changes: $changes, meta: $meta, business: false);
        });
    }

    private static function merge(array $saved): array
    {
        $switches = [];

        foreach ([OrderEvents::BUYER, OrderEvents::SELLER] as $side) {
            foreach (OrderEvents::of($side) as $event => $row) {
                $have = (array) ($saved['switches'][$side][$event] ?? []);
                $start = match (true) {
                    $side === OrderEvents::SELLER => ['push' => true],
                    $row['sms_only'] ?? false => ['sms' => false],
                    default => ['app' => $row['app'], 'push' => $row['app'], 'sms' => false],
                };

                foreach ($start as $channel => $on) {
                    $switches[$side][$event][$channel] = (bool) ($have[$channel] ?? $on);
                }
            }
        }

        $limits = [];

        foreach (self::LIMITS as $key) {
            $limits[$key] = (int) ($saved['limits'][$key] ?? config('hisabdali.order_messages.'.$key, self::DEFAULTS[$key]));
        }

        return ['switches' => $switches, 'texts' => (array) ($saved['texts'] ?? []), 'limits' => $limits];
    }
}
