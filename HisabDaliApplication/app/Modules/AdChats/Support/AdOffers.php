<?php

namespace App\Modules\AdChats\Support;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdOffer;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdStats;
use App\Support\Display;
use App\Support\Site\ShopCatalog;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * M80.05 Naming a price for an ad whose price can be talked about: the only
 * writer of ad_offers. It lives in the talk of the two. One waits at a time:
 * a new one takes the place of the last. The poster says yes, no or another
 * price; the asker says yes to that, names a new one or takes it back.
 *
 * A yes is no sale. There is no bag, HisabDali keeps neither money nor
 * goods, and both are told to meet and see the thing first.
 * Added by hand (batch 20).
 */
final class AdOffers
{
    public const ANSWERS = ['yes', 'no', 'other'];

    /** @throws AdChatException */
    public static function make(User $user, string $adId, int $paisa): AdChat
    {
        return AdChats::open($user, $adId, function (AdChat $chat, Ad $ad) use ($user, $paisa) {
            if (! AdContacts::ways($ad)['offer']) {
                throw new AdChatException('no_offer', field: 'price');
            }

            // "From" is only where the price begins.
            if ($ad->price_type !== 'from' && $paisa > $ad->price_paisa) {
                throw new AdChatException('over_price', ['price' => self::taka($ad->price_paisa)], 'price');
            }

            $waiting = $chat->offers()->waiting()->first();

            if ($waiting?->state === AdOffer::OPEN && $waiting->price_paisa === $paisa) {
                throw new AdChatException('same_offer', field: 'price');
            }

            $most = (int) AdChatRules::get('offers_per_day');

            if ($chat->offers()->where('created_at', '>', now()->subDay())->count() >= $most) {
                throw new AdChatException('many_offers', ['max' => Display::number($most)], 'price');
            }

            $waiting?->forceFill(['state' => AdOffer::REPLACED])->save();
            $offer = new AdOffer;
            $offer->forceFill(['ad_chat_id' => $chat->getKey(), 'user_id' => $user->getKey(), 'price_paisa' => $paisa])->save();
            AdChats::step($chat, AdChat::BUYER, $user, 'offer', $paisa);
            DB::afterCommit(function () use ($chat, $ad, $user, $offer) {
                AdStats::count($ad, 'offers', $user);
                AdChatNotices::offer($chat, AdChat::POSTER, 'offered', $offer);
            });
        });
    }

    /** The poster answers. @param string $answer one of ANSWERS @throws AdChatException */
    public static function answer(AdChat $chat, User $poster, string $answer, ?int $other = null): AdChat
    {
        return self::move($chat, $poster, AdChat::POSTER, AdOffer::OPEN, function (AdChat $row, AdOffer $offer) use ($poster, $answer, $other) {
            if ($answer === AdOffer::OTHER) {
                if ($other === null || $other <= $offer->price_paisa) {
                    throw new AdChatException('other_less', ['price' => self::taka($offer->price_paisa)], 'other');
                }

                if ($row->ad?->price_paisa !== null && $row->ad->price_type !== 'from' && $other > $row->ad->price_paisa) {
                    throw new AdChatException('over_price', ['price' => self::taka($row->ad->price_paisa)], 'other');
                }
            }

            $offer->forceFill(['state' => $answer, 'other_paisa' => $answer === AdOffer::OTHER ? $other : null, 'answered_at' => now()])->save();
            AdChats::step($row, AdChat::POSTER, $poster, 'offer_'.$answer, $offer->agreedPaisa());
            DB::afterCommit(fn () => AdChatNotices::offer($row, AdChat::BUYER, $answer, $offer));
        });
    }

    /** The asker takes the poster's other price. @throws AdChatException */
    public static function agree(AdChat $chat, User $user): AdChat
    {
        return self::move($chat, $user, AdChat::BUYER, AdOffer::OTHER, function (AdChat $row, AdOffer $offer) use ($user) {
            $offer->forceFill(['state' => AdOffer::YES, 'answered_at' => now()])->save();
            AdChats::step($row, AdChat::BUYER, $user, 'offer_agreed', $offer->agreedPaisa());
            DB::afterCommit(fn () => AdChatNotices::offer($row, AdChat::POSTER, 'agreed', $offer));
        });
    }

    /** The asker does not want it any more, whoever's turn it is. @throws AdChatException */
    public static function takeBack(AdChat $chat, User $user): AdChat
    {
        return self::move($chat, $user, AdChat::BUYER, null, function (AdChat $row, AdOffer $offer) use ($user) {
            $offer->forceFill(['state' => AdOffer::BACK, 'answered_at' => now()])->save();
            AdChats::step($row, AdChat::BUYER, $user, 'offer_back', $offer->price_paisa);
        });
    }

    /** The last offer of a talk that still says something: one that waits, or was answered. */
    public static function lastOf(AdChat $chat): ?AdOffer
    {
        return $chat->offers()->whereIn('state', [AdOffer::OPEN, AdOffer::OTHER, AdOffer::YES, AdOffer::NO])->first();
    }

    /** "৳১৫,০০০", with paisa only when there are some. */
    public static function taka(int $paisa): string
    {
        return ShopCatalog::taka($paisa);
    }

    // -------------------------------------------------------------- inside

    /** @param Closure(AdChat, AdOffer): void $do */
    private static function move(AdChat $chat, User $user, string $side, ?string $state, Closure $do): AdChat
    {
        return DB::transaction(function () use ($chat, $user, $side, $state, $do) {
            AdContacts::lockPerson((string) $user->getKey());
            $row = AdChats::lock($chat);

            if ($row->sideOf($user) !== $side) {
                throw new AdChatException('not_yours', field: 'offer');
            }

            // Taking one's own offer back is always possible.
            if ($state !== null && ($why = AdChats::whyShut($row, $side)) !== null) {
                throw new AdChatException($why, field: 'offer');
            }

            $offer = $row->offers()->waiting()->first();

            if ($offer === null || ($state !== null && $offer->state !== $state)) {
                throw new AdChatException('offer_moved', field: 'offer');
            }

            $do($row, $offer);

            return $row->refresh();
        });
    }
}
