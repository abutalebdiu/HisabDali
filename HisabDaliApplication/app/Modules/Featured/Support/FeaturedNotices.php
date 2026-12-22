<?php

namespace App\Modules\Featured\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\Featured\Models\FeaturedListing;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\PlatformRoles;
use App\Support\Display;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M21.03 What the seller and the admins hear about products in front (M22.02), in both languages. Added by hand (batch 18), like BigNotices. */
final class FeaturedNotices
{
    /** approved, rejected, free, stopped, ended, held_no_ad_licence or held_category. */
    public static function seller(FeaturedListing $row, string $key): void
    {
        $row->loadMissing(['business', 'listing']);
        self::send($row->business, null, 'featured.for_seller', $key, fn () => [
            'name' => (string) $row->listing?->title(), 'place' => $row->placeLabel(), 'from' => Display::date($row->from_on), 'to' => Display::date($row->to_on),
            'reason' => (string) ($key === 'stopped' ? $row->stop_reason : $row->note),
        ], $row->getKey().(str_starts_with($key, 'held') ? FeaturedListing::today() : ''), route('panel.featured.show', $row, absolute: false));
    }

    public static function asked(FeaturedListing $row): void
    {
        $roles = PlatformRoles::rolesFor('admin.featured.decide');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
        $row->loadMissing('business');

        self::send(null, $admins, 'payment.for_finance', 'asked', fn () => ['seller' => (string) $row->business?->name, 'amount' => Money::show($row->fee_paisa)],
            (string) $row->getKey(), route('admin.featured.show', $row, absolute: false));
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
                    $texts[$part][$locale] = strtr(trim((string) __('featured.notice.'.$key.'.'.$part, $fill)), '{}', '()');
                }
            }
        } finally {
            app()->setLocale($was);
        }

        DB::afterCommit(function () use ($business, $userIds, $type, $key, $texts, $subject, $url) {
            try {
                Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($key.':'.$subject, 0, 80)], $url);
            } catch (Throwable $e) {
                Log::warning('featured.notice failed', ['type' => $type, 'key' => $key, 'error' => $e->getMessage()]);
            }
        });
    }
}
