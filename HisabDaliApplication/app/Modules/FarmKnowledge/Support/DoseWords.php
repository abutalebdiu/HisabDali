<?php

namespace App\Modules\FarmKnowledge\Support;

use App\Support\BanglaInput;

/**
 * M27.03, M27.04 Finds a dose typed among other words ("২ মিলি প্রতি লিটার পানিতে", "10 gm per litre", "প্রতি শতকে ৫ গ্রাম").
 * A dose belongs in the treatment table of a checked entry, never in free words. Added by hand (batch 25).
 */
final class DoseWords
{
    private const NUMBER = '(?:\d+(?:[.,]\d+)?|এক|দুই|তিন|চার|পাঁচ|দশ|আধা|দেড়|আড়াই|one|two|three|four|five|ten|half)(?:\s*(?:-|–|to|থেকে|বা)\s*\d+(?:[.,]\d+)?)?';

    private const UNIT = '(?:ml|mls|milli\w*|cc|gm|gms|gram\w*|g|mg|kg|kilo\w*|litres?|liters?|ltr|l|tablets?|bolus|মি\.?\s?লি\.?|মিলি(?:লিটার)?|সিসি|গ্রাম|গ্রা\.?|মিগ্রা|মিলিগ্রাম|কেজি|কিলো|লিটার|চামচ|ট্যাবলেট|বড়ি|বোলাস|ফোঁটা)';

    private const PER = '(?:per|/|প্রতি|পার|in\s+(?:every|each|a|1|one)|every|each|পানিতে|পানির\s+সাথে|water|শতকে|শতাংশে|বিঘায়|একরে|হেক্টরে|লিটারে|ওজনে)';

    public static function found(?string $text): bool
    {
        // One way of writing the letters with a dot below.
        $text = strtr(mb_strtolower((string) BanglaInput::digits((string) $text)), ["\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}"]);
        $unit = strtr(self::UNIT, ["\u{09DC}" => "\u{09A1}\u{09BC}"]);
        $per = strtr(self::PER, ["\u{09DF}" => "\u{09AF}\u{09BC}"]);
        $amount = '(?<![\p{L}\p{M}])'.strtr(self::NUMBER, ["\u{09DC}" => "\u{09A1}\u{09BC}"]).'\s*'.$unit.'(?![\p{L}\p{M}])';

        return preg_match('~'.$amount.'[^।.!?\n]{0,40}'.$per.'~u', $text) === 1
            || preg_match('~'.$per.'[^।.!?\n]{0,40}'.$amount.'~u', $text) === 1;
    }
}
