<?php

namespace App\Modules\LaundrySms\Support;

use App\Models\Business;
use App\Modules\LaundrySms\Models\LaundryMessage;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sms\Support\SmsText;
use App\Support\Display;

/** M43.06 The words of a message: the laundry's own or those of lang laundry_sms.texts, with {name}, {order} and so on filled in. Long names are cut, so that no SMS costs more than the page says. Added by hand (batch 27). */
final class ReadyWords
{
    /** What may stand in {}. */
    public const FIELDS = ['name', 'business', 'order', 'pieces', 'due', 'day', 'days'];

    public const TEXTS = ['ready', 'again'];

    public static function template(Business $business, string $which, string $locale): string
    {
        $own = ReadySettings::of($business)[$which.'_'.$locale] ?? null;

        return filled($own) ? (string) $own : self::start($which, $locale);
    }

    /** The words of the software. */
    public static function start(string $which, string $locale): string
    {
        return (string) __('laundry_sms.texts.'.$which, [], $locale);
    }

    /** The finished text for one customer, in the language of the papers of the business. */
    public static function text(Business $business, WaitingItem $item): string
    {
        $locale = ReadySettings::locale($business);

        return self::fill($business, self::template($business, $item->kind === LaundryMessage::READY ? 'ready' : 'again', $locale), [
            'name' => $item->order->name(), 'order' => (int) $item->order->serial, 'pieces' => $item->pieces, 'due' => $item->due, 'day' => $item->order->ready_at->setTimezone('Asia/Dhaka'), 'days' => $item->days,
        ], $locale);
    }

    /** A sample for the page, with short everyday values. */
    public static function sample(Business $business, string $which, string $locale): string
    {
        return self::fill($business, self::template($business, $which, $locale), ['name' => $locale === 'bn' ? 'রিনা আক্তার' : 'Rina Akter', 'order' => 123, 'pieces' => 4, 'due' => 14000, 'day' => ReadySettings::now()->subDays($which === 'ready' ? 0 : 7), 'days' => $which === 'ready' ? 0 : 7], $locale);
    }

    /** SMS parts these words need at most: long names, in Bangla letters. */
    public static function mostParts(Business $business, string $template, string $locale): int
    {
        $long = fn (string $what) => str_repeat('ক', (int) ReadySettings::get('letters.'.$what));

        return SmsText::segments(self::fill($business, str_replace('{business}', $long('business'), $template), ['name' => $long('name'), 'order' => 999999, 'pieces' => 300, 'due' => 9999999, 'day' => ReadySettings::now(), 'days' => 120], $locale));
    }

    /** The {} nobody knows. @return list<string> */
    public static function unknown(string $template): array
    {
        preg_match_all('/\{([^{}]*)\}/u', $template, $found);

        return array_values(array_unique(array_diff($found[1], self::FIELDS)));
    }

    /** @param array<string, mixed> $values */
    private static function fill(Business $business, string $template, array $values, string $locale): string
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            return trim(strtr($template, [
                '{business}' => self::cut((string) $business->name, 'business'), '{name}' => self::cut((string) $values['name'], 'name'), '{order}' => Display::digits((string) $values['order']), '{pieces}' => Display::number((int) $values['pieces']),
                '{due}' => $values['due'] > 0 ? (string) preg_replace('/\.(00|০০)$/u', '', Money::show((int) $values['due'])) : (string) __('laundry_sms.no_due'), '{day}' => Display::date($values['day']), '{days}' => Display::number((int) $values['days']),
            ]));
        } finally {
            app()->setLocale($was);
        }
    }

    /** Whole words up to the most letters; a single long word is cut. */
    private static function cut(string $text, string $what): string
    {
        $most = (int) ReadySettings::get('letters.'.$what);
        $text = trim((string) preg_replace('/[\s{}]+/u', ' ', $text));

        if (mb_strlen($text) <= $most) {
            return $text;
        }

        $short = mb_substr($text, 0, $most + 1);
        $space = mb_strrpos($short, ' ');

        return rtrim($space !== false && $space > 0 ? mb_substr($short, 0, $space) : mb_substr($text, 0, $most), ' ,-');
    }
}
