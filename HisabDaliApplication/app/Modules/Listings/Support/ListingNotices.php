<?php

namespace App\Modules\Listings\Support;

use App\Models\Business;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M15.12 Tells the seller what the admin decided on a listing (type
 * listing.decision in config hisabdali.notifications.types). A notice that
 * fails never undoes the decision. Added by hand (batch 12).
 */
final class ListingNotices
{
    public static function decided(OnlineListing $listing, string $action, string $reason): void
    {
        $business = Business::query()->find($listing->business_id);

        if ($business === null) {
            return;
        }

        $title = [];
        $body = [];

        foreach (['bn', 'en'] as $locale) {
            $v = ['name' => $listing->title($locale), 'reason' => $reason];
            // Render::fill reads {word} as a placeholder; typed braces must not become one.
            $title[$locale] = strtr((string) __('online_listings.notice.'.$action.'.title', $v, $locale), '{}', '()');
            $body[$locale] = strtr((string) __('online_listings.notice.'.$action.'.body', $v, $locale), '{}', '()');
        }

        try {
            Notify::send($business, null, 'listing.decision', ['title' => $title, 'body' => $body],
                route('panel.online_listings.show', $listing, absolute: false));
        } catch (Throwable $e) {
            Log::warning('listings.notice failed', ['listing_id' => $listing->getKey(), 'error' => $e->getMessage()]);
        }
    }
}
