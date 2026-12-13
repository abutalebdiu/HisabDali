<?php

namespace App\Modules\AiDrafts\Support;

use App\Support\BanglaInput;

/**
 * BR-M36.02-07 Numbers are read by server code, never taken from the model.
 * A small reader of everyday Bangla number words (the R1 stand-in for the
 * gateway's BanglaNumberWords, BR-M36.01-04, which App\Modules\Ai does not
 * expose):
 *
 *   "১২০০" → 1200, "৪ হাজার" → 4000, "দেড় হাজার" → 1500, "সাড়ে ছয় হাজার" → 6500,
 *   "পাঁচশ" → 500, "১ লাখ ২০ হাজার" → 120000, "আড়াই মণ" → 2.5, "পৌনে দুই হাজার" → 1750,
 *   "১,০০,০০০" → 100000, "৫.৫" → 5.5.
 *
 * Values are worked in thousandths (integers), so no float rounding. read()
 * returns a plain decimal string ("6500", "2.5") or null when the words hold
 * no number; all() returns every number found in a text (to check that a
 * value the model gave was really said, FR-M36.02-29).
 */
final class SpokenNumbers
{
    /** Number words 0–99 that farmers say most (the full vector file is the gateway's). */
    private const WORDS = [
        'শূন্য' => 0, 'এক' => 1, 'দুই' => 2, 'দু' => 2, 'তিন' => 3, 'চার' => 4, 'পাঁচ' => 5, 'ছয়' => 6, 'ছয়' => 6, 'ছ' => 6,
        'সাত' => 7, 'আট' => 8, 'নয়' => 9, 'নয়' => 9, 'দশ' => 10, 'এগারো' => 11, 'বারো' => 12, 'তেরো' => 13, 'চৌদ্দ' => 14,
        'পনেরো' => 15, 'ষোলো' => 16, 'ষোল' => 16, 'সতেরো' => 17, 'আঠারো' => 18, 'উনিশ' => 19, 'বিশ' => 20, 'কুড়ি' => 20, 'কুড়ি' => 20,
        'একুশ' => 21, 'বাইশ' => 22, 'তেইশ' => 23, 'চব্বিশ' => 24, 'পঁচিশ' => 25, 'ছাব্বিশ' => 26, 'সাতাশ' => 27, 'আটাশ' => 28,
        'ঊনত্রিশ' => 29, 'ত্রিশ' => 30, 'তিরিশ' => 30, 'পঁয়ত্রিশ' => 35, 'চল্লিশ' => 40, 'পঁয়তাল্লিশ' => 45, 'পঞ্চাশ' => 50,
        'পঞ্চান্ন' => 55, 'ষাট' => 60, 'পঁয়ষট্টি' => 65, 'সত্তর' => 70, 'পঁচাত্তর' => 75, 'আশি' => 80, 'পঁচাশি' => 85, 'নব্বই' => 90,
        'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10,
    ];

    /** Multipliers in thousandths of a unit. */
    private const MULTIPLIERS = [
        'শ' => 100, 'শো' => 100, 'শত' => 100, "'শ" => 100, 'hundred' => 100,
        'হাজার' => 1000, 'thousand' => 1000, 'হাজারে' => 1000,
        'লাখ' => 100000, 'লক্ষ' => 100000, 'lakh' => 100000,
        'কোটি' => 10000000, 'crore' => 10000000,
    ];

    /** Whole-word fractions: দেড় 1.5, আড়াই 2.5 (in thousandths). */
    private const WHOLE_FRACTIONS = ['দেড়' => 1500, 'দেড়' => 1500, 'আড়াই' => 2500, 'আড়াই' => 2500];

    /** Modifiers of the next number: সাড়ে +0.5, সোয়া +0.25, পৌনে −0.25 (in thousandths). */
    private const MODIFIERS = ['সাড়ে' => 500, 'সাড়ে' => 500, 'সোয়া' => 250, 'সোয়া' => 250, 'পৌনে' => -250];

    /** Read the number of a short phrase ("৪ হাজার", "দেড় হাজার টাকা"); null when it holds none. */
    public static function read(?string $words): ?string
    {
        $found = self::all((string) $words);

        return $found[0] ?? null;
    }

    /**
     * Every number in the text, in order, as decimal strings.
     *
     * @return list<string>
     */
    public static function all(string $text): array
    {
        $out = [];

        foreach (self::runs($text) as $run) {
            $value = self::evaluate($run);

            if ($value !== null) {
                $out[] = self::format($value);
            }
        }

        return $out;
    }

    /** True when $value (a decimal string) is one of the numbers said in $text. */
    public static function said(string $value, string $text): bool
    {
        $want = self::thousandths($value);

        if ($want === null) {
            return false;
        }

        foreach (self::all($text) as $n) {
            if (self::thousandths($n) === $want) {
                return true;
            }
        }

        return false;
    }

    /** "6000" or "6,000.50" or "৬০০০" → thousandths; null when not a number. */
    public static function thousandths(mixed $value): ?int
    {
        $clean = (string) BanglaInput::number((string) $value);

        if (! preg_match('/^-?\d+(\.\d+)?$/', $clean)) {
            return null;
        }

        [$whole, $part] = array_pad(explode('.', ltrim($clean, '-')), 2, '');
        $part = substr(str_pad($part, 3, '0'), 0, 3);
        $v = ((int) $whole) * 1000 + (int) $part;

        return str_starts_with($clean, '-') ? -$v : $v;
    }

