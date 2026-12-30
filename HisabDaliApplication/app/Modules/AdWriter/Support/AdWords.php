<?php

namespace App\Modules\AdWriter\Support;

use App\Modules\AdChats\Support\AdWarnings;
use App\Modules\Classifieds\Support\AdText;
use App\Modules\Sellers\Support\WordMatch;
use App\Support\BanglaInput;

/**
 * M80.17 Goes over what the AI wrote, sentence by sentence, and leaves out
 * what it cannot know from a picture or may not say: phone numbers, links,
 * money, a warranty, papers, how long it was used, why it is sold, that
 * nothing is broken; in an answer also promises, another price, a place to
 * meet and money before the thing was seen. What the person said themselves
 * may be said again. Whole sentences go, so nothing half is left. Plain PHP
 * but for the lists of words of the ads. Added by hand (batch 48).
 */
final class AdWords
{
    /** Money: never in the words of an ad, the price has its own field. */
    private const MONEY = ['টাকা', 'টাকায়', 'দাম', 'দামে', 'মূল্য', 'সস্তা', 'সস্তায়', 'ছাড়', 'ডিসকাউন্ট', 'হাজার', 'লাখ', 'বিকাশ', 'নগদ', 'রকেট', 'অগ্রিম', 'কিস্তি', 'taka', 'tk', 'bdt', 'price', 'cheap', 'discount', 'bkash', 'nagad', 'rocket', 'advance', 'instalment', 'emi'];

    /** What no picture shows. */
    private const UNSEEN = [
        'ওয়ারেন্টি', 'গ্যারান্টি', 'গ্যারান্টেড', 'warranty', 'guarantee', 'guaranteed',
        'কাগজ', 'কাগজপত্র', 'রসিদ', 'মেমো', 'দলিল', 'লাইসেন্স', 'নিবন্ধন', 'রেজিস্ট্রেশন', 'papers', 'paper', 'receipt', 'invoice', 'registration', 'licence', 'license',
        'বছর', 'মাস', 'বয়স', 'পুরোনো', 'পুরনো', 'কেনা', 'কিনেছি', 'কিনেছিলাম', 'ব্যবহার করেছি', 'ব্যবহৃত হয়েছে', 'year', 'month', 'old', 'bought', 'purchased',
        'কারণে', 'বিক্রি করছি', 'বিক্রি করব', 'বিদেশ', 'বাসা বদল', 'জরুরি', 'because', 'reason', 'moving', 'urgent',
        'সমস্যা', 'নষ্ট', 'ত্রুটি', 'ভাঙা', 'মেরামত', 'নিখুঁত', 'ঠিকঠাক', 'সচল', 'কাজ করে', 'চলে', 'ভালো চলছে', 'problem', 'problems', 'broken', 'fault', 'faults', 'repair', 'repaired', 'perfect', 'flawless', 'working', 'works',
        'আসল', 'অরিজিনাল', 'original', 'genuine', 'authentic', 'নিশ্চিত', 'একদম নতুন', 'brand new',
    ];

    /** In an answer: what would bind the poster or lead somebody somewhere. */
    private const BINDS = [
        'কমিয়ে', 'কমাব', 'কমানো', 'কমে', 'কম রাখব', 'ছাড়', 'কথা দিলাম', 'কথা দিচ্ছি', 'অবশ্যই দেব', 'রেখে দেব', 'রেখে দিচ্ছি', 'নিশ্চিত', 'গ্যারান্টি', 'গ্যারান্টেড', 'ফেরত', 'ফ্রি', 'পৌঁছে দেব', 'পাঠিয়ে দেব', 'ডেলিভারি', 'কুরিয়ার',
        'discount', 'reduce', 'lower', 'less', 'promise', 'guarantee', 'refund', 'return', 'free', 'deliver', 'delivery', 'courier', 'reserve', 'hold it',
        'বাসায়', 'বাসা', 'বাড়িতে', 'ঠিকানা', 'রাস্তা', 'রোড', 'মোড়', 'স্টেশন', 'বাসস্ট্যান্ড', 'দেখা করি', 'দেখা করব', 'দেখা করুন', 'সামনে আসুন', 'address', 'road', 'street', 'station', 'house', 'meet', 'my place',
    ];

