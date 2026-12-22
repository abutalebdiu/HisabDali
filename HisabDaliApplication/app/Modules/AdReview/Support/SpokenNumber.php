<?php

namespace App\Modules\AdReview\Support;

use App\Support\BanglaInput;
use Normalizer;

/**
 * M80.07 A phone number or an address of a website somebody hides in words:
 * "জিরো ওয়ান সেভেন ওয়ান …", "zero one seven …", "০১৭ বারো নয়, ৩৪৫…",
 * "amar dokan dot com". A plain number or link is refused before an ad is
 * sent (AdText::hasContact); what this finds is only marked for the admin.
 * Added by hand (batch 20).
 */
final class SpokenNumber
{
    private const DIGITS = [
        '0' => ['শূন্য', 'শুন্য', 'জিরো', 'zero', 'shunno', 'oh'], '1' => ['এক', 'ওয়ান', 'one', 'ek'], '2' => ['দুই', 'টু', 'two', 'dui'], '3' => ['তিন', 'থ্রি', 'থ্রী', 'three', 'tin'],
        '4' => ['চার', 'ফোর', 'four', 'char'], '5' => ['পাঁচ', 'ফাইভ', 'five', 'pach', 'panch'], '6' => ['ছয়', 'সিক্স', 'six', 'choy', 'choi'], '7' => ['সাত', 'সেভেন', 'seven', 'sat', 'shat'],
        '8' => ['আট', 'এইট', 'eight', 'at', 'aat'], '9' => ['নয়', 'নাইন', 'nine', 'noy', 'noi'],
    ];

    public static function in(string $text): bool
    {
        $text = mb_strtolower((string) BanglaInput::digits(str_replace(["\u{200C}", "\u{200D}", "\u{200B}"], '', (string) (Normalizer::normalize($text) ?: $text))));

        // "dot com", "(ডট) কম", "at gmail".
        if (preg_match('/(?<![\p{L}\p{M}])(?:dot|ডট)[\s().\-]*(?:com|net|org|bd|xyz|shop|কম|নেট|বিডি)(?![\p{L}\p{M}])/u', $text) === 1 || preg_match('/(?<![\p{L}\p{M}])(?:gmail|জিমেইল|জিমেল)(?![\p{L}\p{M}])/u', $text) === 1) {
            return true;
        }

        // Every word that is a digit becomes one; then a mobile number may stand there.
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $run = '';
        $spoken = 0;

        foreach ([...$words, 'end'] as $word) {
            $digit = self::digit($word);

            if ($digit !== null || preg_match('/^\d{1,9}$/', $word) === 1) {
                $run .= $digit ?? $word;
                $spoken += $digit === null ? 0 : 1;

                continue;
            }

            // Two of them at least in words, else a list of sizes and prices would be a number.
            if ($spoken >= 2 && (preg_match('/(?:88)?01[3-9]\d{8}/', $run) === 1 || ($spoken >= 7 && strlen($run) >= 8))) {
                return true;
            }

            [$run, $spoken] = ['', 0];
        }

        return false;
    }

    private static function digit(string $word): ?string
    {
        static $map = null;

        if ($map === null) {
            $map = [];

            foreach (self::DIGITS as $digit => $names) {
                foreach ($names as $name) {
                    $map[(string) Normalizer::normalize($name)] = (string) $digit;
                }
            }
        }

        return $map[$word] ?? null;
    }
}
