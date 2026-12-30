<?php

namespace App\Modules\GarageReminders\Support;

use App\Models\Business;
use App\Modules\Sms\Support\SmsText;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M84.05 The words of an SMS: the garage's own or those of lang garage_sms.text, with {name}, {vehicle} and so on filled in. Long names are cut, so that no SMS costs more than the page says. There is no field for a sum: money never goes into it. Added by hand (batch 47). */
final class SmsWords
{
    /** What may stand in {}, by kind. */
    public const FIELDS = ['ready' => ['name', 'business', 'vehicle', 'job'], 'service' => ['name', 'business', 'vehicle', 'work', 'when']];

    public static function template(Business $business, string $kind, string $locale): string
    {
        $own = SmsRules::of($business)[$kind.'_'.$locale] ?? null;

        return filled($own) ? (string) $own : self::start($kind, $locale);
    }

    /** The words of the software. */
    public static function start(string $kind, string $locale): string
    {
        return (string) __('garage_sms.text.'.$kind, [], $locale);
    }

    /** The finished text for one customer, in the language of the papers of the garage. */
    public static function text(Business $business, SmsItem $item): string
    {
        $locale = SmsRules::locale($business);

        return self::fill($business, self::template($business, $item->kind, $locale), ['name' => $item->party->name, 'vehicle' => $item->vehicleText($locale), 'job' => (string) $item->job?->serial, 'work' => (string) $item->reminder?->work, 'day' => $item->reminder?->look_on?->toDateString(), 'guess' => (bool) $item->reminder?->isGuess()], $locale);
    }

    /** A sample for the page, with short everyday values. */
    public static function sample(Business $business, string $kind, string $locale): string
    {
        $bn = $locale === 'bn';

        return self::fill($business, self::template($business, $kind, $locale), ['name' => $bn ? 'করিম মিয়া' : 'Karim Mia', 'vehicle' => $bn ? 'ঢাকা মেট্রো-ল ১২-৩৪৫৬' : 'Dhaka Metro-LA 12-3456', 'job' => '12', 'work' => $bn ? 'ইঞ্জিন অয়েল বদল' : 'engine oil change', 'day' => SmsRules::now()->addDays((int) (SmsRules::of($business)['before'] ?? 1))->toDateString(), 'guess' => false], $locale);
    }

    /** SMS parts these words need at most: long names, in Bangla letters. */
    public static function mostParts(Business $business, string $template, string $locale): int
    {
        $long = fn (string $what) => str_repeat('ক', (int) SmsRules::get('letters.'.$what));

        return SmsText::segments(self::fill($business, str_replace('{business}', $long('business'), $template), ['name' => $long('name'), 'vehicle' => $long('vehicle'), 'job' => '999999', 'work' => $long('work'), 'day' => '2027-12-28', 'guess' => true], $locale));
    }

    /** The {} nobody knows in this SMS. @return list<string> */
    public static function unknown(string $template, string $kind): array
    {
        preg_match_all('/\{([^{}]*)\}/u', $template, $found);

        return array_values(array_unique(array_diff($found[1], self::FIELDS[$kind])));
    }

    /** @param array{name: string, vehicle: string, job: string, work: string, day: ?string, guess: bool} $values */
    private static function fill(Business $business, string $template, array $values, string $locale): string
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            $day = $values['day'] === null ? '' : Display::date(CarbonImmutable::parse($values['day']));

            return trim(strtr($template, [
                '{business}' => self::cut((string) $business->name, 'business'), '{name}' => self::cut($values['name'], 'name'), '{vehicle}' => self::cut($values['vehicle'], 'vehicle'), '{job}' => Display::digits($values['job']), '{work}' => self::cut($values['work'], 'work'),
                // A day that was only worked out is called a guess.
                '{when}' => $day === '' ? (string) __('garage_sms.soon') : (string) __('garage_sms.'.($values['guess'] ? 'about_day' : 'on_day'), ['day' => $day]),
            ]));
        } finally {
            app()->setLocale($was);
        }
    }

    /** Whole words up to the most letters; a single long word is cut. A long number (a mobile somebody typed into a name) is left out. */
    private static function cut(string $text, string $what): string
    {
        $most = (int) SmsRules::get('letters.'.$what);
        $text = trim((string) preg_replace(['/(?<![\p{L}0-9০-৯])(?:\+?[0-9০-৯][\s-]?){10,}/u', '/[\s{}]+/u'], ' ', $text));

        if (mb_strlen($text) <= $most) {
            return $text;
        }

        $short = mb_substr($text, 0, $most + 1);
        $space = mb_strrpos($short, ' ');

        return rtrim($space !== false && $space > 0 ? mb_substr($short, 0, $space) : mb_substr($text, 0, $most), ' ,-');
    }
}
