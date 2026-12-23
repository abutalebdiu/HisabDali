<?php

namespace App\Modules\FarmCases\Support;

use App\Modules\FarmKnowledge\Support\DoseWords;
use App\Support\BanglaInput;

/**
 * M27.04 The words both sides write: mobile numbers and e-mails are cut out,
 * and an expert cannot type a dose: it comes only out of a checked entry
 * that is linked to the answer. Added by hand (batch 25).
 */
final class CaseWords
{
    private const NUMBERS = ['আধা' => '0.5', 'অর্ধেক' => '0.5', 'এক' => '1', 'দেড়' => '1.5', 'দুই' => '2', 'আড়াই' => '2.5', 'তিন' => '3', 'চার' => '4', 'পাঁচ' => '5', 'ছয়' => '6', 'সাত' => '7', 'আট' => '8', 'নয়' => '9', 'দশ' => '10',
        'বারো' => '12', 'পনেরো' => '15', 'বিশ' => '20', 'পঁচিশ' => '25', 'ত্রিশ' => '30', 'চল্লিশ' => '40', 'পঞ্চাশ' => '50', 'একশ' => '100', 'দুইশ' => '200', 'পাঁচশ' => '500', 'half' => '0.5', 'one' => '1', 'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5', 'ten' => '10', 'twenty' => '20', 'fifty' => '50', 'hundred' => '100'];

    /** A mobile number in any writing, and an e-mail, become a short note. */
    public static function withoutContacts(?string $text): string
    {
        $cut = (string) __('farm_cases.cut', [], 'bn');
        $text = (string) preg_replace('/(?<![0-9০-৯])(?:\+?(?:88|৮৮)[\s\-.]*)?[0০][\s\-.]*[1১][\s\-.]*[3-9৩-৯](?:[\s\-.]*[0-9০-৯]){8}(?![0-9০-৯])/u', $cut, trim((string) $text));

        return (string) preg_replace('/[^\s@]+@[^\s@]+\.[^\s@]+/u', $cut, $text);
    }

    /** A dose, or the strength of a medicine, typed in words. */
    public static function hasDose(?string $text): bool
    {
        $text = strtr(mb_strtolower((string) BanglaInput::digits((string) $text)), ["\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}"]);

        foreach (self::NUMBERS as $word => $number) {
            $word = strtr($word, ["\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}"]);
            $text = (string) preg_replace('/(?<![\p{L}\p{M}])'.$word.'(?![\p{L}\p{M}])/u', $number, $text);
        }

        return DoseWords::found($text)
            // So small a measure is a dose, also without "per litre": 2 ml, 10 gm, 1 spoon, 1 cap.
            || preg_match('/\d\s*(?:টি|টা)?\s*(?:ml|mls|cc|gm|gms|g|mg|grams?|মি\.?\s?লি|মিলি|মিলিলিটার|সিসি|গ্রাম|গ্রা|মিগ্রা|চামচ|ছিপি|ট্যাবলেট|বড়ি)(?![\p{L}\p{M}])/u', $text) === 1
            // 80 WP, 2.5 EC, ৭৫ ডব্লিউপি.
            || preg_match('/\d\s*%?\s*(?:wp|wg|wdg|ec|sc|sl|sp|gr|ডব্লিউ\s?পি|ডব্লিউ\s?জি|ইসি|এসসি|এসএল|এসপি)(?![\p{L}\p{M}])/u', $text) === 1;
    }
}
