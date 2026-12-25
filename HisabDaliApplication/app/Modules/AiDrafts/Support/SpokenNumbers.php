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
    /** Number words 0 to 99, the usual spelling. Compared through plain(): য় in one sign or two, with or without ঁ, ঊ or উ. */
    private const WORDS = [
        'শূন্য', 'এক', 'দুই', 'তিন', 'চার', 'পাঁচ', 'ছয়', 'সাত', 'আট', 'নয়', 'দশ', 'এগারো', 'বারো', 'তেরো', 'চৌদ্দ', 'পনেরো', 'ষোলো', 'সতেরো', 'আঠারো', 'উনিশ',
        'বিশ', 'একুশ', 'বাইশ', 'তেইশ', 'চব্বিশ', 'পঁচিশ', 'ছাব্বিশ', 'সাতাশ', 'আটাশ', 'ঊনত্রিশ', 'ত্রিশ', 'একত্রিশ', 'বত্রিশ', 'তেত্রিশ', 'চৌত্রিশ', 'পঁয়ত্রিশ', 'ছত্রিশ', 'সাঁইত্রিশ', 'আটত্রিশ', 'ঊনচল্লিশ',
        'চল্লিশ', 'একচল্লিশ', 'বিয়াল্লিশ', 'তেতাল্লিশ', 'চুয়াল্লিশ', 'পঁয়তাল্লিশ', 'ছেচল্লিশ', 'সাতচল্লিশ', 'আটচল্লিশ', 'ঊনপঞ্চাশ', 'পঞ্চাশ', 'একান্ন', 'বায়ান্ন', 'তিপ্পান্ন', 'চুয়ান্ন', 'পঞ্চান্ন', 'ছাপ্পান্ন', 'সাতান্ন', 'আটান্ন', 'ঊনষাট',
        'ষাট', 'একষট্টি', 'বাষট্টি', 'তেষট্টি', 'চৌষট্টি', 'পঁয়ষট্টি', 'ছেষট্টি', 'সাতষট্টি', 'আটষট্টি', 'ঊনসত্তর', 'সত্তর', 'একাত্তর', 'বাহাত্তর', 'তিয়াত্তর', 'চুয়াত্তর', 'পঁচাত্তর', 'ছিয়াত্তর', 'সাতাত্তর', 'আটাত্তর', 'ঊনআশি',
        'আশি', 'একাশি', 'বিরাশি', 'তিরাশি', 'চুরাশি', 'পঁচাশি', 'ছিয়াশি', 'সাতাশি', 'আটাশি', 'ঊননব্বই', 'নব্বই', 'একানব্বই', 'বিরানব্বই', 'তিরানব্বই', 'চুরানব্বই', 'পঁচানব্বই', 'ছিয়ানব্বই', 'সাতানব্বই', 'আটানব্বই', 'নিরানব্বই',
    ];

    /** Other ways people write them, and English. "বার" is not here: it is "times" ("৩ বার"). */
    private const ALSO = [
        'দু' => 2, 'ছ' => 6, 'এগার' => 11, 'তের' => 13, 'চোদ্দ' => 14, 'পনের' => 15, 'ষোল' => 16, 'সতের' => 17, 'আঠার' => 18, 'ঊনিশ' => 19, 'কুড়ি' => 20,
        'তিরিশ' => 30, 'একতিরিশ' => 31, 'সাতত্রিশ' => 37, 'বেয়াল্লিশ' => 42, 'তিতাল্লিশ' => 43, 'চৌচল্লিশ' => 44, 'ছয়চল্লিশ' => 46, 'বাহান্ন' => 52, 'তেপ্পান্ন' => 53, 'চৌয়ান্ন' => 54,
        'ছয়ষট্টি' => 66, 'তেয়াত্তর' => 73, 'চৌয়াত্তর' => 74, 'ছেয়াত্তর' => 76, 'ঊনাশি' => 79, 'ঊননব্বুই' => 89, 'নব্বুই' => 90, 'নিরানব্বুই' => 99,
        'zero' => 0, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10,
        'eleven' => 11, 'twelve' => 12, 'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15, 'sixteen' => 16, 'seventeen' => 17, 'eighteen' => 18, 'nineteen' => 19,
        'twenty' => 20, 'thirty' => 30, 'forty' => 40, 'fifty' => 50, 'sixty' => 60, 'seventy' => 70, 'eighty' => 80, 'ninety' => 90,
    ];

    /** Multipliers in thousandths of a unit. */
    private const MULTIPLIERS = [
        'শ' => 100, 'শো' => 100, 'শত' => 100, "'শ" => 100, 'hundred' => 100,
        'হাজার' => 1000, 'thousand' => 1000, 'হাজারে' => 1000,
        'লাখ' => 100000, 'লক্ষ' => 100000, 'lakh' => 100000,
        'কোটি' => 10000000, 'crore' => 10000000,
    ];

    /** Whole-word fractions: আধা 0.5, দেড় 1.5, আড়াই 2.5 (in thousandths). */
    private const WHOLE_FRACTIONS = ['আধা' => 500, 'দেড়' => 1500, 'আড়াই' => 2500];

    /** Modifiers of the next number: সাড়ে +0.5, সোয়া +0.25, পৌনে −0.25 (in thousandths). */
    private const MODIFIERS = ['সাড়ে' => 500, 'সোয়া' => 250, 'পৌনে' => -250];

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

        // Batch 34: longer than any sum (a whole line of digits) is no number either.
        return ! is_int($v) ? null : (str_starts_with($clean, '-') ? -$v : $v);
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
        $text = self::plain((string) BanglaInput::digits((string) BanglaInput::text($text)));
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
        // Whole words first: "পঁয়ষট্টি" and "কোটি" end in "টি" themselves (batch 27).
        if (self::isWord($raw)) {
            return [$raw];
        }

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

    /**
     * One spelling for comparing, whatever the keyboard wrote and with or
     * without PHP's intl: য়, ড় and ঢ় as two signs, ো and ৌ as one, no joiners,
     * no ঁ, উ for ঊ, small letters.
     */
    private static function plain(string $text): string
    {
        return strtr(mb_strtolower($text), [
            "\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}",
            "\u{09C7}\u{09BE}" => "\u{09CB}", "\u{09C7}\u{09D7}" => "\u{09CC}", "\u{200C}" => '', "\u{200D}" => '', "\u{0981}" => '', "\u{098A}" => "\u{0989}",
        ]);
    }

    /** @var array<string, array<string, int>> the tables, their keys through plain() */
    private static array $tables = [];

    private static function lookup(string $table, string $token): ?int
    {
        if (self::$tables === []) {
            foreach (['words' => array_flip(self::WORDS) + self::ALSO, 'multipliers' => self::MULTIPLIERS, 'fractions' => self::WHOLE_FRACTIONS, 'modifiers' => self::MODIFIERS] as $name => $rows) {
                foreach ($rows as $key => $value) {
                    self::$tables[$name][self::plain((string) $key)] = $value;
                }
            }
        }

        return self::$tables[$table][self::plain($token)] ?? null;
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
                $n = $word !== null ? $word * 1000 : self::thousandths($t);

                if ($n === null) {
                    return null;
                }

                $current += $n + $modifier;
                $modifier = 0;
                $seenNumber = true;
            } elseif (($fraction = self::lookup('fractions', $t)) !== null) {
                $current += $fraction;
                $seenNumber = true;
            } elseif (($mod = self::lookup('modifiers', $t)) !== null) {
                $modifier = $mod;
            } elseif (($m = self::lookup('multipliers', $t)) !== null) {
                $base = $current === 0 ? 1000 + $modifier : $current; // a multiplier alone means one of it ("হাজার"), "সোয়া লাখ" is 1.25 of it
                $modifier = 0;
                if ($m === 100) {
                    $current = $base * 100;
                } else {
                    $total += $base * $m;
                    $current = 0;
                }
                $seenNumber = true;
            }
        }

        return $seenNumber && is_int($total + $current) ? $total + $current : null;
    }
}
