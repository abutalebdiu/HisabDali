<?php

namespace App\Support\Access;

use App\Models\Business;
use App\Models\Membership;

/**
 * The business open in the panel for this request, and the signed-in
 * person's membership in it. Set by App\Http\Middleware\OpenBusiness from
 * the session; kept in the service container, so it lasts one request.
 */
class CurrentBusiness
{
    /** Session key holding the id of the business the person last opened. */
    public const SESSION_KEY = 'panel.business_id';

    public static function set(Business $business, Membership $membership): void
    {
        app()->instance('hisab.business', $business);
        app()->instance('hisab.membership', $membership);
    }

    public static function clear(): void
    {
        app()->forgetInstance('hisab.business');
        app()->forgetInstance('hisab.membership');
    }

    public static function get(): ?Business
    {
        return app()->bound('hisab.business') ? app('hisab.business') : null;
    }

    public static function id(): ?string
    {
        return self::get()?->getKey();
    }

    public static function membership(): ?Membership
    {
        return app()->bound('hisab.membership') ? app('hisab.membership') : null;
    }
}
