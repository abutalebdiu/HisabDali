<?php

namespace App\Modules\Notifications\Support;

use App\Modules\Templates\Models\NotificationTemplate;
use DateTimeInterface;
use Illuminate\Support\Facades\Log;

/**
 * M22.02 / M22.03 The texts of one notification for one language. Added by
 * hand.
 *
 *  - In-app: the active "in_app" template of the type (Templates module,
 *    PG-D14), filled with the values; when there is none, the caller's
 *    data title/body (a string, or ['bn' => …, 'en' => …]), or title_key /
 *    body_key (lang keys, filled with the same values as :name).
 *  - Push (lock screen): the type's push template (or an active "push"
 *    template of the same key) when every variable it uses is lock-safe
 *    (BR-M22.02-06; refused otherwise, AC-M22.02-02: no push); else a
 *    general text per group that names no amount, person or business
 *    ("হিসাবডালি: মজুদ নিয়ে নতুন খবর আছে", lang notifications.push.by_group,
 *    FR-M22.02-04).
 *  - Values: whole numbers in Bangla digits for bn, decimals with grouping
 *    and two places ("১২,৫০০.৫০"), dates as DD/MM/YYYY (BR-M22.03-01).
 *    {app} is the app's name unless given.
 */
final class Render
{
    /**
     * Keys of $data that steer Notify and are never template values or stored
     * in payload. title and body are values too (a template may use {title},
     * as reminder.payment_due does) and the fallback text when there is no
     * template.
     */
    public const RESERVED = ['title_key', 'body_key', '_dedupe', '_push_dedupe', '_no_push', '_pinned', '_subject_type', '_subject_id'];

    private const BN = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    /** @return array{title: ?string, body: string}|null null when there is no text at all */
    public static function inApp(string $type, string $locale, array $data): ?array
    {
        $values = self::values($data, $locale);

        if (class_exists(NotificationTemplate::class)) {
            $rendered = NotificationTemplate::render($type, 'in_app', $locale, $values);
            if ($rendered !== null && trim($rendered['body']) !== '') {
                return ['title' => self::cut($rendered['title'], (int) NotifySettings::get('title_max_chars')), 'body' => self::cut($rendered['body'], self::bodyMax($type))];
            }
        }

        $title = self::given($data, 'title', $locale, $values);
        $body = self::given($data, 'body', $locale, $values);

        if ($body === null || trim($body) === '') {
            return null;
        }

        return ['title' => self::cut($title, (int) NotifySettings::get('title_max_chars')), 'body' => self::cut($body, self::bodyMax($type))];
    }

    /** The lock-screen text, or null when the push template uses a variable that is not lock-safe (no push). */
    public static function push(string $type, string $group, ?string $pushTemplate, string $locale, array $data): ?string
    {
        $values = self::values($data, $locale);
        $max = (int) NotifySettings::get('push_max_chars');

        if (class_exists(NotificationTemplate::class)) {
            foreach (array_filter([$pushTemplate, $type]) as $key) {
                $template = NotificationTemplate::query()->where('key', $key)->where('channel', 'push')->where('status', NotificationTemplate::ACTIVE)->first();
                if ($template === null) {
                    continue;
                }

                $used = NotificationTemplate::usedIn($template->bodyFor($locale).' '.$template->titleFor($locale));
                $unsafe = array_values(array_diff($used, (array) NotifySettings::get('lock_safe_vars')));
                if ($unsafe !== []) {
                    Log::warning('notifications.push.not_lock_safe', ['template' => $key, 'variables' => $unsafe]);

                    return null;
                }

                return self::cut(NotificationTemplate::fillText($template->bodyFor($locale), $values), $max);
            }
        }

        $key = 'notifications.push.by_group.'.$group;

        return self::cut(__(__($key, [], $locale) === $key ? 'notifications.push.generic' : $key, ['app' => $values['app']], $locale), $max);
    }

    /** The daily-limit summary push (MSG-M22.02-09). */
    public static function summary(int $n, string $locale): string
    {
        return __('notifications.push.more_today', ['n' => self::number($n, $locale)], $locale);
    }

    /** @return array<string, string> scalar values ready for {placeholders} */
    public static function values(array $data, string $locale): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            if (! is_string($key) || in_array($key, self::RESERVED, true)) {
                continue;
            }

            $out[$key] = match (true) {
                $value instanceof DateTimeInterface => self::digits($value->format('d/m/Y'), $locale),
                is_int($value), is_float($value) => self::number($value, $locale),
                is_bool($value) => $value ? '1' : '0',
                is_string($value) => $value,
                $value === null => '',
                default => null,
            };

            if ($out[$key] === null) {
                unset($out[$key]);
            }
        }

        $out['app'] ??= __('notifications.app_name', [], $locale);

        return $out;
    }

    /** Whole numbers as they are, decimals with South Asian grouping and two places; Bangla digits for bn. */
    public static function number(int|float $value, string $locale): string
    {
        if (is_int($value)) {
            return self::digits((string) $value, $locale);
        }

        $fixed = number_format(abs($value), 2, '.', '');
        [$whole, $part] = explode('.', $fixed);
        $last3 = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $grouped = $rest === '' ? $last3 : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;

        return self::digits(($value < 0 ? '-' : '').$grouped.'.'.$part, $locale);
    }

    public static function digits(string $value, string $locale): string
    {
        return $locale === 'bn' ? strtr($value, self::BN) : $value;
    }

    private static function given(array $data, string $field, string $locale, array $values): ?string
    {
        $text = $data[$field] ?? null;

        if (is_array($text)) {
            $text = $text[$locale] ?? $text['bn'] ?? null;
        }

        if (is_string($text) && $text !== '') {
            return self::fill($text, $values);
        }

        $key = $data[$field.'_key'] ?? null;

        if (is_string($key) && $key !== '' && __($key, [], $locale) !== $key) {
            return (string) __($key, $values, $locale);
        }

        return null;
    }

    /** {placeholder} → value; an unknown one is left empty (as NotificationTemplate::fillText). */
    public static function fill(string $text, array $values): string
    {
        return (string) preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/', fn (array $m) => (string) ($values[$m[1]] ?? ''), $text);
    }

    private static function bodyMax(string $type): int
    {
        return in_array($type, (array) NotifySettings::get('in_app_long_types'), true) ? 2000 : (int) NotifySettings::get('in_app_max_chars');
    }

    private static function cut(?string $text, int $max): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = trim($text);

        return $max > 0 && mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }
}
