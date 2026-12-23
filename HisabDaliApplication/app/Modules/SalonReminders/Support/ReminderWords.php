<?php

namespace App\Modules\SalonReminders\Support;

use App\Models\Business;
use App\Modules\SalonReminders\Models\SalonReminder;
use App\Modules\SalonReminders\Models\SalonReminderRule;
use App\Modules\Sms\Support\SmsText;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M42.06 The words of a reminder: the salon's own or those of lang
 * salon_reminders.texts, with {name}, {time} and so on filled in. Long names
 * are cut, so that no SMS costs more than the page says. Added by hand
 * (batch 26).
 */
final class ReminderWords
{
    /** What may stand in {} for a kind. @return list<string> */
    public static function fields(string $kind): array
    {
        return match ($kind) {
            SalonReminderRule::AFTER_SERVICE => ['name', 'business', 'service', 'days'],
            SalonReminderRule::PACKAGE_ENDING => ['name', 'business', 'package', 'date', 'left'],
            SalonReminderRule::CARD_ENDING => ['name', 'business', 'date'],
            SalonReminderRule::NO_VISIT => ['name', 'business', 'days'],
            default => ['name', 'business', 'date', 'time', 'service'],
        };
    }

    /** The words with their {} for a kind, own ones first. */
    public static function template(string $kind, ?SalonReminderRule $rule, string $locale): string
    {
        $own = $rule === null || $kind === SalonReminder::MOVED ? null : $rule->getAttribute('text_'.$locale);

        return filled($own) ? (string) $own : self::start($kind, $locale);
    }

    /** The words of the software. */
    public static function start(string $kind, string $locale): string
    {
        return (string) __('salon_reminders.texts.'.$kind, [], $locale);
    }

    /** The finished text for one customer, in the language of the papers of the business. */
    public static function text(Business $business, DueItem $item): string
    {
        $locale = ReminderSettings::locale($business);

        return self::fill($business, self::template($item->kind, $item->rule, $locale), $item->values, $locale);
    }

    /** A sample for the page, with short everyday values. */
    public static function sample(Business $business, string $template, string $locale): string
    {
        $bn = $locale === 'bn';
        $day = ReminderSettings::now()->addDay();

        return self::fill($business, $template, ['name' => $bn ? 'রিনা আক্তার' : 'Rina Akter', 'service' => $bn ? 'চুল কাটা' : 'Hair cut', 'package' => $bn ? 'ফেসিয়াল প্যাকেজ' : 'Facial package',
            'date' => $day, 'time' => $day->setTime(16, 30), 'days' => 30, 'left' => 3], $locale);
    }

    /** SMS parts this text needs at most: long names, in Bangla letters. */
    public static function mostParts(Business $business, string $template, string $locale): int
    {
        $long = fn (string $what) => str_repeat('ক', (int) ReminderSettings::get('letters.'.$what));
        $day = CarbonImmutable::parse('2026-12-22 18:30', 'Asia/Dhaka');

        return SmsText::segments(self::fill($business, $template, ['name' => $long('name'), 'service' => $long('service'), 'package' => $long('package'), 'date' => $day, 'time' => $day, 'days' => 365, 'left' => 100], $locale));
    }

    /** The {} that this kind does not know. @return list<string> */
    public static function unknown(string $kind, string $template): array
    {
        preg_match_all('/\{([^{}]*)\}/u', $template, $found);

        return array_values(array_unique(array_diff($found[1], self::fields($kind))));
    }

    /** "বিকাল ৪:৩০", "4:30 PM" */
    public static function time(CarbonImmutable $at, string $locale): string
    {
        $at = $at->setTimezone('Asia/Dhaka');
        $part = match (true) {
            $at->hour < 6 => 'night', $at->hour < 12 => 'morning', $at->hour < 15 => 'noon', $at->hour < 18 => 'afternoon', $at->hour < 20 => 'evening', default => 'night'
        };

        return self::in($locale, fn () => (string) __('salon_reminders.clock.'.$part, ['time' => Display::digits($at->format('g:i'))]));
    }

    /** @param array<string, mixed> $values */
    private static function fill(Business $business, string $template, array $values, string $locale): string
    {
        return self::in($locale, function () use ($business, $template, $values, $locale) {
            $with = ['{business}' => self::cut((string) $business->name, 'business')];

            foreach ($values as $key => $value) {
                $with['{'.$key.'}'] = match ($key) {
                    'time' => self::time($value, $locale),
                    'date' => Display::date($value->setTimezone('Asia/Dhaka')),
                    'days', 'left' => Display::number((int) $value),
                    default => self::cut((string) $value, $key),
                };
            }

            return trim(strtr($template, $with));
        });
    }

    /** Whole words up to the most letters; a single long word is cut. */
    private static function cut(string $text, string $what): string
    {
        $most = (int) ReminderSettings::get('letters.'.$what);
        $text = trim((string) preg_replace('/[\s{}]+/u', ' ', $text));

        if (mb_strlen($text) <= $most) {
            return $text;
        }

        $short = mb_substr($text, 0, $most + 1);
        $space = mb_strrpos($short, ' ');

        return rtrim($space !== false && $space > 0 ? mb_substr($short, 0, $space) : mb_substr($text, 0, $most), ' ,-');
    }

    private static function in(string $locale, \Closure $do): string
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $do();
        } finally {
            app()->setLocale($was);
        }
    }
}
