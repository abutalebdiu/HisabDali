<?php

namespace App\Modules\AdWriter\Support;

use App\Modules\AdBoosts\Support\AdLife;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdChatMessage;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Sellers\Support\WordMatch;

/**
 * M80.17 Knows the three questions everybody asks about an ad ("এখনো আছে?",
 * "দাম কমানো যাবে?", "কোথায় দেখা যাবে?") in Bangla, English and Bangla in
 * English letters, and has the answers that fit the ad ready to press. Our
 * own lists of words: no AI, and it costs nothing. An answer names the area
 * at most, never an address or a number. Added by hand (batch 48).
 */
final class AdAnswers
{
    private const THERE = [
        'আছে', 'আছে কি', 'আছে নাকি', 'আছেনি', 'বিক্রি হয়ে গেছে', 'বিক্রি হয়েছে', 'বিক্রি হয়ে গিয়েছে', 'সেল হয়ে গেছে', 'পাওয়া যাবে', 'এভেইলেবল', 'এভেলেবল', 'অ্যাভেইলেবল',
        'available', 'still there', 'still available', 'still have it', 'sold', 'is it there', 'got it still',
        'ase', 'ache', 'asey', 'achey', 'aache', 'ace', 'ase ki', 'ache ki', 'ase naki', 'bikri hoye gese', 'bikri hoye geche', 'bikri hoise', 'bikri hoyeche', 'avaiable', 'availble', 'avlbl',
    ];

    /** Only with one of these is a bare "আছে" about the thing itself: "কাগজ আছে?" is another question. */
    private const STILL = ['এখনো', 'এখনও', 'এখন', 'এটা', 'এইটা', 'জিনিসটা', 'পণ্যটা', 'ফোনটা', 'ভাই', 'ভাইয়া', 'আপু', 'আপা', 'কি', 'নাকি', 'ekhono', 'ekhno', 'akhono', 'akhno', 'ekhon', 'eta', 'aita', 'eita', 'vai', 'bhai', 'vaia', 'bhaiya', 'apu', 'ki', 'naki', 'still', 'this', 'it', 'is'];

    private const THERE_ALONE = ['বিক্রি হয়ে গেছে', 'বিক্রি হয়েছে', 'বিক্রি হয়ে গিয়েছে', 'সেল হয়ে গেছে', 'এভেইলেবল', 'এভেলেবল', 'অ্যাভেইলেবল', 'available', 'still there', 'still have it', 'is it there', 'got it still', 'bikri hoye gese', 'bikri hoye geche', 'bikri hoise', 'bikri hoyeche', 'avaiable', 'availble', 'avlbl'];

    private const PRICE = [
        'দাম কমানো', 'কমানো যাবে', 'কমানো যায়', 'কম রাখা', 'কম রাখবেন', 'কম হবে', 'কিছু কম', 'একটু কম', 'কমাবেন', 'শেষ দাম', 'লাস্ট প্রাইস', 'ফিক্সড', 'দাম কত হলে', 'কততে দিবেন', 'কততে দেবেন', 'কত হলে',
        'last price', 'final price', 'lowest price', 'best price', 'negotiable', 'any discount', 'less price', 'reduce the price', 'lower the price', 'fixed price', 'is the price fixed',
        'dam komano', 'komano jabe', 'komano jay', 'kom rakha', 'kom rakhben', 'kom hobe', 'kichu kom', 'ektu kom', 'komaben', 'sesh dam', 'shesh dam', 'kotote diben', 'koto hole', 'last koto',
    ];

    private const SEE = [
        'কোথায় দেখা', 'কই দেখা', 'কোথায় আছে', 'কই আছে', 'কোথায় আসব', 'কোথায় আসতে', 'কোন জায়গায়', 'কোন এলাকায়', 'লোকেশন', 'ঠিকানা', 'দেখা যাবে', 'দেখতে চাই', 'দেখতে পারি', 'কোথায় থেকে', 'কোথায়',
        'where can i see', 'where to see', 'where is it', 'can i see it', 'location', 'address', 'which area', 'see it',
        'kothay', 'kothai', 'koi dekha', 'dekha jabe', 'dekhte chai', 'dekhte pari', 'kon jaygay', 'kon elakay', 'lokation',
    ];

    /** What is asked: there, price, see; or null. A thing about papers or a fault is none of them. */
    public static function asks(?string $text): ?string
    {
        $text = (string) $text;

        // A long letter is no quick question.
        if (trim($text) === '' || mb_strlen($text) > 200) {
            return null;
        }

        return match (true) {
            self::isThere($text) => 'there',
            WordMatch::find($text, self::PRICE) !== null => 'price',
            WordMatch::find($text, self::SEE) !== null => 'see',
            default => null,
        };
    }

