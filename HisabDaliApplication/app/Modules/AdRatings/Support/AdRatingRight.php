<?php

namespace App\Modules\AdRatings\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdChatBlock;
use App\Modules\AdChats\Models\AdChatMessage;
use App\Modules\AdChats\Models\AdOffer;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Models\AdRatingAsk;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * M80.15 Who may say something about the poster of an ad: only who really
 * dealt with them about it, which every time is a talk of the two (AdChat):
 * the poster answered in it, or a price was agreed, or the poster named this
 * person as the buyer. So many days from the last of these; writing alone
 * makes no right and no longer time. Nobody rates themselves or the business
 * they belong to. A poster who blocks the buyer does not stop it; somebody
 * whom HisabDali stopped or shut out does not write. Added by hand (batch 24).
 */
final class AdRatingRight
{
    /** Why the asker of this talk cannot give an opinion now, or null. The talk is their own (AdChat::ofPerson). */
    public static function why(AdChat $chat, User $user): ?AdRatingException
    {
        $id = (string) $user->getKey();
        $days = (int) AdSettings::get('rating_days');
        $deal = self::deal($chat);

        $reason = match (true) {
            ! AdSettings::get('ratings_on') => 'off',
            (string) $chat->buyer_id !== $id || (string) $chat->poster_id === $id || self::isOwnBusiness($chat, $user) => 'own',
            $chat->delete_after !== null => 'gone',
            AdSanction::banOf($id) !== null || self::isStopped($id, (string) $chat->poster_id) => 'stopped',
            $deal === null => 'no_deal',
            $deal['at']->copy()->addDays($days)->isPast() => 'too_late',
            default => null,
        };

        return $reason === null ? null : new AdRatingException($reason, ['days' => Display::number($days)]);
    }

    /** What the two had to do with each other: the strongest reason, and when the last of it was. @return array{basis: string, at: Carbon}|null */
    public static function deal(AdChat $chat): ?array
    {
        $at = array_filter([
            AdRating::SOLD => AdRatingAsk::query()->where('ad_chat_id', $chat->getKey())->max('created_at'),
            AdRating::OFFER => AdOffer::query()->where('ad_chat_id', $chat->getKey())->where('state', AdOffer::YES)->max('answered_at'),
            AdRating::CHAT => AdChatMessage::query()->where('ad_chat_id', $chat->getKey())->where('side', AdChat::POSTER)->where('auto', false)->where('what', AdChatMessage::TEXT)->max('created_at'),
        ]);

        return $at === [] ? null : ['basis' => (string) array_key_first($at), 'at' => Carbon::parse(max($at))];
    }

    /** Talks of this person that may be rated and are not yet, the newest first. @return Builder<AdChat> */
    public static function waiting(User $user): Builder
    {
        $since = now()->subDays((int) AdSettings::get('rating_days'));

        return AdChat::query()->ofPerson($user, AdChat::BUYER)->whereNull('ad_chats.delete_after')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ad_ratings')->whereColumn('ad_ratings.ad_chat_id', 'ad_chats.id'))
            ->where(fn (Builder $q) => $q->whereExists(fn ($a) => $a->selectRaw('1')->from('ad_rating_asks as a')->whereColumn('a.ad_chat_id', 'ad_chats.id')->where('a.created_at', '>', $since))
                ->orWhereExists(fn ($o) => $o->selectRaw('1')->from('ad_offers as o')->whereColumn('o.ad_chat_id', 'ad_chats.id')->where('o.state', AdOffer::YES)->where('o.answered_at', '>', $since))
                ->orWhereExists(fn ($m) => $m->selectRaw('1')->from('ad_chat_messages as m')->whereColumn('m.ad_chat_id', 'ad_chats.id')->where('m.side', AdChat::POSTER)->where('m.auto', false)->where('m.what', AdChatMessage::TEXT)->where('m.created_at', '>', $since)))
            ->orderByDesc('ad_chats.last_at')->orderByDesc('ad_chats.id');
    }

    // -------------------------------------------------------------- inside

    /** HisabDali stopped the writer, not the poster. */
    private static function isStopped(string $me, string $posterId): bool
    {
        return AdChatBlock::query()->where('by_support', true)->where('user_id', $me)->where(fn ($q) => $q->whereNull('by_id')->orWhere('by_id', $posterId))->exists();
    }

    private static function isOwnBusiness(AdChat $chat, User $user): bool
    {
        $businessId = $chat->ad?->business_id;

        return $businessId !== null && (Business::query()->whereKey($businessId)->where('owner_id', $user->getKey())->exists()
            || Membership::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('user_id', $user->getKey())->where('status', Membership::ACTIVE)->exists());
    }
}
