<?php

namespace App\Modules\AdChats\Support;

use App\Modules\Classifieds\Support\AdText;
use App\Modules\Sellers\Support\WordMatch;

/**
 * M80.06 What a message holds that the reader should be careful with, in
 * Bangla, English and Bangla in English letters. The message always goes;
 * the reader sees the warning beside it. "advance": money or a delivery
 * charge before the thing was seen; "code": a code, PIN or password;
 * "link"; "number": a mobile number or an e-mail. Added by hand (batch 20).
 */
final class AdWarnings
{
    /** The worst first. */
    public const KINDS = ['advance', 'code', 'link', 'number'];

    /** Enough by themselves. */
    private const ADVANCE = [
        'অগ্রিম', 'আগাম', 'অ্যাডভান্স', 'এডভান্স', 'অ্যাডভান্স', 'বায়না', 'বুকিং মানি', 'সেন্ড মানি', 'সেন্ডমানি', 'ক্যাশ আউট', 'বিকাশ করুন', 'বিকাশ করেন', 'বিকাশ করো', 'বিকাশ কর', 'বিকাশ করে দিন', 'বিকাশ করে দেন',
        'নগদ করুন', 'নগদ করেন', 'নগদ করে দিন', 'রকেট করুন', 'বিকাশে পাঠান', 'বিকাশে পাঠিয়ে দিন', 'বিকাশে দিন', 'নগদে পাঠান', 'রকেটে পাঠান', 'টাকা পাঠান', 'টাকা পাঠিয়ে দিন', 'টাকা পাঠিয়ে দেন', 'টাকা পাঠাও',
        'advance', 'advanced payment', 'booking money', 'send money', 'sendmoney', 'cash out', 'cashout', 'prepay', 'prepayment', 'deposit first', 'send the money', 'send payment', 'pay me first',
        'agrim', 'ogrim', 'agam', 'advans', 'edvance', 'bayna', 'baina', 'bikash koren', 'bikash korun', 'bikash koro', 'bikash kore den', 'bikash kore din', 'bkash koren', 'bkash korun', 'bkash koro', 'bkash kore den', 'bkash kore din',
        'nagad koren', 'nagad korun', 'nogod koren', 'nogod korun', 'taka pathan', 'taka patan', 'taka pathaya den', 'taka pathiye din', 'taka pathao', 'tk pathan', 'tk pathao',
    ];

    /** One of the first beside one of the second, whichever comes first. */
    private const BEFORE = ['আগে', 'আগেই', 'প্রথমে', 'before', 'first', 'age', 'agei', 'agey', 'aage', 'prothome'];

    private const MONEY = [
        'টাকা', 'টাকাটা', 'পেমেন্ট', 'বিকাশ', 'বিকাশে', 'নগদ', 'নগদে', 'রকেট', 'রকেটে', 'ডেলিভারি চার্জ', 'কুরিয়ার চার্জ', 'কুরিয়ার খরচ', 'ভাড়া', 'গাড়ি ভাড়া', 'money', 'payment', 'pay', 'bkash', 'bikash', 'nagad', 'nogod', 'rocket',
        'delivery charge', 'courier charge', 'courier cost', 'shipping cost', 'shipping fee', 'taka', 'tk',
    ];

    /** A charge for sending is asked for before anything was seen. */
    private const CHARGE = ['ডেলিভারি চার্জ', 'ডেলিভারী চার্জ', 'কুরিয়ার চার্জ', 'কুরিয়ার খরচ', 'delivery charge', 'courier charge', 'courier cost', 'shipping cost', 'shipping fee', 'delivery fee'];

    private const GIVE = ['পাঠান', 'পাঠাও', 'পাঠিয়ে', 'দিন', 'দেন', 'দাও', 'দিতে হবে', 'দেবেন', 'দিবেন', 'লাগবে', 'send', 'pay', 'need', 'pathan', 'pathao', 'pathaben', 'den', 'din', 'dao', 'diben', 'deben', 'dite hobe', 'lagbe'];

