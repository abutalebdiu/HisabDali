<?php

namespace App\Modules\Storefront\Support;

use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\Upazilas;
use Illuminate\Support\Facades\Auth;

/**
 * M16.06 Where the buyer is: what they picked in the shop's top bar or at
 * checkout (kept in the session), else the district and upazila of their
 * account. Every page of the shop, the bag and the checkout ask here.
 * Added by hand (batch 13).
 */
final class BuyerArea
{
    public const DISTRICT = 'shop.location';

    public const UPAZILA = 'shop.upazila';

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

        return $district !== null && is_string($name) && in_array($name, array_column(Upazilas::of($district), 0), true) ? $name : null;
    }

    /** Null = all districts. */
    public static function pick(?string $district, ?string $upazila = null): void
    {
        session([self::DISTRICT => $district ?? self::ALL, self::UPAZILA => $upazila]);
    }

    /** "শেরপুর, বগুড়া" in the page language, or null while it is not known. */
    public static function label(): ?string
    {
        $district = self::district();

        return $district === null ? null : implode(', ', array_filter([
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
