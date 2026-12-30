<?php

namespace App\Modules\Storefront\Support;

use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\UnionPick;
use App\Support\Site\Unions;
use App\Support\Site\Upazilas;
use Illuminate\Support\Facades\Auth;

/**
 * M16.06 Where the buyer is: what they picked in the shop's top bar or at
 * checkout (kept in the session), else the district and upazila of their
 * account. Every page of the shop, the bag and the checkout ask here.
 * Added by hand (batch 13); the union too since batch 50 (M16.02).
 */
final class BuyerArea
{
    public const DISTRICT = 'shop.location';

    public const UPAZILA = 'shop.upazila';

    public const UNION = 'shop.union';

    /** Session value for "all districts": the account's own district is not used then. */
    public const ALL = 'all';

    /** The district key, or null while it is not known or the buyer looks at the whole country. */
    public static function district(): ?string
    {
        $picked = session(self::DISTRICT);
        $key = $picked === null ? Auth::guard('web')->user()?->district : $picked;

        return is_string($key) && Locations::district($key) !== null ? $key : null;
    }

    /** Bangla name of the upazila, only when it belongs to that district. */
    public static function upazila(): ?string
    {
        $district = self::district();
        $name = session(self::DISTRICT) === null ? Auth::guard('web')->user()?->upazila : session(self::UPAZILA);

        return $district !== null && is_string($name) && Upazilas::valid($district, $name) ? Upazilas::current($district, $name) : null;
    }

    /** Bangla name of the union, only when it belongs to that upazila: the pick, else the one of the person's profile. */
    public static function union(): ?string
    {
        $district = self::district();
        $upazila = self::upazila();

        if ($district === null || $upazila === null) {
            return null;
        }

        return session(self::DISTRICT) === null ? KnownUnion::ofProfile(Auth::guard('web')->user(), $district, $upazila) : UnionPick::read($district, $upazila, session(self::UNION));
    }

    /** Null = all districts. A page that asks for no union (false) leaves the one that was there while the upazila stays the same. */
    public static function pick(?string $district, ?string $upazila = null, string|false|null $union = false): void
    {
        if ($union === false) {
            $union = $upazila !== null && [$district, $upazila] === [self::district(), self::upazila()] ? self::union() : null;
        }

        session([self::DISTRICT => $district ?? self::ALL, self::UPAZILA => $upazila, self::UNION => $union]);
    }

    /** "শেরপুর, বগুড়া" (with the union before it when there is one) in the page language, or null while it is not known. */
    public static function label(): ?string
    {
        $district = self::district();

        return $district === null ? null : implode(', ', array_filter([
            ($union = self::union()) === null ? null : Unions::label($district, self::upazila(), $union),
            ($upazila = self::upazila()) === null ? null : Upazilas::label($district, $upazila),
            SampleCatalog::t(Locations::district($district)),
        ]));
    }

    /** It comes from the account, not from a pick here ("আপনার ঠিকানা থেকে নেওয়া"). */
    public static function isFromAccount(): bool
    {
        return session(self::DISTRICT) === null && self::district() !== null;
    }
}
