<?php

namespace App\Modules\Classifieds\Support;

use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M80.02 What the poster hears in the app about an ad (type ad.for_poster). A notice that fails never undoes anything. Added by hand (batch 19). */
final class AdNotices
{
    /**
     * A notice in the app to one person about an ad.
     *
     * @param  string  $langKey  words with "title" and "body", for example "ad_review.notice.live"
     * @param  array<string, string>  $values
     * @param  string  $dedupe  the same word again tells nothing twice
     * @param  string  $path  where it leads, without the host: route('account.ads', absolute: false)
     * @param  string  $type  ad.for_poster, or ad.for_buyer (config hisabdali.notifications)
     */
    public static function tell(string $userId, string $langKey, array $values, string $dedupe, string $path, string $type = 'ad.for_poster'): void
    {
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __($langKey.'.'.$part, $values, $locale), '{}', '()');
            }
        }

        try {
            Notify::send(null, [$userId], $type, $texts + ['_dedupe' => mb_substr($dedupe, 0, 80)], $path);
        } catch (Throwable $e) {
            Log::warning('ads.notice failed', ['about' => $langKey, 'error' => $e->getMessage()]);
        }
    }
}