    /**
     * The answers to press under a talk, for the poster: what the last messages of the other one ask that nobody answered.
     *
     * @return array{asked: string, answers: list<array{ready: ?string, words: string}>}|null ready = a key of ad_chat.ready.poster
     */
    public static function to(AdChat $chat): ?array
    {
        if ($chat->ad === null) {
            return null;
        }

        foreach ($chat->messages()->reorder()->orderByDesc('message_no')->limit(5)->get() as $message) {
            if ($message->side === AdChat::POSTER) {
                if ($message->auto) {
                    continue;
                }

                return null;
            }

            $asked = $message->what !== AdChatMessage::TEXT ? null : match ($message->ready) {
                'there' => 'there', 'last' => 'price', 'see' => 'see', null => self::asks($message->body), default => null,
            };

            if ($asked !== null) {
                return ['asked' => $asked, 'answers' => self::answers($asked, $chat->ad)];
            }
        }

        return null;
    }

    /** The poster said "sold" and the ad still says it can be had: the way to mark it. */
    public static function shouldMark(AdChat $chat): bool
    {
        if ($chat->ad === null || ! in_array($chat->ad->state, AdLife::SELLABLE, true)) {
            return false;
        }

        $last = $chat->messages()->reorder()->where('side', AdChat::POSTER)->where('auto', false)->orderByDesc('message_no')->first();

        return $last?->ready === 'sold';
    }

    /** May the one answer that goes by itself go now? Under the lock of the talk, for the message that just came. */
    public static function mayGo(AdChat $chat, AdChatMessage $asked): bool
    {
        return (bool) $chat->ad?->auto_there && $asked->what === AdChatMessage::TEXT
            && ($asked->ready === 'there' || ($asked->ready === null && self::asks($asked->body) === 'there'))
            // Nothing the poster wrote or decided here, and no such answer before.
            && ! $chat->messages()->reorder()->where('side', AdChat::POSTER)->exists()
            // Kept for somebody by a safe deal (M80.18): "it is there" would be no true answer.
            && $chat->ad->reserved_at === null && $chat->ad->isShown() && AdSanction::banOf((string) $chat->poster_id) === null;
    }

    // -------------------------------------------------------------- inside

    private static function isThere(string $text): bool
    {
        if (WordMatch::find($text, self::THERE_ALONE) !== null) {
            return true;
        }

        if (WordMatch::find($text, self::THERE) === null) {
            return false;
        }

        // What is left without the words for "there" and "still" is what is asked about.
        $rest = array_diff(preg_split('/[^\p{L}\p{M}\p{N}]+/u', WordMatch::clean($text), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            array_map(WordMatch::clean(...), [...self::STILL, ...array_filter(self::THERE, fn (string $w) => ! str_contains($w, ' '))]));

        return array_filter($rest, fn (string $w) => WordMatch::find($w, ['আসসালামু', 'সালাম', 'আলাইকুম', 'হ্যালো', 'স্যার', 'আপনার', 'বিজ্ঞাপন', 'বিজ্ঞাপনের', 'জিনিস', 'ফোন', 'the', 'hello', 'hi', 'salam', 'assalamu', 'alaikum', 'sir', 'apnar', 'phone', 'yet', 'your', 'ad']) === null) === [];
    }

    /** @return list<array{ready: ?string, words: string}> */
    private static function answers(string $asked, Ad $ad): array
    {
        $ready = fn (string $key) => ['ready' => $key, 'words' => (string) __('ad_chat.ready.poster.'.$key)];

        if ($ad->state === Ad::SOLD) {
            return [$ready('sold')];
        }

        if ($ad->reserved_at !== null && $asked === 'there') {
            return [['ready' => null, 'words' => (string) __('ad_writer.answers.reserved')], $ready('sold')];
        }

        $area = $ad->isLive() ? trim((string) $ad->area) : '';
        $own = fn (string $key) => $area === '' ? [] : [['ready' => null, 'words' => (string) __('ad_writer.answers.'.$key, ['area' => $area])]];

        return match ($asked) {
            'there' => [$ready('yes'), ...$own('yes_area'), $ready('sold')],
            'price' => $ad->negotiable ? [$ready('talk'), ['ready' => null, 'words' => (string) __('ad_writer.answers.name_price')]] : [$ready('fixed')],
            default => [...$own('see_area'), $ready('come')],
        };
    }
}