    /** Thousandths to "6500" / "2.5". */
    public static function format(int $thousandths): string
    {
        $whole = intdiv($thousandths, 1000);
        $part = abs($thousandths % 1000);

        return $part === 0 ? (string) $whole : $whole.'.'.rtrim(str_pad((string) $part, 3, '0', STR_PAD_LEFT), '0');
    }

    // ------------------------------------------------------------------

    /**
     * Split the text into runs of number tokens.
     *
     * @return list<list<string>>
     */
    private static function runs(string $text): array
    {
        $text = (string) BanglaInput::digits(mb_strtolower((string) BanglaInput::text($text)));
        // Thousands commas between digits go ("১,০০,০০০"); a decimal point stays.
        $text = preg_replace('/(?<=\d),(?=\d)/u', '', $text) ?? $text;
        // Digits stuck to words are split ("৪হাজার", "৫টা", "১২০০টাকা").
        $text = preg_replace('/(\d)(?=\p{L})/u', '$1 ', $text) ?? $text;
        $text = preg_replace('/(?<=\p{L})(\d)/u', ' $1', $text) ?? $text;
        $tokens = preg_split('/[\s,।;:!?()\[\]"“”\-–\/]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $runs = [];
        $current = [];

        foreach ($tokens as $raw) {
            foreach (self::pieces($raw) as $token) {
                // Two plain numbers in a row ("৫ ১২০০") are two numbers, not one.
                if ($token !== null && $current !== [] && preg_match('/^\d/', $token) && preg_match('/^\d/', (string) end($current))) {
                    $runs[] = $current;
                    $current = [];
                }

                if ($token === null) {
                    if ($current !== []) {
                        $runs[] = $current;
                        $current = [];
                    }

                    continue;
                }
                $current[] = $token;
            }
        }

        if ($current !== []) {
            $runs[] = $current;
        }

        return $runs;
    }

    /**
     * One raw token as number pieces; null marks a word that ends a run.
     *
     * @return list<?string>
     */
    private static function pieces(string $raw): array
    {
        // Trailing "টা", "টি", "টাকা", "টাকায়" after a number word or digits are not part of the number.
        $raw = preg_replace('/(টাকা[\p{L}\p{M}]*|টা|টি)$/u', '', $raw) ?? $raw;

        if ($raw === '') {
            return [null];
        }

        if (preg_match('/^\d+(\.\d+)?$/', $raw) || self::isWord($raw)) {
            return [$raw];
        }

        // "পাঁচশ", "পাঁচশো", "দুশো", "তিনশত": a number word with the hundred stuck on.
        foreach (['শত', 'শো', 'শ'] as $suffix) {
            if (str_ends_with($raw, $suffix)) {
                $head = mb_substr($raw, 0, mb_strlen($raw) - mb_strlen($suffix));
                if ($head !== '' && (self::lookup('words', $head) !== null || self::lookup('fractions', $head) !== null)) {
                    return [$head, $suffix];
                }
            }
        }

        return [null];
    }

    private static function isWord(string $t): bool
    {
        return self::lookup('words', $t) !== null || self::lookup('multipliers', $t) !== null
            || self::lookup('fractions', $t) !== null || self::lookup('modifiers', $t) !== null;
    }

    /** @var array<string, array<string, int>> the tables with NFC keys (য় and ড় are stored decomposed after NFC) */
    private static array $tables = [];

    private static function lookup(string $table, string $token): ?int
    {
        if (self::$tables === []) {
            foreach (['words' => self::WORDS, 'multipliers' => self::MULTIPLIERS, 'fractions' => self::WHOLE_FRACTIONS, 'modifiers' => self::MODIFIERS] as $name => $rows) {
                foreach ($rows as $key => $value) {
                    self::$tables[$name][(string) BanglaInput::text((string) $key)] = $value;
                }
            }
        }

        return self::$tables[$table][$token] ?? null;
    }

    /** @param list<string> $run */
    private static function evaluate(array $run): ?int
    {
        $total = 0;
        $current = 0;
        $modifier = 0;
        $seenNumber = false;

        foreach ($run as $t) {
            $word = self::lookup('words', $t);

            if ($word !== null || preg_match('/^\d+(\.\d+)?$/', $t)) {
                $n = $word !== null ? $word * 1000 : (int) self::thousandths($t);
                $current += $n + $modifier;
                $modifier = 0;
                $seenNumber = true;
            } elseif (($fraction = self::lookup('fractions', $t)) !== null) {
                $current += $fraction;
                $seenNumber = true;
            } elseif (($mod = self::lookup('modifiers', $t)) !== null) {
                $modifier = $mod;
            } elseif (($m = self::lookup('multipliers', $t)) !== null) {
                $base = $current === 0 ? 1000 : $current; // a multiplier alone means one of it ("হাজার")
                if ($m === 100) {
                    $current = $base * 100;
                } else {
                    $total += $base * $m;
                    $current = 0;
                }
                $seenNumber = true;
            }
        }

        return $seenNumber ? $total + $current : null;
    }
}
