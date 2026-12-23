<?php

namespace App\Modules\StaffLeaving\Support;

/**
 * M79.11 A sum of money in words for papers that are signed: "পঁচিশ হাজার
 * তিনশত টাকা পঞ্চাশ পয়সা মাত্র", "Twenty-five thousand three hundred taka and
 * fifty paisa only". Lakh and crore in both languages. Pure. Added by hand (batch 26).
 */
final class MoneyWords
{
    private const BN = [
        'শূন্য', 'এক', 'দুই', 'তিন', 'চার', 'পাঁচ', 'ছয়', 'সাত', 'আট', 'নয়', 'দশ', 'এগারো', 'বারো', 'তেরো', 'চৌদ্দ', 'পনেরো', 'ষোলো', 'সতেরো', 'আঠারো', 'উনিশ',
        'বিশ', 'একুশ', 'বাইশ', 'তেইশ', 'চব্বিশ', 'পঁচিশ', 'ছাব্বিশ', 'সাতাশ', 'আটাশ', 'ঊনত্রিশ', 'ত্রিশ', 'একত্রিশ', 'বত্রিশ', 'তেত্রিশ', 'চৌত্রিশ', 'পঁয়ত্রিশ', 'ছত্রিশ', 'সাঁইত্রিশ', 'আটত্রিশ', 'ঊনচল্লিশ',
        'চল্লিশ', 'একচল্লিশ', 'বিয়াল্লিশ', 'তেতাল্লিশ', 'চুয়াল্লিশ', 'পঁয়তাল্লিশ', 'ছেচল্লিশ', 'সাতচল্লিশ', 'আটচল্লিশ', 'ঊনপঞ্চাশ', 'পঞ্চাশ', 'একান্ন', 'বায়ান্ন', 'তিপ্পান্ন', 'চুয়ান্ন', 'পঞ্চান্ন', 'ছাপ্পান্ন', 'সাতান্ন', 'আটান্ন', 'ঊনষাট',
        'ষাট', 'একষট্টি', 'বাষট্টি', 'তেষট্টি', 'চৌষট্টি', 'পঁয়ষট্টি', 'ছেষট্টি', 'সাতষট্টি', 'আটষট্টি', 'ঊনসত্তর', 'সত্তর', 'একাত্তর', 'বাহাত্তর', 'তিয়াত্তর', 'চুয়াত্তর', 'পঁচাত্তর', 'ছিয়াত্তর', 'সাতাত্তর', 'আটাত্তর', 'ঊনআশি',
        'আশি', 'একাশি', 'বিরাশি', 'তিরাশি', 'চুরাশি', 'পঁচাশি', 'ছিয়াশি', 'সাতাশি', 'আটাশি', 'ঊননব্বই', 'নব্বই', 'একানব্বই', 'বিরানব্বই', 'তিরানব্বই', 'চুরানব্বই', 'পঁচানব্বই', 'ছিয়ানব্বই', 'সাতানব্বই', 'আটানব্বই', 'নিরানব্বই',
    ];

    private const EN = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const TENS = [2 => 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    public static function of(int $paisa, string $lang): string
    {
        $paisa = abs($paisa);
        [$taka, $rest] = [intdiv($paisa, 100), $paisa % 100];

        if ($lang === 'en') {
            return ucfirst(self::number($taka, 'en')).' taka'.($rest > 0 ? ' and '.self::number($rest, 'en').' paisa' : '').' only';
        }

        return self::number($taka, 'bn').' টাকা'.($rest > 0 ? ' '.self::number($rest, 'bn').' পয়সা' : '').' মাত্র';
    }

    public static function number(int $n, string $lang): string
    {
        $words = [];

        foreach ([10000000 => ['কোটি', 'crore'], 100000 => ['লাখ', 'lakh'], 1000 => ['হাজার', 'thousand'], 100 => ['শত', 'hundred']] as $size => [$bn, $en]) {
            $many = intdiv($n, $size);
            $n %= $size;

            if ($many > 0) {
                // Over 99 crore: "one hundred twenty crore".
                $word = $many > 99 ? self::number($many, $lang) : self::small($many, $lang);
                $words[] = $lang === 'en' ? $word.' '.$en : ($size === 100 ? $word.$bn : $word.' '.$bn);
            }
        }

        $n > 0 || $words === [] ? $words[] = self::small($n, $lang) : null;

        return implode(' ', $words);
    }

    private static function small(int $n, string $lang): string
    {
        return match (true) {
            $lang !== 'en' => self::BN[$n],
            $n < 20 => self::EN[$n],
            default => self::TENS[intdiv($n, 10)].($n % 10 > 0 ? '-'.self::EN[$n % 10] : ''),
        };
    }
}
