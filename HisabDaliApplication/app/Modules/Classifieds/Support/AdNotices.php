<?php

namespace App\Modules\Classifieds\Support;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M80.02 What the poster hears in the app about an ad (type ad.for_poster). A notice that fails never undoes anything. Added by hand (batch 19). */
final class AdNotices
{
    public static function takenDown(Ad $ad): void
    {
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                // The template marks its places with {}: what people wrote must not look like one.
                $texts[$part][$locale] = strtr((string) __('classifieds.notice.taken_down.'.$part, ['number' => $ad->number, 'reason' => (string) $ad->admin_reason], $locale), '{}', '()');
            }
        }

        try {
            Notify::send(null, [(string) $ad->user_id], 'ad.for_poster', $texts + ['_dedupe' => $ad->getKey().':taken_down'], route('account.ads', absolute: false));
        } catch (Throwable $e) {
            Log::warning('ads.notice failed', ['ad' => $ad->number, 'error' => $e->getMessage()]);
        }
    }
}
