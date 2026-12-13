<?php

namespace App\Modules\Profile\Support;

use App\Models\Membership;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Contracts\Session\Session;

/**
 * M01.04 Switch to another business (= another role, §1). Added by hand;
 * used by App\Http\Controllers\Panel\BusinessSwitchController.
 *
 *  - Only an active membership of a business that is not closed
 *    (FR-M01.04-01, "An active membership of the user"); anything else is
 *    null and the caller answers 404.
 *  - Remembers the choice: the session (this browser) and
 *    users.last_business_id (a new sign-in opens it again).
 *  - Clears the permission answers kept for this request (Access::flush)
 *    and the open business, so the next page reads the new role
 *    (BR-M01.04-01, FR-M02.03-R01).
 *  - Idempotent: switching to the open business again changes nothing
 *    (§9 Duplicates).
 *  - No audit event (§11: switching is local); config profile.audit_switch
 *    = true writes core.account.business.switched anyway.
 */
final class BusinessSwitch
{
    public static function to(User $user, string $businessId, ?Session $session = null): ?Membership
    {
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $businessId)) {
            return null;
        }

        /** @var Membership|null $membership */
        $membership = $user->activeMemberships()->with(['business', 'role'])->where('business_id', $businessId)->first();

        if ($membership === null) {
            return null;
        }

        $before = $session?->get(CurrentBusiness::SESSION_KEY) ?? $user->getAttribute('last_business_id');
        $session?->put(CurrentBusiness::SESSION_KEY, $membership->business_id);

        if ((string) $user->getAttribute('last_business_id') !== (string) $membership->business_id) {
            $user->forceFill(['last_business_id' => $membership->business_id])->saveQuietly();
        }

        CurrentBusiness::clear();
        Access::flush();

        if ((bool) ProfileSettings::get('audit_switch') && (string) $before !== (string) $membership->business_id) {
            Audit::record('core.account.business.switched', $membership->business, __('my_businesses.switched', ['business' => $membership->business->name], 'bn'),
                [], ['from' => $before, 'role' => MyBusinesses::roleKey($membership)], $membership->business);
        }

        return $membership;
    }
}
