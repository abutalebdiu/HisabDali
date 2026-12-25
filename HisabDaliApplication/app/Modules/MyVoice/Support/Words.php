<?php

namespace App\Modules\MyVoice\Support;

use App\Modules\AiDrafts\Support\SpokenNumbers;
use App\Support\BanglaInput;

/**
 * M56.05 A sentence cut into words for Reader. A word is kept as it was said
 * ("w") and in one spelling for comparing ("k"); numbers are cut from what is
 * stuck to them ("৫টায়" = ৫ + টায়, "পাঁচটায়" = পাঁচ + টায়). Added by hand
 * (batch 34).
 */
final class Words
{
    /** Stuck to a number: how many, or o'clock. */
    private const STUCK = 'টায়|টার|টা|টি|টোয়|টো|টেয়|টে|টাকার|টাকায়|টাকা';

    /** What a noun may end in ("বাজারে", "রিকশায়", "ডাক্তারের", "মাকেও"). */
    private const ENDINGS = '(?:ে|য়ে|য়|র|ের|এর|তে|কে|রে|টা|টার|টি|এ|দের)?(?:ও|ই)?';

    /** @return list<array{w: string, k: string, t: string, glue: bool}> t: num, clock, slash, word, sep */
    public static function cut(string $text): array
    {
        $text = self::same((string) BanglaInput::text(str_replace(["\r\n", "\n"], ' । ', $text)));
        $text = (string) BanglaInput::digits($text);
        preg_match_all('~\d{1,2}/\d{1,2}(?:/\d{2,4})?|\d{1,2}:\d{2}|\d[\d,]*\d(?:\.\d+)?|\d+(?:\.\d+)?|/-|৳|[\p{L}\p{M}\']+(?:-[\p{L}\p{M}]+)*|[,।;.!?]~u', $text, $found, PREG_OFFSET_CAPTURE);
        $out = [];
        $end = -1;

        foreach ($found[0] as [$w, $at]) {
            $glue = $at === $end;
            $end = $at + strlen($w);
            $t = match (true) {
                preg_match('~^\d+/\d~', $w) === 1 => 'slash', preg_match('~^\d+:~', $w) === 1 => 'clock', preg_match('~^\d~', $w) === 1 => 'num',
                preg_match('~^[,।;.!?]$~u', $w) === 1 => 'sep', default => 'word',
            };

            if ($t === 'word' && preg_match('/^(.+?)('.self::same(self::STUCK).')$/u', $w, $m) === 1 && self::isNumber($head = $m[1] === 'ন' ? 'নয়' : $m[1])) {
                $out[] = ['w' => self::same($head), 'k' => self::key($head), 't' => 'word', 'glue' => $glue];
                $out[] = ['w' => $m[2], 'k' => self::key($m[2]), 't' => 'word', 'glue' => true];

                continue;
            }

            $out[] = ['w' => $w, 'k' => self::key($w), 't' => $t, 'glue' => $glue];
        }

        return $out;
    }

    /** One spelling for comparing. */
    public static function key(string $w): string
    {
        return strtr(mb_strtolower(self::same($w)), ["\u{0981}" => '', "\u{098A}" => "\u{0989}", 'ন্ট' => 'ণ্ট', 'কেল' => 'কাল']);
    }

    /** Does the word say this noun, with an ending or without? */
    public static function says(string $key, string $noun): bool
    {
        static $made = [];
        $made[$noun] ??= '/^'.preg_quote(self::key($noun), '/').self::same(self::ENDINGS).'$/u';

        return $key === self::key($noun) || preg_match($made[$noun], $key) === 1;
    }

    /** A word (or digits) that is a number by itself: "পাঁচ", "হাজার", "দুশো", "দেড়"; not "সাড়ে", which needs one after it. */
    public static function isNumber(string $w): bool
    {
        return preg_match('/^(?:\d[\d,]*(?:\.\d+)?)$/', $w) === 1 || (preg_match('/^[\p{L}\p{M}]+$/u', $w) === 1 && SpokenNumbers::read($w) !== null);
    }

    /** "সাড়ে", "সোয়া", "পৌনে". */
    public static function isPart(string $key): bool
    {
        return in_array($key, array_map(self::key(...), ['সাড়ে', 'সোয়া', 'পৌনে']), true);
    }

    /** One way of writing য়, ড়, ো and the like, whatever the keyboard made. */
    public static function same(string $s): string
    {
        return strtr($s, ["\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}", "\u{09C7}\u{09BE}" => "\u{09CB}", "\u{09C7}\u{09D7}" => "\u{09CC}", "\u{200C}" => '', "\u{200D}" => '']);
    }
}
