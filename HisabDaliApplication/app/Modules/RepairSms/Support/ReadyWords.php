<?php

namespace App\Modules\RepairSms\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\RepairSms\Models\RepairMessage;
use App\Modules\Sms\Support\SmsText;
use App\Support\Display;

/** M63.03 The words of a message: the shop's own or those of lang repair_sms.text, with {name}, {ticket} and so on filled in. Long names are cut, so that no SMS costs more than the page says. Added by hand (batch 38). */
final class ReadyWords
{
    /** What may stand in {}. */
    public const FIELDS = ['name', 'business', 'ticket', 'thing', 'due'];

    public static function template(Business $business, string $locale): string
    {
        $own = ReadySettings::of($business)['ready_'.$locale] ?? null;

        return filled($own) ? (string) $own : self::start($locale);
    }

    /** The words of the software. */
    public static function start(string $locale): string
    {
        return (string) __('repair_sms.text', [], $locale);
    }

    /** The finished text for one customer, in the language of the papers of the business. */
    public static function text(Business $business, WaitingItem $item): string
    {
        $locale = ReadySettings::locale($business);

        $template = $item->kind === RepairMessage::FAILED_REPAIR ? (string) __('repair_sms.text_failed', [], $locale) : self::template($business, $locale);

        return self::fill($business, $template, ['name' => $item->ticket->name(), 'ticket' => (int) $item->ticket->serial, 'thing' => self::thing($item->ticket, $locale), 'due' => $item->due], $locale);
    }

    /** A sample for the page, with short everyday values. */
    public static function sample(Business $business, string $locale): string
    {
        return self::fill($business, self::template($business, $locale), ['name' => $locale === 'bn' ? 'রিনা আক্তার' : 'Rina Akter', 'ticket' => 123, 'thing' => __('repairs.kinds.phone', [], $locale).' Samsung A12', 'due' => 60000], $locale);
    }

    /** SMS parts these words need at most: long names, in Bangla letters. */
    public static function mostParts(Business $business, string $template, string $locale): int
    {
        $long = fn (string $what) => str_repeat('ক', (int) ReadySettings::get('letters.'.$what));

        return SmsText::segments(self::fill($business, str_replace('{business}', $long('business'), $template), ['name' => $long('name'), 'ticket' => 999999, 'thing' => $long('thing'), 'due' => 9999999], $locale));
    }

    /** The {} nobody knows. @return list<string> */
    public static function unknown(string $template): array
    {
        preg_match_all('/\{([^{}]*)\}/u', $template, $found);

        return array_values(array_unique(array_diff($found[1], self::FIELDS)));
    }

    /** What it is and its model; a long number in the model (an IMEI) is left out. */
    private static function thing(RepairTicket $ticket, string $locale): string
    {
        return trim(__('repairs.kinds.'.$ticket->kind, [], $locale).' '.preg_replace('/(?<![\p{L}0-9০-৯])(?:[0-9০-৯][\s-]?){9,}/u', '', (string) $ticket->model));
    }

    /** @param array<string, mixed> $values */
    private static function fill(Business $business, string $template, array $values, string $locale): string
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            return trim(strtr($template, [
                '{business}' => self::cut((string) $business->name, 'business'), '{name}' => self::cut((string) $values['name'], 'name'), '{ticket}' => Display::digits((string) $values['ticket']), '{thing}' => self::cut((string) $values['thing'], 'thing'),
                '{due}' => $values['due'] > 0 ? (string) preg_replace('/\.(00|০০)$/u', '', Money::show((int) $values['due'])) : (string) __('repair_sms.no_due'),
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
