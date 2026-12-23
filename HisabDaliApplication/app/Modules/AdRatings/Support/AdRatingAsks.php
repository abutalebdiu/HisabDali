<?php

namespace App\Modules\AdRatings\Support;

use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Support\AdChatBlocks;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Models\AdRatingAsk;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M80.15 "Sold": the poster may say to whom, out of the people who talked
 * with them about the ad. That person is asked once, in the app, how it
 * was. Nobody else learns the name. Added by hand (batch 24).
 */
final class AdRatingAsks
{
    /** The people of the talks about this ad, the newest talk first. @return array<string, string> talk id => "করিম শেখ (২৩-১২-২০২৬)" */
    public static function people(Ad $ad): array
    {
        if (! AdSettings::get('ratings_on')) {
            return [];
        }

        return AdChat::query()->where('ad_id', $ad->getKey())->where('poster_id', $ad->user_id)->whereNull('delete_after')
            ->whereNotIn('id', AdRatingAsk::query()->select('ad_chat_id'))->whereNotIn('id', AdRating::query()->whereNotNull('ad_chat_id')->select('ad_chat_id'))
            ->with('buyer:id,name')->orderByDesc('last_at')->limit(50)->get()
            ->mapWithKeys(fn (AdChat $c) => [(string) $c->getKey() => $c->buyer?->name.' ('.Display::date($c->last_at->copy()->timezone('Asia/Dhaka')).')'])->all();
    }

    /** One of those talks, or 404: only somebody out of the own list can be named. */
    public static function pick(Ad $ad, ?string $chatId): ?AdChat
    {
        if (! filled($chatId) || ! AdSettings::get('ratings_on')) {
            return null;
        }

        return AdChat::query()->where('ad_id', $ad->getKey())->where('poster_id', $ad->user_id)->whereNull('delete_after')->findOrFail($chatId);
    }

    /** Somebody was named since this sale. */
    public static function isAsked(Ad $ad): bool
    {
        return AdRatingAsk::query()->where('ad_id', $ad->getKey())->when($ad->sold_at !== null, fn ($q) => $q->where('created_at', '>=', $ad->sold_at->copy()->subMinute()))->exists();
    }

    /** Once for each talk, one person for a sale; without a notice where one of the two has blocked the other. @return bool was somebody asked now? */
    public static function ask(Ad $ad, AdChat $chat): bool
    {
        return DB::transaction(function () use ($ad, $chat) {
            $row = Ad::query()->whereKey($ad->getKey())->lockForUpdate()->firstOrFail();

            if ($row->state !== Ad::SOLD || self::isAsked($row)) {
                return false;
            }

            if (DB::table('ad_rating_asks')->insertOrIgnore(['id' => $id = (string) Str::uuid7(), 'ad_id' => $row->getKey(), 'ad_chat_id' => $chat->getKey(), 'buyer_id' => $chat->buyer_id, 'created_at' => now()]) !== 1) {
                return false;
            }

            if (AdRatings::ofChat($chat) === null && AdChatBlocks::why((string) $chat->poster_id, (string) $chat->buyer_id) === null) {
                DB::afterCommit(fn () => AdRatingNotices::asked(AdRatingAsk::query()->findOrFail($id), (string) $chat->subject));
            }

            return true;
        });
    }
}