    /** A sum or a share written in words: in an answer only what the ad says itself. */
    private const SUMS = [
        'হাজার', 'লাখ', 'লক্ষ', 'কোটি', 'শো', 'শত', 'একশ', 'একশো', 'দুইশ', 'দুইশো', 'দুশ', 'দুশো', 'তিনশ', 'তিনশো', 'চারশ', 'চারশো', 'পাঁচশ', 'পাঁচশো', 'ছয়শ', 'ছয়শো', 'সাতশ', 'সাতশো', 'আটশ', 'আটশো', 'নয়শ', 'নয়শো', 'অর্ধেক', 'হাফ',
        'thousand', 'lakh', 'crore', 'hundred', 'half',
    ];

    /** The words of an ad. @param string $said what the person wrote themselves */
    public static function ofAd(string $text, string $said, int $most): string
    {
        return self::keep($text, $most, fn (string $s) => ! AdText::hasContact($s, strict: true)
            && ! self::has($s, self::MONEY, '') && ! self::has($s, self::UNSEEN, $said));
    }

    /** An answer in a talk. @param string $public the public facts of the ad: only its own numbers may stand in it */
    public static function ofReply(string $text, string $public, int $most): string
    {
        $known = self::numbers($public);

        return self::keep($text, $most, fn (string $s) => ! AdText::hasContact($s, strict: true) && AdWarnings::of($s) === []
            && ! self::has($s, self::BINDS, $public) && ! self::has($s, self::UNSEEN, $public) && ! self::has($s, self::SUMS, $public) && ! self::otherSum($s, $public)
            && array_diff(self::numbers($s), $known) === []);
    }

    /** Is most of what the AI wrote still in the text? */
    public static function isStill(string $written, string $now): bool
    {
        $words = fn (string $t) => array_unique(preg_split('/[^\p{L}\p{M}\p{N}]+/u', WordMatch::clean($t), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $of = $words($written);

        return $of !== [] && count(array_intersect($of, $words($now))) * 2 >= count($of);
    }

    // -------------------------------------------------------------- inside

    private static function keep(string $text, int $most, callable $fine): string
    {
        $out = '';

        // The end of a sentence stays with it; a dot between two digits ends none.
        foreach (preg_split('/(?<=[।!?\n])|(?<=\.)(?=\s)/u', trim((string) preg_replace('/[ \t]+/u', ' ', strip_tags($text)))) ?: [] as $sentence) {
            // "[MOBILE_2]": a number of the AI's own that the gateway hid.
            if (trim($sentence) !== '' && (preg_match('/\[[A-Z]+_\d+\]/', $sentence) === 1 || ! $fine($sentence))) {
                continue;
            }

            if (mb_strlen($out.$sentence) > $most) {
                break;
            }

            $out .= $sentence;
        }

        return trim((string) preg_replace("/\n{3,}/u", "\n\n", $out));
    }

    /** @param list<string> $words */
    private static function has(string $sentence, array $words, string $said): bool
    {
        foreach ($words as $word) {
            if (WordMatch::find($sentence, [$word]) !== null && ($said === '' || WordMatch::find($said, [$word]) === null)) {
                return true;
            }
        }

        return false;
    }

    /** Money that is not the price on the ad: "252 টাকা" when 252 is its litres, or a sum in words. */
    private static function otherSum(string $sentence, string $public): bool
    {
        $plain = str_replace(',', '', WordMatch::clean($sentence));
        $price = preg_match('/^দাম: .*$/um', $public, $line) === 1 ? self::numbers($line[0]) : [];
        preg_match_all('/(?:৳|(?<!\p{L})(?:tk\.?|taka|bdt))\s*(\d+(?:\.\d+)?)|(\d+(?:\.\d+)?)\s*(?:৳|টাকা|taka|tk|bdt)|(?:দাম|price)[^\d।.!?]{0,20}(\d+(?:\.\d+)?)/u', $plain, $m);
        $sums = array_filter([...$m[1], ...$m[2], ...$m[3]], fn (string $n) => $n !== '');

        return array_diff($sums, $price) !== [] || ($sums === [] && preg_match('/৳|টাকা|(?<!\p{L})(?:taka|tk|bdt)(?!\p{L})/u', $plain) === 1);
    }

    /** @return list<string> */
    private static function numbers(string $text): array
    {
        preg_match_all('/\d+(?:\.\d+)?/', str_replace(',', '', (string) BanglaInput::digits($text)), $m);

        return array_values(array_unique($m[0]));
    }
}
