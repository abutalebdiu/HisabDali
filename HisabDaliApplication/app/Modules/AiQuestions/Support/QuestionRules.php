<?php

namespace App\Modules\AiQuestions\Support;

use App\Support\BanglaInput;
use Normalizer;

/**
 * M36.04 What the pretend AI (Ai\Support\FakeProvider) picks for a question:
 * the common ones by their words, in Bangla and English, so the page is
 * useful before a real AI is chosen. It sees what a real one would see, the
 * masked question, and gives the same small answer:
 * {"tool", "party", "item", "heading", "period"}. No figures. Added by hand
 * (batch 16).
 */
final class QuestionRules
{
    /** "কার কাছে", "ক্রেতাদের কাছে": nobody by name. */
    private const NOBODY = ['কার', 'কাদের', 'কারো', 'কাকে', 'সবার', 'সবাই', 'আমার', 'আমাদের', 'মানুষ', 'লোক', 'ক্রেতা', 'কাস্টমার', 'দোকান', 'তার', 'সাপ্লায়ার', 'পাওনাদার', 'who', 'whom', 'i', 'we', 'he', 'she', 'they', 'anyone', 'everyone', 'customers', 'people', 'suppliers', 'much', 'money', 'does', 'do'];

    /** Words of a question that are never the name of a product or a heading. */
    private const PLAIN = ['কত', 'কতো', 'কতটুকু', 'কতটা', 'কয়', 'কি', 'কী', 'কোন', 'আছে', 'আছি', 'বাকি', 'মোট', 'সব', 'এখন', 'আমার', 'আমাদের', 'দোকানে', 'দোকানের', 'গুদামে', 'স্টক', 'স্টকে', 'মজুদ', 'মজুত', 'মাল', 'পণ্য', 'বলো', 'বলুন', 'দেখাও', 'দেখান', 'জানাও', 'হলো', 'হয়েছে', 'হইছে', 'হল', 'হয়', 'গেল', 'গেছে', 'করেছি', 'করলাম', 'টাকা', 'টাকার', 'ঘরে', 'ভাই', 'একটু', 'আর', 'এই', 'এ', 'গত', 'মাসে', 'মাসের', 'মাস', 'সপ্তাহে', 'সপ্তাহের', 'বছরে', 'বছরের', 'আজ', 'আজকে', 'আজকের', 'গতকাল', 'গতকালের', 'দিনে', 'দিনের', 'খাতে', 'বাবদ', 'খরচ', 'খরচের', 'জন্য', 'কেজি', 'বস্তা', 'মণ', 'লিটার', 'পিস',
        'how', 'much', 'many', 'is', 'are', 'do', 'i', 'we', 'have', 'left', 'in', 'stock', 'the', 'of', 'my', 'our', 'there', 'what', 'did', 'spend', 'spent', 'on', 'for', 'this', 'last', 'month', 'week', 'year', 'today', 'yesterday', 'total', 'expense', 'expenses', 'was', 'were', 'show', 'me', 'kg', 'any', 'a', 'cost', 'costs', 'and', 'quantity', 'now', 'all'];

