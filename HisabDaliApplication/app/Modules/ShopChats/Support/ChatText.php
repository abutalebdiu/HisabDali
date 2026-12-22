<?php

namespace App\Modules\ShopChats\Support;

use App\Modules\Sellers\Models\ModerationRule;
use App\Modules\Sellers\Support\WordMatch;

/**
 * M20.04 What may stand in a message: no word of the admin's blocked
 * products, and before there is an order mobile numbers, e-mails and links
 * as the admin set it (allowed, with a warning, or hidden). Bangla and
 * English digits are the same. PriceOffers uses it for its words too.
 * Added by hand (batch 17).
 */
final class ChatText
{
    public const HIDDEN = '•••••';

    private const D = '[0-9০-৯]';

    /**
     * @param  bool  $free  there is an order between the two: contact details are their own matter
     * @return array{0: string, 1: bool} the words to keep, and whether they hold contact details
     *
     * @throws ChatException word
     */
    public static function clean(string $text, bool $free): array
    {
        self::words($text);
        $mode = (string) ChatSettings::get('contacts');

        if ($free || $mode === 'allow') {
            return [$text, false];
        }

        $found = false;
        $own = mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        foreach (self::patterns() as $pattern) {
            $text = (string) preg_replace_callback($pattern, function (array $m) use (&$found, $mode, $own) {
                // A link to HisabDali itself is no way around it.
                if ($own !== '' && preg_match('~^(?:https?://)?'.preg_quote($own, '~').'(?:[:/?#]|$)~iu', $m[0]) === 1) {
                    return $m[0];
                }

                $found = true;

                return $mode === 'hide' ? self::HIDDEN : $m[0];
            }, $text);
        }

        return [$text, $found];
    }

    /** @throws ChatException word */
    public static function words(string $text): void
    {
        if (! ChatSettings::get('check_words') || trim($text) === '') {
            return;
        }

        foreach (ModerationRule::query()->active()->where('match_type', ModerationRule::WORDS)->where('action', ModerationRule::BLOCK)->orderBy('created_at')->get() as $rule) {
            if (($word = WordMatch::find($text, $rule->termList())) !== null) {
                throw new ChatException('word', ['word' => $word]);
            }
        }
    }

    /** @return list<string> links and e-mails first, so that a number inside one is not cut out of it */
    private static function patterns(): array
    {
        $d = self::D;

        return [
            '/[\w.+\-]+@[\w\-]+(?:\.[\w\-]+)+/u',
            '~(?:https?://|www\.)\S+|(?<![\w@./])[a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.(?:com|net|org|bd|me|info|biz|xyz|shop|store|link|app|io|ly)(?:/\S*)?(?!\w)~iu',
            '/(?<!'.$d.')(?:\+?[8৮][\s\-.]?[8৮][\s\-.]?)?[0০][\s\-.]{0,2}[1১][\s\-.]{0,2}[3-9৩-৯](?:[\s\-.]{0,2}'.$d.'){8}(?!'.$d.')/u',
        ];
    }
}
