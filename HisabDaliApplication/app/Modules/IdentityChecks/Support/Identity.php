<?php

namespace App\Modules\IdentityChecks\Support;

use App\Models\Business;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * M80.13 Who has the verified mark: the one question every other part asks.
 * A business is verified when its owner is. Nothing but yes or no comes out
 * of here. The mark itself is drawn by identity_checks::partials.mark.
 * Added by hand (batch 22).
 */
final class Identity
{
    public static function isVerified(?string $userId): bool
    {
        return $userId !== null && $userId !== '' && isset(self::verifiedAmong([$userId])[$userId]);
    }

    /** One query for a whole list. @param array<array-key, ?string> $userIds @return array<string, true> by user id */
    public static function verifiedAmong(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map(strval(...), $userIds))));

        return $ids === [] ? [] : DB::table('identity_checks')->whereIn('user_id', $ids)->where('state', IdentityCheck::VERIFIED)->pluck('user_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** For whereExists() on a query that has the person in this column: ->whereExists(Identity::verifiedQuery('ads.user_id')). */
    public static function verifiedQuery(string $userColumn): Closure
    {
        return fn ($query) => $query->selectRaw('1')->from('identity_checks')->whereColumn('identity_checks.user_id', $userColumn)->where('identity_checks.state', IdentityCheck::VERIFIED);
    }

    public static function businessVerified(Business $business): bool
    {
        return self::isVerified($business->owner_id === null ? null : (string) $business->owner_id);
    }

    /** One query for a whole list. @param array<array-key, ?string> $businessIds @return array<string, true> by business id */
    public static function businessesVerified(array $businessIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map(strval(...), $businessIds))));

        return $ids === [] ? [] : DB::table('businesses')->whereIn('businesses.id', $ids)->whereExists(self::verifiedQuery('businesses.owner_id'))->pluck('id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }
}
