<?php

namespace App\Modules\Classifieds\Support;

use App\Modules\Sellers\Models\ModerationRule;
use App\Modules\Sellers\Support\WordMatch;
use App\Support\BanglaInput;

/**
 * M80.02 What the words of an ad may hold: no phone number, e-mail or link
 * (those belong in the contact fields, where the poster decides who sees
 * them), and no banned word. Bangla and English digits are the same.
 * Added by hand (batch 19).
 */
final class AdText
{
    /**
     * A mobile number, an e-mail or a link in it?
     *
     * @param  bool  $strict  a title: six digits in a row are refused too (SRS 8.3)
     */
    public static function hasContact(string $text, bool $strict = false): bool
    {
        $text = (string) BanglaInput::digits(str_replace(["\u{200C}", "\u{200D}", "\u{200B}"], '', $text));

        foreach (self::patterns($strict) as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /** The first word that no ad may hold, or null. */
    public static function banned(string $text): ?string
    {
        if (trim($text) === '') {
            return null;
        }

        return WordMatch::find($text, AdSettings::bannedWords()) ?? self::byRules($text, ModerationRule::BLOCK);
    }

    /** A word an admin should look at first (the admin's own list, or a rule of the shop of the kind "look at it"), or null. */
    public static function toCheck(string $text): ?string
    {
        return WordMatch::find($text, AdSettings::checkWords()) ?? self::byRules($text, ModerationRule::REVIEW);
    }

    private static function byRules(string $text, string $action): ?string
    {
        foreach (ModerationRule::query()->active()->where('match_type', ModerationRule::WORDS)->where('action', $action)->orderBy('created_at')->get() as $rule) {
            if (($word = WordMatch::find($text, $rule->termList())) !== null) {
                return $word;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function patterns(bool $strict): array
    {
        return array_values(array_filter([
            '/[\w.+\-]+\s?@\s?[\w\-]+(?:\.[\w\-]+)+/u',
            '~https?:|www\.|(?<![\w@./])[a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.(?:com|net|org|bd|me|info|biz|xyz|shop|store|link|app|io|ly|gl)(?:/\S*)?(?!\w)~iu',
            // 01XXXXXXXXX with or without +88, and with a sign or two between the digits.
            '/(?<!\d)(?:\+?\W{0,2}8\W{0,2}8\W{0,2})?0\W{0,2}1\W{0,2}[3-9](?:\W{0,2}\d){8}(?!\d)/u',
            // Without the first nought: 1712345678.
            '/(?<!\d)1[3-9]\d{8}(?!\d)/',
            $strict ? '/\d{6,}/' : null,
        ]));
    }
}
