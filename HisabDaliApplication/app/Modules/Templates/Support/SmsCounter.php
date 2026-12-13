<?php

namespace App\Modules\Templates\Support;

/**
 * Counts how many SMS parts a text needs (BR-M22.01-01, -02).
 *
 * GSM-7 when every character is in the GSM 03.38 basic or extension table
 * (an extension character counts as 2): 160 characters in one SMS, 153 per
 * part when split. Anything else, and any Bangla letter, makes the whole
 * text Unicode (UCS-2): 70 in one SMS, 67 per part.
 *
 * The same rules run in the browser on the template form (the script in
 * views/templates/_counter.blade.php), using the two tables below.
 *
 *     SmsCounter::count('হিসাবডালি কোড: 482915')
 *     // ['encoding' => 'ucs2', 'chars' => 21, 'segments' => 1, 'per_part' => 70]
 */
class SmsCounter
{
    /** GSM 03.38 basic table. */
    public const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    /** GSM 03.38 extension table: each counts as 2 characters. */
    public const GSM_EXTENDED = "^{}\\[~]|€\f";

    /** Characters in one SMS, and per part when the text is split. */
    public const LIMITS = [
        'gsm7' => ['single' => 160, 'part' => 153],
        'ucs2' => ['single' => 70, 'part' => 67],
    ];

    /** @return array{encoding: string, chars: int, segments: int, per_part: int} */
    public static function count(string $text): array
    {
        $characters = mb_str_split($text);
        $gsm = true;
        $gsmLength = 0;

        foreach ($characters as $character) {
            if (str_contains(self::GSM_BASIC, $character)) {
                $gsmLength++;
            } elseif (str_contains(self::GSM_EXTENDED, $character)) {
                $gsmLength += 2;
            } else {
                $gsm = false;
                break;
            }
        }

        $encoding = $gsm ? 'gsm7' : 'ucs2';
        // UCS-2 counts UTF-16 units: a letter outside the basic plane (an emoji) takes 2.
        $chars = $gsm ? $gsmLength : intdiv(strlen((string) mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);
        $limit = self::LIMITS[$encoding];

        $segments = match (true) {
            $chars === 0 => 0,
            $chars <= $limit['single'] => 1,
            default => (int) ceil($chars / $limit['part']),
        };

        return [
            'encoding' => $encoding,
            'chars' => $chars,
            'segments' => $segments,
            'per_part' => $segments > 1 ? $limit['part'] : $limit['single'],
        ];
    }

    /** Characters the text may use within $segments parts. */
    public static function capacity(string $encoding, int $segments): int
    {
        $limit = self::LIMITS[$encoding] ?? self::LIMITS['ucs2'];

        return $segments <= 1 ? $limit['single'] : $limit['part'] * $segments;
    }
}
