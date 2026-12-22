<?php

namespace App\Modules\AiDrafts\Support;

use App\Support\BanglaInput;

/**
 * M36.03 The model's reading of a paper, made ready for the same resolver
 * the typed sentences go through. Plain PHP, no database. Added by hand
 * (batch 11).
 *
 *  - the answer goes through AiJson (unknown keys dropped);
 *  - paper_text (every line on the paper) takes the place of the user's
 *    words: a figure the model gives that does not stand there is marked;
 *  - printed money, dates and short units are written the way the readers
 *    know: "৳১,২০০/-" → "১,২০০", "12.12.26" and "22 Dec 2026" → "d/m/Y",
 *    "Pcs" → "piece";
 *  - mark(): fields the model was unsure of become "look at this".
 */
final class PhotoReading
{
    public const PAPERS = ['receipt', 'memo', 'challan', 'unsure'];

    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
        'জানু' => 1, 'ফেব্রু' => 2, 'মার্চ' => 3, 'এপ্রিল' => 4, 'মে' => 5, 'জুন' => 6, 'জুলাই' => 7, 'আগস্ট' => 8, 'অগাস্ট' => 8, 'সেপ্টে' => 9, 'অক্টো' => 10, 'নভে' => 11, 'ডিসে' => 12,
    ];

    /** Names the model uses in "unsure" => field paths of the draft. */
    private const PATHS = ['date' => 'voucher_date', 'party' => 'party', 'discount' => 'discount'];

    /** @return array AiJson::normalize() with paper_text and unsure added */
    public static function normalize(?array $json): array
    {
        $ai = AiJson::normalize($json);
        $units = (array) AiDraftSettings::get('photo.unit_words');

        foreach ($ai['lines'] as $i => $line) {
            foreach (['qty', 'rate', 'amount'] as $k) {
                $ai['lines'][$i][$k] = self::num($line[$k]);
            }
            foreach (['unit_words', 'rate_unit_words'] as $k) {
                $word = rtrim(mb_strtolower((string) $line[$k]), '. ');
                $ai['lines'][$i][$k] = $units[$word] ?? $line[$k];
            }
        }
        foreach ($ai['payments'] as $i => $p) {
            $ai['payments'][$i]['amount'] = self::num($p['amount']);
        }
        // A row the model left empty (it copied the shape of the answer) is no row.
        $ai['lines'] = array_values(array_filter($ai['lines'], fn ($l) => $l['item_words'] !== null || $l['category_words'] !== null || $l['amount'] !== null || $l['qty'] !== null));
        $ai['payments'] = array_values(array_filter($ai['payments'], fn ($p) => $p['amount'] !== null || $p['account_words'] !== null));
        foreach (['discount', 'total'] as $k) {
            $ai[$k] = self::num($ai[$k]);
        }

        // Only a date that stands on the paper: the model's own guess is not taken.
        $ai['date'] = ['words' => self::date($ai['date']['words'] ?? $ai['date']['guess'] ?? null), 'guess' => null];
        $ai['paper_text'] = self::lines($json['paper_text'] ?? null);
        $ai['unsure'] = self::unsure($json['unsure'] ?? null);

        return $ai;
    }

    /** The paper's lines as one text for the number and word checks. */
    public static function text(array $ai): string
    {
        return implode(' । ', array_map(fn ($l) => self::money($l), $ai['paper_text']));
    }

    /** "৳ 1,200.00/-", "Tk. 1200/=" → "1,200.00", "1200". */
    public static function money(string $words): string
    {
        $words = preg_replace('/(?<![\p{L}\p{M}])(tk|bdt|taka)(?![\p{L}\p{M}])\.?/iu', ' ', $words) ?? $words;
        $words = preg_replace('/৳|\/\s*[-–=]|=/u', ' ', $words) ?? $words;

        return trim(preg_replace('/\s+/u', ' ', $words) ?? $words);
    }

    /** A date as papers write it → "d/m/Y" (or "d/m" without a year); other words come back as they were. */
    public static function date(?string $words): ?string
    {
        if ($words === null) {
            return null;
        }

        $d = mb_strtolower((string) BanglaInput::digits((string) BanglaInput::text($words)));

        if (preg_match('/(?<!\d)(\d{4})\s*[-.\/]\s*(\d{1,2})\s*[-.\/]\s*(\d{1,2})(?!\d)/', $d, $m)) {
            return (int) $m[3].'/'.(int) $m[2].'/'.$m[1];
        }

        if (preg_match('/(?<!\d)(\d{1,2})\s*[-.\/]\s*(\d{1,2})\s*[-.\/]\s*(\d{4}|\d{2})(?!\d)/', $d, $m)) {
            [$day, $month] = [(int) $m[1], (int) $m[2]];
            // 12/22/2026 can only be the month first.
            if ($month > 12 && $day <= 12) {
                [$day, $month] = [$month, $day];
            }

            return $day.'/'.$month.'/'.$m[3];
        }

        foreach (self::MONTHS as $name => $month) {
            $n = preg_quote((string) BanglaInput::text((string) $name), '/').'[\p{L}\p{M}]*';
            if (preg_match('/(?<!\d)(\d{1,2})[^\d]{0,6}?'.$n.'[\s,.\'’-]*(\d{4}|\d{2})?(?!\d)/u', $d, $m)) {
                return (int) $m[1].'/'.$month.(isset($m[2]) && $m[2] !== '' ? '/'.$m[2] : '');
            }
            if (preg_match('/(?<![\p{L}\p{M}])'.$n.'[\s.]*(\d{1,2})(?:st|nd|rd|th)?[\s,]+(\d{4})(?!\d)/u', $d, $m)) {
                return (int) $m[1].'/'.$month.'/'.$m[2];
            }
        }

        return $words;
    }

    /** Fields the model could not read well: taken, but the person must look. */
    public static function mark(array $built, array $unsure): array
    {
        foreach ($unsure as $path) {
            if (isset($built['fields'][$path]) && in_array($built['fields'][$path]['state'] ?? null, ['ok', 'matched', 'default'], true)) {
                $built['fields'][$path] = ['state' => 'check', 'reason' => 'hard_to_read'] + $built['fields'][$path];
            }
        }

        return $built;
    }

    /** @return list<string> */
    private static function lines(mixed $v): array
    {
        $v = is_string($v) ? (preg_split('/\R/u', $v) ?: []) : (is_array($v) ? array_values($v) : []);
        $out = [];
        $left = (int) AiDraftSettings::get('photo.text_max');

        foreach ($v as $line) {
            $line = is_scalar($line) ? trim((string) BanglaInput::text((string) $line)) : '';
            if ($line === '' || $left <= 0) {
                continue;
            }
            $out[] = mb_substr($line, 0, min(200, $left));
            $left -= mb_strlen(end($out));
        }

        return $out;
    }

    /** @return list<string> field paths of the draft */
    private static function unsure(mixed $v): array
    {
        $out = [];

        foreach (is_array($v) ? $v : [] as $name) {
            if (! is_string($name)) {
                continue;
            }
            if (isset(self::PATHS[$name])) {
                $out[] = self::PATHS[$name];
            } elseif (preg_match('/^(lines\.\d{1,2}\.(item|category|qty|unit|rate|amount)|payments\.\d\.(account|amount))$/', $name)) {
                $out[] = $name;
            }
        }

        return array_values(array_unique($out));
    }

    /** @param  array{words: ?string, value: ?string}|null  $n */
    private static function num(?array $n): ?array
    {
        if ($n === null || $n['words'] === null) {
            return $n;
        }

        $words = self::money($n['words']);

        return $words === '' && $n['value'] === null ? null : ['words' => $words === '' ? null : $words, 'value' => $n['value']];
    }
}