    private const CODE = [
        'ওটিপি', 'ও টি পি', 'পাসওয়ার্ড', 'পিন নম্বর', 'পিন নাম্বার', 'পিন কোড', 'গোপন নম্বর', 'গোপন কোড', 'ভেরিফিকেশন কোড', 'যাচাই কোড', 'সংখ্যার কোড', 'ডিজিটের কোড', 'কোড এসেছে', 'কোড আসবে', 'কোড গেছে', 'কোডটা দিন', 'কোড দিন', 'কোড দেন', 'কোড বলুন', 'কোড বলেন', 'কোড পাঠান', 'কোডটা বলুন', 'কোডটা পাঠান', 'কিউআর',
        'otp', 'o t p', 'password', 'pin number', 'pin code', 'pin no', 'verification code', 'security code', 'digit code', 'cvv', 'qr code', 'the code', 'send code', 'your code', 'code den', 'code din', 'code dao', 'code ta den', 'code ta din', 'code pathan', 'code pathao', 'code bolen', 'code bolun', 'code asbe', 'code gese', 'code geche', 'gopon number', 'pasword', 'paswword',
    ];

    /** "পিন" and "pin" also belong to a plug: only without these. */
    private const PLUG = '/চার্জ|প্লাগ|সকেট|ক্যাবল|কেবল|plug|charg|socket|cable|type.?c\b|port/iu';

    private const LINK = '~(?:https?|ftp)\s*:\s*/|(?<![\w@])www\s?\.|(?<![\w@./])[a-z0-9\-]{1,60}(?:\.[a-z0-9\-]{1,60})*\.(?:com|net|org|bd|me|info|biz|xyz|shop|store|link|app|io|ly|gl|gg|co|top|site|online|club|live|cc|in|to|us|page|dev)(?:/\S*)?(?![\w@.])~iu';

    /** @return list<string> of KINDS */
    public static function of(string $text): array
    {
        if (trim($text) === '') {
            return [];
        }

        $own = mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        // An address of HisabDali itself is no danger.
        $other = $own === '' ? $text : (string) preg_replace('~(?:https?://)?(?<![\w.\-])'.preg_quote($own, '~').'(?::\d+)?(?=[/?#\s]|$)\S*~iu', ' ', $text);
        $link = preg_match(self::LINK, $other) === 1;
        $found = [
            'advance' => self::advance($text),
            'code' => WordMatch::find($text, self::CODE) !== null || (WordMatch::find($text, ['পিন', 'pin']) !== null && preg_match(self::PLUG, $text) !== 1),
            'link' => $link,
            // AdText counts a link as contact too: a number is what is left without the links.
            'number' => AdText::hasContact((string) preg_replace(self::LINK, ' ', $other)),
        ];

        return array_values(array_filter(self::KINDS, fn (string $k) => $found[$k]));
    }

    private static function advance(string $text): bool
    {
        if (WordMatch::find($text, self::ADVANCE) !== null || (WordMatch::find($text, self::CHARGE) !== null && WordMatch::find($text, self::GIVE) !== null)) {
            return true;
        }

        $clean = WordMatch::clean($text);
        $any = fn (array $words) => '(?:'.implode('|', array_map(fn (string $w) => str_replace(' ', '\s+', preg_quote(WordMatch::clean($w), '/')), $words)).')';
        [$before, $money] = [$any(self::BEFORE), $any(self::MONEY)];
        // "first see it, then the money" and "I see it first and pay then" are just what they should do.
        $clean = (string) preg_replace('/(?<![\p{L}\p{M}\p{N}])(?:দেখ|see|look|check|dekh)[^\s]*(?:\s+[^\s]+){0,2}\s+'.$before.'(?![\p{L}\p{M}\p{N}])/u', ' ', $clean);
        $between = '(?:\s+(?!দেখ|হাতে|see|look|check|dekh|hate)[^\s]+){0,2}\s+';

        return preg_match('/(?<![\p{L}\p{M}\p{N}])(?:'.$before.$between.$money.'|'.$money.$between.$before.')(?![\p{L}\p{M}\p{N}])/u', $clean) === 1;
    }
}
