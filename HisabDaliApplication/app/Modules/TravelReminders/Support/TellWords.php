<?php

namespace App\Modules\TravelReminders\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sms\Support\SmsText;
use App\Modules\TravelReminders\Models\TravelMessage;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M44.06 The words of a message: the agency's own or those of lang
 * travel_reminders.texts, with {group}, {day} and so on filled in. Long names
 * are cut, so that no SMS costs more than the page says. Which paper is
 * missing, a number of a paper or anything about health has no word here.
 * Added by hand (batch 28).
 */
final class TellWords
{
    private const ALWAYS = ['name', 'business', 'group', 'booking'];

    /** What may stand in {} besides ALWAYS. */
    private const FIELDS = [TravelMessage::DEPARTURE => ['day', 'days', 'gather'], TravelMessage::PAPERS => ['day', 'days'], TravelMessage::DUE => ['due', 'due_day']];

    /** Not in an SMS, whoever writes the words. */
    private const PRIVATE = '/পাসপোর্ট\s*(নম্বর|নং|নাম্বার)|স্বাস্থ্য|অসুস্থ|অসুখ|এনআইডি|\b(passport\s*(number|no)|health|illness|nid)\b/iu';

    /** @return list<string> */
    public static function fields(string $which): array
    {
        return [...self::ALWAYS, ...self::FIELDS[$which]];
    }

    public static function template(Business $business, string $which, string $locale): string
    {
        $own = ReminderSettings::of($business)[$which.'_'.$locale] ?? null;

        return filled($own) ? (string) $own : self::start($which, $locale);
    }

    /** The words of the software. */
    public static function start(string $which, string $locale): string
    {
        return (string) __('travel_reminders.texts.'.$which, [], $locale);
    }

    /** The words about a departure name the hour and the place. */
    public static function saysWhere(Business $business): bool
    {
        return str_contains(self::template($business, TravelMessage::DEPARTURE, ReminderSettings::locale($business)), '{gather}');
    }

    /** The finished text for one customer, in the language of the papers of the business. */
    public static function text(Business $business, TellItem $item): string
    {
        $locale = ReminderSettings::locale($business);
        $group = $item->booking->group;

        return self::fill($business, self::template($business, $item->kind, $locale), [
            'name' => $item->booking->party?->name, 'group' => $group->name, 'booking' => $item->booking->number(), 'day' => $group->departs_on, 'days' => max(0, Ahead::left($group->departs_on)),
            'gather' => fn () => Gather::known($group) ? Gather::text($group, self::cut((string) $group->gather_place, 'place')) : __('travel_reminders.gather_later'), 'due' => $item->due, 'due_day' => CarbonImmutable::parse($item->about),
        ], $locale);
    }

    /** A sample for the page, with short everyday values. */
    public static function sample(Business $business, string $which, string $locale): string
    {
        return self::fill($business, self::template($business, $which, $locale), [
            'name' => $locale === 'bn' ? 'রিনা আক্তার' : 'Rina Akter', 'group' => $locale === 'bn' ? 'ওমরাহ মার্চ' : 'Umrah March', 'booking' => 'TV-0012', 'day' => ReminderSettings::now()->addDays(3), 'days' => 3,
            'gather' => fn () => self::gather($locale === 'bn' ? 'হাজি ক্যাম্প' : 'Hajj Camp'), 'due' => 2500000, 'due_day' => ReminderSettings::now()->addDays(3),
        ], $locale);
    }

    /** SMS parts these words need at most: long names, in Bangla letters. */
    public static function mostParts(Business $business, string $template, string $locale): int
    {
        $long = fn (string $what) => str_repeat('ক', (int) ReminderSettings::get('letters.'.$what));

        return SmsText::segments(self::fill($business, str_replace('{business}', $long('business'), $template), [
            'name' => $long('name'), 'group' => $long('group'), 'booking' => 'TV-26-SRV0-00000', 'day' => ReminderSettings::now(), 'days' => 365, 'gather' => fn () => self::gather($long('place')), 'due' => 999999999, 'due_day' => ReminderSettings::now(),
        ], $locale));
    }

    /** The {} that do not belong into these words. @return list<string> */
    public static function unknown(string $which, string $template): array
    {
        preg_match_all('/\{([^{}]*)\}/u', $template, $found);

        return array_values(array_unique(array_diff($found[1], self::fields($which))));
    }

    /** Numbers of papers and health are nobody's business in an SMS. */
    public static function isPrivate(string $template): bool
    {
        return preg_match(self::PRIVATE, $template) === 1;
    }

    private static function gather(string $place): string
    {
        $at = ReminderSettings::now()->addDays(2)->setTime(20, 30);

        return Display::date($at).', '.Gather::hour($at).', '.$place;
    }

    /** @param array<string, mixed> $values */
    private static function fill(Business $business, string $template, array $values, string $locale): string
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            return trim(strtr($template, [
                '{business}' => self::cut((string) $business->name, 'business'), '{name}' => self::cut((string) $values['name'], 'name'), '{group}' => self::cut((string) $values['group'], 'group'), '{booking}' => Display::digits((string) $values['booking']),
                '{day}' => Display::date($values['day']), '{days}' => Display::number((int) $values['days']), '{gather}' => (string) $values['gather'](),
                '{due}' => (string) preg_replace('/\.(00|০০)$/u', '', Money::show((int) $values['due'])), '{due_day}' => Display::date($values['due_day']),
            ]));
        } finally {
            app()->setLocale($was);
        }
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
}
