<?php

namespace App\Modules\BigListings\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\BigListings\Models\BigListingFee;
use App\Modules\BigListings\Models\ListingViewing;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\PlatformRoles;
use App\Support\Display;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M15.14 Who hears what: the seller's people about the days of a listing and
 * its fee (big_listing.days), those who work with orders about visits
 * (viewing.for_seller), a buyer with an account about their own visit
 * (viewing.for_buyer), and HisabDali's admins about a fee to check. A visitor
 * without an account looks at their own page. A notice that fails undoes
 * nothing. Added by hand (batch 17).
 */
final class BigNotices
{
    /** ending or ended. */
    public static function listing(BigListing $big, string $key): void
    {
        self::send($big->business, null, 'big_listing.days', $key, fn () => [
            'name' => $big->listing->title(), 'date' => Display::date($big->shown_until?->copy()->timezone('Asia/Dhaka')),
        ], $big->getKey().$big->shown_until?->timestamp, route('panel.big_listings.show', $big->online_listing_id, absolute: false));
    }

    /** approved or rejected. */
    public static function fee(BigListingFee $fee): void
    {
        self::send($fee->business, null, 'big_listing.days', 'fee_'.$fee->state, fn () => [
            'name' => (string) $fee->big?->listing?->title(), 'amount' => Money::show($fee->fee_paisa), 'days' => Display::number($fee->days), 'reason' => (string) $fee->note,
        ], (string) $fee->getKey(), route('panel.big_listings.show', $fee->big->online_listing_id, absolute: false));
    }

    public static function feeSent(BigListingFee $fee): void
    {
        $roles = PlatformRoles::rolesFor('admin.big_listing.collect');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

        self::send(null, $admins, 'payment.for_finance', 'fee_sent', fn () => ['seller' => (string) $fee->business?->name, 'amount' => Money::show($fee->fee_paisa)],
            (string) $fee->getKey(), route('admin.big_listing_fees.show', $fee, absolute: false));
    }

    public static function toSeller(ListingViewing $viewing, string $key): void
    {
        self::send($viewing->business, null, 'viewing.for_seller', 'seller_'.$key, fn () => self::visit($viewing), self::visitKey($viewing), route('panel.viewings.index', absolute: false).'#v-'.$viewing->getKey());
    }

    public static function toBuyer(ListingViewing $viewing, string $key): void
    {
        if ($viewing->user_id !== null) {
            self::send(null, [(string) $viewing->user_id], 'viewing.for_buyer', 'buyer_'.$key, fn () => self::visit($viewing), self::visitKey($viewing), route('shop.viewings.show', $viewing->getKey(), absolute: false));
        }
    }

    /** @return array<string, string> */
    private static function visit(ListingViewing $viewing): array
    {
        return ['name' => (string) $viewing->listing?->title(), 'time' => ListingViewing::timeText($viewing->at()), 'person' => (string) $viewing->person_name, 'answer' => (string) $viewing->answer];
    }

    /** Another time or another state is another event. */
    private static function visitKey(ListingViewing $viewing): string
    {
        return $viewing->getKey().$viewing->state.$viewing->at()->timestamp;
    }

    /**
     * @param  list<string>|null  $userIds
     * @param  Closure(): array<string, string>  $values  made in each language
     */
    private static function send(?Business $business, ?array $userIds, string $type, string $key, Closure $values, string $subject, string $url): void
    {
        if ($business === null && ($userIds === null || $userIds === [])) {
            return;
        }

        $texts = [];
        $was = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $fill = $values();

                foreach (['title', 'body'] as $part) {
                    // Render::fill reads {word} as a placeholder; typed braces must not become one.
                    $texts[$part][$locale] = strtr(trim((string) __('big_listings.notice.'.$key.'.'.$part, $fill)), '{}', '()');
                }
            }
        } finally {
            app()->setLocale($was);
        }

        DB::afterCommit(function () use ($business, $userIds, $type, $key, $texts, $subject, $url) {
            try {
                Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($key.':'.$subject, 0, 80)], $url);
            } catch (Throwable $e) {
                Log::warning('big_listings.notice failed', ['type' => $type, 'key' => $key, 'error' => $e->getMessage()]);
            }
        });
    }
}