    /** @return array{tool: string, party: ?string, item: ?string, heading: ?string, period: ?string} */
    public static function pick(string $question): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[?!।,;:"“”]+/u', ' ', (string) BanglaInput::text($question))));
        $low = mb_strtolower($text);
        // The words here in the form the text comes in ("য়" has two spellings).
        $has = fn (string ...$words) => (bool) preg_match('/(?<![\p{L}\p{M}])(?:'.Normalizer::normalize(implode('|', $words)).')/u', $low);
        $person = self::person($text);
        $out = fn (string $tool, array $more = []) => $more + ['tool' => $tool, 'party' => null, 'item' => null, 'heading' => null, 'period' => null];

        return match (true) {
            // Asked to write, change or send: not a question.
            $has('মুছ', 'ডিলিট', 'বদলাও', 'বদলে দাও', 'পাঠাও', 'পাঠিয়ে', 'লিখে রাখ', 'যোগ কর', 'delete', 'remove', 'change', 'update', 'send', 'add ', 'write') => $out('none'),
            $has('অনলাইন', 'online', 'গেটওয়ে', 'gateway', 'payment provider') && $has('টাকা', 'পেমেন্ট', 'money', 'payment', 'paid') && ! $has('বিক্রি', 'অর্ডার', 'order') => $out('online_money'),
            $has('অর্ডার', 'order', 'পার্সেল', 'parcel') => $out('online_orders'),
            $has('লাভ', 'লোকসান', 'মুনাফা', 'profit', 'loss') => $out('profit'),
            $has('চেক', 'cheque', 'check', 'বিল', 'bill') && ! $has('খরচ', 'দিলাম', 'দিয়েছি', 'spent', 'paid', 'বিক্রি', 'sale') => $out('due_soon'),
            $has('সবচেয়ে', 'বেশি', 'ভালো', 'best', 'most', 'top') && $has('বিক্রি', 'চলে', 'চলছে', 'sell', 'sold') && $person === null => $out('best_sellers'),
            $has('কমে', 'কম', 'ফুরি', 'শেষ হয়', 'শেষের', 'low', 'running out', 'out of stock') && $has('স্টক', 'মজুদ', 'মজুত', 'মাল', 'পণ্য', 'জিনিস', 'stock', 'items', 'products', 'কী কী', 'কি কি') => $out('low_stock'),
            $has('খরচ', 'ব্যয়', 'expense', 'spend', 'spent', 'cost') => $out('expenses', ['heading' => self::rest($text)]),
            $has('কিনলাম', 'কিনেছি', 'কেনা', 'ক্রয়', 'purchase', 'bought', 'buy') => $out('purchases', ['party' => $person]),
            $has('বিক্রি', 'বেচ', 'sale', 'sold', 'sell') => $out('sales', ['party' => $person]),
            $person !== null && $has('পাব', 'পাই', 'পাওনা', 'বাকি', 'দেব', 'দেনা', 'হিসাব', 'ব্যালেন্স', 'owe', 'due', 'balance', 'account') => $out('party_balance', ['party' => $person]),
            $has('দেব', 'দিতে হবে', 'দেনা', 'পাওনাদার', 'payable', 'i owe', 'we owe', 'do i owe', 'do we owe') => $out('payables'),
            $has('পাব', 'পাওনা', 'বাকি', 'owe', 'receivable', 'dues') && ! $has('স্টক', 'মজুদ', 'মাল') => $out('receivables'),
            $has('নগদ', 'ক্যাশ', 'ব্যাংক', 'বিকাশ', 'রকেট', 'হাতে', 'cash', 'bank', 'টাকা আছে', 'টাকা কত আছে', 'money do i have', 'money do we have') => $out('cash_bank'),
            $has('কত', 'কতটুকু', 'আছে', 'how much', 'how many', 'stock', 'স্টক', 'মজুদ', 'মজুত') && ($item = self::rest($text)) !== null => $out('item_stock', ['item' => $item]),
            default => $out('none'),
        };
    }

    /** A person of the business comes masked as [PERSON_1]; any other name stands before "কাছে", "কে কত" or "owe". */
    private static function person(string $text): ?string
    {
        if (preg_match('/\[PERSON_\d+\]/u', $text, $m)) {
            return $m[0];
        }

        foreach (['/([\p{L}\p{M}]+?(?:\s[\p{L}\p{M}]+?)?)(?:য়ের|এর|ের|র)\s+কাছে/u', '/([\p{L}\p{M}]+)কে\s+কত/u', '/does\s+([\p{L}][\p{L}\p{M} ]{1,40}?)\s+owe/iu', '/owe\s+(?:to\s+)?([\p{L}][\p{L}\p{M}]{2,40})/iu'] as $pattern) {
            if (preg_match((string) Normalizer::normalize($pattern), $text, $m)) {
                // "ক্রেতাদের" → "ক্রেতা".
                $words = array_values(array_filter(explode(' ', $m[1]), fn (string $w) => ! in_array($w = mb_strtolower((string) preg_replace('/ে?দে?$/u', '', $w)), [...self::plain(self::NOBODY), ...self::plain(self::PLAIN)], true)
                    && ! in_array($w, ['কা', 'সবা', 'আমা', 'তা'], true)));

                if ($words !== [] && ! in_array(mb_strtolower(end($words)), ['me', 'us'], true)) {
                    return implode(' ', $words);
                }
            }
        }

        return null;
    }

    /** The few words left when those of every question are taken out; null when none are, or too many to be one name. */
    private static function rest(string $text): ?string
    {
        $words = array_filter(explode(' ', $text), fn (string $w) => $w !== '' && ! preg_match('/^[\d০-৯\/.\-]+$/u', $w) && ! str_contains($w, '[') && ! in_array(mb_strtolower($w), self::plain(self::PLAIN), true));

        return $words === [] || count($words) > 4 ? null : implode(' ', $words);
    }

    /** @param list<string> $words @return list<string> spelled as the text comes */
    private static function plain(array $words): array
    {
        return array_map(fn (string $w) => (string) BanglaInput::text($w), $words);
    }
}
