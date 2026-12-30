<?php

namespace App\Modules\SafeDeals\Support;

use App\Models\PlatformAdmin;
use App\Modules\Classifieds\Support\AdNotices;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Support\Access\PlatformRoles;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M80.18 What the two and the admins hear about a safe deal, in the app and after the step is really saved. Never a sum, a code or what somebody wrote: a notice may show on a locked phone. Added by hand (batch 48). */
final class SafeDealNotices
{
    /** @param string $key lang safe_deals.notice.<key> @param array<string, string> $values */
    public static function tell(SafeDeal $deal, string $side, string $key, array $values = [], string $more = ''): void
    {
        $to = $deal->personOf($side);

        if ($to === null) {
            return;
        }

        $values += ['title' => $deal->ad_title, 'number' => $deal->number];
        DB::afterCommit(fn () => AdNotices::tell($to, 'safe_deals.notice.'.$key, $values, 'safedeal:'.mb_substr((string) $deal->getKey(), 24).':'.$side.':'.$key.$more, route('account.safe_deals.show', $deal->number, absolute: false), $side === SafeDeal::SELLER ? 'ad.for_poster' : 'ad.for_buyer'));
    }

    public static function admins(SafeDeal $deal, string $permission, string $key, string $more = ''): void
    {
        DB::afterCommit(function () use ($deal, $permission, $key, $more) {
            $roles = PlatformRoles::rolesFor($permission);

            foreach (PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles']) as $admin) {
                if (array_intersect((array) $admin->roles, $roles) !== [] && ! $deal->isOf((string) $admin->user_id)) {
                    AdNotices::tell((string) $admin->user_id, 'safe_deals_admin.notice.'.$key, ['number' => Display::digits($deal->number)], 'safedeal:'.mb_substr((string) $deal->getKey(), 24).':admin:'.$key.$more, route('admin.safe_deals.show', $deal->number, absolute: false), 'ad.for_support');
                }
            }
        });
    }
}
