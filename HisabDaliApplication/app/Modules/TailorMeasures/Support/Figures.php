<?php

namespace App\Modules\TailorMeasures\Support;

use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Support\BanglaInput;
use App\Support\Display;

/**
 * M62.02 Figures of a measuring: inches in quarters (whole numbers inside, so
 * 40½ is 162), typed as 40.5, 40½, 40 1/2 or ৪০.৫. A set is
 * {places: list of {key, bn, en, q}, sit}: it keeps the words of its places,
 * so that a later change of the list does not change what was measured.
 * Added by hand (batch 37).
 */
final class Figures
{
    private const PARTS = ['¼' => 1, '½' => 2, '¾' => 3, '1/4' => 1, '1/2' => 2, '3/4' => 3, '2/4' => 2];

    /** Quarters of an inch, or null when this is no measurement. */
    public static function parse(mixed $typed): ?int
    {
        if (! is_string($typed) && ! is_int($typed) && ! is_float($typed)) {
            return null;
        }

        $text = trim((string) preg_replace('/(ইঞ্চি|inches|inch|in|["″”])\s*$/ui', '', trim((string) BanglaInput::digits((string) $typed))));
        $quarters = 0;

        foreach (self::PARTS as $part => $worth) {
            // "40 1/2" and "40½", but not "401/2".
            $pattern = str_contains($part, '/') ? '~(^|\s)'.$part.'$~u' : '~'.$part.'$~u';

            if (preg_match($pattern, $text) === 1) {
                [$quarters, $text] = [$worth, trim((string) preg_replace($pattern, '', $text))];

                if ($text === '') {
                    return $worth;
                }

                break;
            }
        }

        if (preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $text, $m) !== 1 || ($quarters > 0 && isset($m[2]))) {
            return null;
        }

        $hundredths = (int) str_pad($m[2] ?? '0', 2, '0');

        return $hundredths % 25 === 0 ? (int) $m[1] * 4 + intdiv($hundredths, 25) + $quarters : null;
    }

    /** "৪০½" */
    public static function show(int $quarters): string
    {
        [$whole, $rest] = [intdiv($quarters, 4), ['', '¼', '½', '¾'][$quarters % 4]];

        return ($whole === 0 && $rest !== '' ? '' : Display::number($whole)).$rest;
    }

    /**
     * What was typed for a kind of clothes, or null when nothing was.
     *
     * @param  array<string, mixed>  $typed  key of the place => what was typed
     * @return array{places: list<array{key: string, bn: string, en: ?string, q: int}>, sit: ?string}|null
     *
     * @throws TailorException figure
     */
    public static function of(TailorGarment $garment, array $typed, mixed $sit = null, string $field = 'figures'): ?array
    {
        $places = [];

        foreach ((array) $garment->fields as $f) {
            $given = $typed[$f['key']] ?? null;

            if (is_array($given) || blank($given)) {
                continue;
            }

            $q = self::parse($given);

            if ($q === null || $q < 1 || $q > 4 * (int) TailorSettings::get('inch_max')) {
                throw new TailorException('tailor_measures.figure', ['place' => $garment->places()[$f['key']], 'most' => Display::number((int) TailorSettings::get('inch_max'))], $field.'.'.$f['key']);
            }

            $places[] = ['key' => (string) $f['key'], 'bn' => (string) $f['bn'], 'en' => $f['en'] ?? null, 'q' => $q];
        }

        $sit = is_string($sit) && trim($sit) !== '' ? mb_substr(trim($sit), 0, 100) : null;

        return $places === [] ? null : ['places' => $places, 'sit' => $sit];
    }

    /** What stands in the boxes: key => "40.5". @param array<string, mixed>|null $set @return array<string, string> */
    public static function typed(?array $set): array
    {
        return collect($set['places'] ?? [])->mapWithKeys(fn (array $p) => [(string) $p['key'] => Display::digits(rtrim(rtrim(number_format($p['q'] / 4, 2, '.', ''), '0'), '.'))])->all();
    }

    /** Word => "৪০½", for a page. @param array<string, mixed>|null $set @return list<array{0: string, 1: string}> */
    public static function rows(?array $set, ?string $locale = null): array
    {
        $en = ($locale ?? app()->getLocale()) === 'en';

        return array_map(fn (array $p) => [(string) ($en && filled($p['en'] ?? null) ? $p['en'] : $p['bn']), self::show((int) $p['q'])], array_values($set['places'] ?? []));
    }
}
