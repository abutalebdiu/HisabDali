<?php

namespace App\Modules\CropPhotos\Support;

/**
 * M27.01 What the AI says it sees in the picture, made harmless: plain
 * Bangla words only. A sentence with a digit, a Latin letter (names of
 * medicines, links, e-mails), a medicine, a measure or advice what to do is
 * left out whole; what stays is cut short. Added by hand (batch 25).
 */
final class GuessWords
{
    private const MOST = 160;

    /** Parts of words; found anywhere in the sentence. */
    private const NEVER = [
        // Medicine and how it is given.
        'ওষুধ', 'ঔষধ', 'ওসুধ', 'নাশক', 'স্প্রে', 'বিষ', 'মাত্রা', 'ডোজ', 'দ্রবণ', 'প্রয়োগ', 'ছিটান', 'ছিটাতে', 'ছিটিয়ে দ', 'ব্যবহার', 'মেশা', 'মিশি', 'লাগান', 'লাগাতে', 'সার দ', 'কিনুন', 'কিনে', 'করুন', 'করবেন', 'করতে হবে', 'দেবেন', 'দিতে হবে', 'দিলে',
        // How names of what is in them end.
        'জোল', 'জেব', 'ফস', 'থ্রিন', 'প্রিড', 'মাইসিন', 'স্ট্রবিন', 'মেক্টিন', 'কার্ব', 'সালফার', 'সালফেট', 'কপার', 'তুঁতে', 'থায়ো', 'ক্লোর', 'অক্সি', 'ফুরান', 'বোর্দো',
        // Measures.
        'মিলি', 'গ্রাম', 'কেজি', 'লিটার', 'চামচ', 'ছিপি', 'সিসি', 'শতাংশ', 'শতক', 'বিঘা', 'একর', 'হেক্টর', 'প্রতি ',
        // Numbers, links and sounding sure.
        'ফোন', 'মোবাইল', 'নম্বর', ' কল ', 'ডট কম', 'নিশ্চিত', 'অবশ্যই', 'গ্যারান্টি',
    ];

    public static function clean(mixed $words): string
    {
        if (! is_string($words)) {
            return '';
        }

        $text = html_entity_decode(strip_tags($words), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = self::same((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', mb_substr($text, 0, 1000)));
        $kept = [];

        foreach (preg_split('/[।.!?;|\n]+/u', $text) ?: [] as $sentence) {
            $sentence = trim((string) preg_replace('/\s+/u', ' ', $sentence));

            if ($sentence !== '' && self::harmless($sentence)) {
                $kept[] = $sentence;
            }
        }

        $out = '';
        foreach ($kept as $sentence) {
            $next = $out === '' ? $sentence : $out.'। '.$sentence;

            if (mb_strlen($next) > self::MOST) {
                break;
            }

            $out = $next;
        }

        return $out;
    }

    private static function harmless(string $sentence): bool
    {
        // Only Bangla letters and a few signs: no digits of any script, no Latin letters, no slashes, no @.
        if (preg_match('/^[\x{0980}-\x{09E3}\x{09BC}\s,\-–():\'"]+$/u', $sentence) !== 1) {
            return false;
        }

        // "... দিন" at the end tells to do something; "কয়েক দিন ধরে" does not.
        if (preg_match('/(দিন|দাও|দিও)$/u', $sentence) === 1) {
            return false;
        }

        $padded = ' '.$sentence.' ';

        foreach (self::NEVER as $word) {
            if (mb_strpos($padded, self::same($word)) !== false) {
                return false;
            }
        }

        return true;
    }

    /** One way of writing the letters with a dot below. */
    private static function same(string $text): string
    {
        return strtr($text, ["\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}"]);
    }
}
