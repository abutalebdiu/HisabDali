<?php

namespace App\Modules\AdRatings\Support;

use App\Models\PlatformAdmin;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Models\AdRatingAsk;
use App\Modules\Classifieds\Support\AdNotices;
use App\Support\Access\PlatformRoles;

/** M80.15 Who hears of an opinion, always in the app and through AdNotices::tell(); never its words or its stars. Added by hand (batch 24). */
final class AdRatingNotices
{
    public static function poster(AdRating $rating, string $key, string $subject = ''): void
    {
        AdNotices::tell((string) $rating->poster_id, 'ad_rating.notice.poster.'.$key, ['subject' => (string) $rating->subject], 'rate-'.$key.':'.$rating->getKey().':'.$subject, route('account.ad_ratings.index', ['about' => 'me'], absolute: false).'#r-'.$rating->getKey());
    }

    public static function writer(AdRating $rating, string $key, string $subject = ''): void
    {
        if ($rating->user_id !== null) {
            AdNotices::tell((string) $rating->user_id, 'ad_rating.notice.writer.'.$key, ['subject' => (string) $rating->subject], 'rated-'.$key.':'.$rating->getKey().':'.$subject, route('account.ad_ratings.index', ['about' => 'given'], absolute: false).'#r-'.$rating->getKey(), 'ad.for_buyer');
        }
    }

    /** The poster named them as the buyer. */
    public static function asked(AdRatingAsk $ask, string $subject): void
    {
        AdNotices::tell((string) $ask->buyer_id, 'ad_rating.notice.asked', ['subject' => $subject], 'rate-ask:'.$ask->getKey(), route('account.ad_ratings.write', $ask->ad_chat_id, absolute: false), 'ad.for_buyer');
    }

    public static function support(AdRating $rating): void
    {
        $roles = PlatformRoles::rolesFor('admin.ad_rating.moderate');

        foreach (PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles']) as $admin) {
            if (array_intersect((array) $admin->roles, $roles) !== []) {
                AdNotices::tell((string) $admin->user_id, 'ad_rating.notice.support', [], 'adrating:'.$rating->getKey(), route('admin.ad_ratings.show', $rating->getKey(), absolute: false), 'ad.for_support');
            }
        }
    }
}
