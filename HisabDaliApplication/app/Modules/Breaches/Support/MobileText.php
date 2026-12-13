<?php

namespace App\Modules\Breaches\Support;

/**
 * M26.08 "No full mobile numbers" in free text (§2 summary, notice parts;
 * the Masker of M26.01 does not have a text check yet). Added by hand.
 * Bangla digits are turned into English digits first (BanglaInput::digits).
 */
final class MobileText
{
    /** A Bangladesh mobile number, with or without +88 / 88, spaces or dashes allowed. */
    public const PATTERN = '/(?<!\d)(?:\+?88[\s-]?)?01[3-9](?:[\s-]?\d){8}(?!\d)/';

    public static function has(?string $text): bool
    {
        return preg_match(self::PATTERN, (string) \App\Support\BanglaInput::digits((string) $text)) === 1;
    }
}
